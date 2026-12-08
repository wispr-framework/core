<?php

declare(strict_types=1);

namespace Wispr\Session;

/**
 * A session cookie, hardened by default: Secure, HttpOnly, SameSite=Lax.
 *
 * Every flag can only be loosened deliberately, by the application, in
 * development. The defaults are the ones a production site should be running.
 */
final class Cookie
{
    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly int $expires,
        public readonly string $path = '/',
        public readonly bool $secure = true,
        public readonly bool $httpOnly = true,
        public readonly string $sameSite = 'Lax',
    ) {
    }

    public function toHeader(): string
    {
        $header = sprintf('%s=%s; Path=%s; Expires=%s', $this->name, $this->value, $this->path, gmdate('D, d M Y H:i:s', $this->expires) . ' GMT');

        if ($this->expires > 0) {
            $header .= sprintf('; Max-Age=%d', max(0, $this->expires - time()));
        }

        if ($this->secure) {
            $header .= '; Secure';
        }

        if ($this->httpOnly) {
            $header .= '; HttpOnly';
        }

        return $header . '; SameSite=' . $this->sameSite;
    }

    /** The same cookie, already expired: the browser drops it. */
    public function expired(): self
    {
        return new self($this->name, '', 1, $this->path, $this->secure, $this->httpOnly, $this->sameSite);
    }
}
