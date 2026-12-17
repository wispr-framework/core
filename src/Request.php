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
    public static function create(string $method, string $path, array $post = [], array $headers = [], array $query = [], array $files = []): self
    {
        $normalised = [];

        foreach ($headers as $name => $value) {
            $normalised[strtolower($name)] = $value;
        }

        return new self(strtoupper($method), '/' . trim($path, '/'), $query, $post, $normalised, $files);
    }

    public static function fromGlobals(): self
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] = (string) $value;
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
}
