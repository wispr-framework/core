<?php

declare(strict_types=1);

namespace Wispr\Security;

use Wispr\Response;

/**
 * The security headers a response carries, written in one place.
 *
 * An application used to copy the same dozen `header()` lines into its front
 * controller, which meant every new application rewrote them and one of them
 * would eventually be missing a directive. This object is that block of lines,
 * testable without HTTP: build it, let the page declare its exceptions, apply it
 * to the response the kernel returned.
 *
 * ```
 * $security = Headers::fromEnvironment();             // strict in prod, relaxed in dev
 * $security->allowImages('https:');                    // shop pictures
 * $security->allowInline('/bookmarklet');              // a javascript: link on one page
 * $security->hsts();                                   // emitted in production only
 * $response = $security->apply($response, $path);
 * ```
 *
 * The strict policy is `default-src 'self'` + `script-src 'self'` +
 * `style-src 'self'` + `img-src 'self' data:`; every relaxation is a call, so the
 * day one is wrong the diff says which page and why.
 */
final class Headers
{
    /** @var list<string> img-src sources */
    private array $images = ["'self'", 'data:'];

    /** @var array<string, array<string, bool>> path prefix => directive => allowed */
    private array $inline = [];

    private bool $development = false;

    private int $hstsSeconds = 0;

    private string $referrer = 'no-referrer';

    private ?string $nonce = null;

    private function __construct()
    {
    }

    /** The policy a production host sends. */
    public static function production(): self
    {
        return new self();
    }

    /**
     * Development is not a threat model: a debug toolbar injects its own inline
     * styles and scripts, and the strict policy blocking them is the policy doing
     * its job. The allowance follows APP_ENV, never a page, so production cannot
     * inherit it by accident.
     */
    public static function fromEnvironment(): self
    {
        $headers = new self();
        $headers->development = getenv('APP_ENV') !== 'prod';

        return $headers;
    }

    /** @param string ...$sources `self`, `data:`, `https:` — the three that are ever right */
    public function allowImages(string ...$sources): self
    {
        foreach ($sources as $source) {
            if (!in_array($source, $this->images, true)) {
                $this->images[] = $source;
            }
        }

        return $this;
    }

    /**
     * One page (or branch) that cannot exist without inline code — a bookmarklet is
     * a `javascript:` link, and CSP governs those under `script-src`. Scoped to a
     * path prefix: `/bookmarklet` allows the page and its children, nothing else.
     */
    public function allowInline(string $pathPrefix, string $directive = 'script'): self
    {
        if ($directive !== 'script' && $directive !== 'style') {
            throw new \InvalidArgumentException("Unknown CSP directive: {$directive}");
        }

        $this->inline[$pathPrefix][$directive] = true;

        return $this;
    }

    /**
     * Strict inline code: the nonce goes into the policy and the page stamps its own
     * `<script nonce="…">`. Asking for the nonce is what enables it; while a nonce is
     * in the policy, `'unsafe-inline'` is omitted because browsers ignore it.
     */
    public function nonce(): string
    {
        return $this->nonce ??= rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }

    /**
     * Strict-Transport-Security, emitted in production only: on a development host
     * reached over plain http it would pin the browser to https for the whole domain.
     */
    public function hsts(int $seconds = 31536000): self
    {
        $this->hstsSeconds = max(0, $seconds);

        return $this;
    }

    public function referrer(string $policy): self
    {
        $this->referrer = $policy;

        return $this;
    }

    /** The Content-Security-Policy value for one path. */
    public function policy(string $path = '/'): string
    {
        $script = "'self'";
        $style = "'self'";

        // A nonce in script-src makes browsers ignore 'unsafe-inline' there, so the two
        // are never written together.
        if ($this->nonce !== null) {
            $script .= " 'nonce-" . $this->nonce . "'";
        } elseif ($this->development || $this->allowsInline($path, 'script')) {
            $script .= " 'unsafe-inline'";
        }

        if ($this->development || $this->allowsInline($path, 'style')) {
            $style .= " 'unsafe-inline'";
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src ' . $script,
            'style-src ' . $style,
            'img-src ' . implode(' ', $this->images),
            "form-action 'self'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
            "object-src 'none'",
        ]);
    }

    /** @return array<string, string> */
    public function headers(string $path = '/'): array
    {
        $headers = [
            'Content-Security-Policy' => $this->policy($path),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => $this->referrer,
            'Permissions-Policy' => 'accelerometer=(), camera=(), geolocation=(), microphone=(), payment=(), usb=()',
        ];

        if ($this->hstsSeconds > 0 && !$this->development) {
            $headers['Strict-Transport-Security'] = 'max-age=' . $this->hstsSeconds;
        }

        return $headers;
    }

    /** The response the kernel built, wearing the policy of the path it answers. */
    public function apply(Response $response, string $path = '/'): Response
    {
        foreach ($this->headers($path) as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    private function allowsInline(string $path, string $directive): bool
    {
        foreach ($this->inline as $prefix => $directives) {
            $trimmed = rtrim($prefix, '/');

            $onPath = $path === $trimmed || str_starts_with($path, $trimmed . '/');

            if ($onPath && ($directives[$directive] ?? false)) {
                return true;
            }
        }

        return false;
    }
}
