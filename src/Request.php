<?php

declare(strict_types=1);

namespace Wispr;

final class Request
{
    /**
     * @param array<array-key, mixed> $query   Query string values, as PHP parses them
     * @param array<string, mixed>  $post    Form values, as PHP parses them
     * @param array<string, string> $headers Lowercased header names
     * @param array<string, mixed>  $files   Uploaded files, as PHP parses them ($_FILES)
     */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $post,
        public readonly array $headers,
        public readonly array $files = [],
        public readonly string $remote = '',
    ) {
    }

    /**
     * Builds a request from explicit values: the testable path, and the one an
     * app uses when it forwards a request it built itself.
     *
     * @param array<string, mixed>  $post
     * @param array<string, string> $headers
     * @param array<array-key, mixed> $query
     */
    public static function create(string $method, string $path, array $post = [], array $headers = [], array $query = [], array $files = [], string $remote = ''): self
    {
        $normalised = [];

        foreach ($headers as $name => $value) {
            $normalised[strtolower($name)] = $value;
        }

        return new self(strtoupper($method), '/' . trim($path, '/'), $query, $post, $normalised, $files, $remote);
    }

    public static function fromGlobals(): self
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] = (string) $value;
            }
        }

        // PHP leaves the body headers out of HTTP_*: lift them so a controller reads
        // the content type like any other header instead of reaching into $_SERVER.
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
                $headers[$name] = (string) $_SERVER[$key];
            }
        }

        // A request line of the form "//evil.example/path" is a network-path
        // reference: a browser or a proxy may read it as "leave for
        // evil.example". Only an absolute URI or an absolute path is accepted,
        // which getUriType() tells apart without a regex.
        $uri = \Uri\Rfc3986\Uri::parse((string) ($_SERVER['REQUEST_URI'] ?? '/'));

        if ($uri === null) {
            throw ErrorCatalogue::error('E_REQUEST_TARGET');
        }

        $type = $uri->getUriType();

        if ($type !== \Uri\Rfc3986\UriType::Uri && $type !== \Uri\Rfc3986\UriType::AbsolutePathReference) {
            throw ErrorCatalogue::error('E_REQUEST_TARGET', ['target' => $uri->toString()]);
        }

        $path = $uri->getPath();

        return new self(
            method: strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            path: '/' . trim($path, '/'),
            query: $_GET,
            post: $_POST,
            headers: $headers,
            // An upload is part of the request like any other input: the controller should
            // not have to reach into the superglobal to find it.
            files: $_FILES,
            remote: (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('accept') ?? '', 'application/json');
    }

    /**
     * The address to rate-limit and budget by.
     *
     * X-Forwarded-For is a list the client writes: every proxy appends the address it
     * saw, so only the entries added by *trusted* proxies mean anything. `$trustedHops`
     * is that number — 0 (the default) ignores the header entirely and answers
     * REMOTE_ADDR, which is the only safe reading when the app faces the client
     * directly. With one trusted proxy in front, `clientIp(1)` reads the right-most
     * entry (the address that proxy saw), never the left ones a client may have forged.
     */
    public function clientIp(int $trustedHops = 0): string
    {
        if ($trustedHops < 1) {
            return $this->remote;
        }

        $forwarded = array_values(array_filter(
            array_map('trim', explode(',', (string) ($this->header('x-forwarded-for') ?? ''))),
            static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false,
        ));

        $index = count($forwarded) - $trustedHops;

        return $index >= 0 && isset($forwarded[$index]) ? $forwarded[$index] : $this->remote;
    }

    /**
     * The JSON object this request carries, or a clean HTTP failure.
     *
     * The body is read here, once, with a ceiling: 413 when it is larger than
     * `$maxBytes`, 415 when the declared content type is not JSON (a cross-site
     * `<form>` cannot send one without a CORS preflight), 400 when the text is not a
     * JSON object. `$raw` exists for the tests and for a caller that already read it.
     *
     * @return array<string, mixed>
     */
    public function json(int $maxBytes = 65536, ?string $raw = null): array
    {
        $type = strtolower(trim(explode(';', (string) ($this->header('content-type') ?? ''))[0]));

        if ($type !== 'application/json' && !str_ends_with($type, '+json')) {
            throw ErrorCatalogue::error('E_REQUEST_NOT_JSON');
        }

        $body = $raw ?? (string) file_get_contents('php://input');

        if (strlen($body) > $maxBytes) {
            throw ErrorCatalogue::error('E_REQUEST_TOO_LARGE', ['max' => (string) $maxBytes]);
        }

        $decoded = json_decode($body, true);

        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw ErrorCatalogue::error('E_REQUEST_JSON_INVALID');
        }

        return $decoded;
    }
}
