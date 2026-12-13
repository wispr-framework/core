<?php

declare(strict_types=1);

namespace Wispr;

final class Response
{
    private const SECURITY = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'no-referrer',
        'X-Frame-Options' => 'DENY',
    ];

    /**
     * @param array<string, string> $headers
     */
    private function __construct(
        public readonly string $body,
        private readonly int $code,
        private readonly array $headers = [],
    ) {
    }

    public static function json(mixed $data, int $code = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            $code,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    public static function html(string $body, int $code = 200): self
    {
        return new self($body, $code, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * A redirect after a form submission: 303 tells the browser to follow with a
     * GET, so a refresh cannot resubmit the form.
     */
    /**
     * A file, sent as it lies.
     *
     * The type is given by the caller — never sniffed from the request — and a long
     * cache is safe only when the caller names files by their content, which the
     * application does (a random part in the name).
     */
    public static function file(string $path, string $type, int $cacheSeconds = 0): self
    {
        $body = @file_get_contents($path);

        if ($body === false) {
            throw new HttpError(404, 'E_FILE_NOT_FOUND', 'No file at that path.', 'Check the name you asked for.');
        }

        return new self($body, 200, [
            'Content-Type' => $type,
            'Content-Length' => (string) strlen($body),
            'Cache-Control' => $cacheSeconds > 0
                ? 'public, max-age=' . $cacheSeconds . ', immutable'
                : 'no-store',
        ]);
    }

    public static function redirect(string $location, int $code = 303): self
    {
        return new self('', $code, ['Location' => $location]);
    }

    public function status(): int
    {
        return $this->code;
    }

    /**
     * The same response with one more header.
     *
     * A 401 that must challenge the browser needs `WWW-Authenticate`, and a
     * browser ignores a challenge that is not there: it shows the error page
     * instead of opening its credential box. Controllers build responses; only
     * the entry point knows the realm.
     */
    public function withHeader(string $name, string $value): self
    {
        if (preg_match('/[\r\n]/', $name . $value) === 1) {
            throw new \InvalidArgumentException("Header $name contains a line break.");
        }

        return new self($this->body, $this->code, [...$this->headers, $name => $value]);
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return [...self::SECURITY, ...$this->headers];
    }

    public function send(): void
    {
        http_response_code($this->code);

        foreach ($this->headers() as $name => $value) {
            if (preg_match('/[\r\n]/', $value) === 1) {
                throw new \InvalidArgumentException("Header $name contains a line break.");
            }

            header("$name: $value");
        }

        echo $this->body;
    }
}
