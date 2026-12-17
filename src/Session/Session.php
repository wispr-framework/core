<?php

declare(strict_types=1);

namespace Wispr\Session;

/**
 * The session, started lazily.
 *
 * Nothing touches the disk, and no cookie is emitted, until the application
 * actually reads or writes a value. That is the lesson from the first kernel: a
 * session started on every request costs half the throughput and leaves a file
 * behind for every JSON client that never needed one.
 */
final class Session
{
    public const COOKIE = 'wispr_session';

    private const ID_PATTERN = '/^[a-f0-9]{64}$/';

    /** @var array<string, mixed>|null null until the session is actually used */
    private ?array $data = null;

    private bool $destroyed = false;

    private bool $fromCookie = false;

    private bool $locked = false;

    private function __construct(
        private string $id,
        private readonly SessionStore $store,
        private readonly int $ttl,
        private readonly bool $secure,
        private readonly string $name = self::COOKIE,
    ) {
    }

    /**
     * @param string|null $cookie The incoming cookie value, if any. An unknown or
     *                            malformed value silently starts a new session.
     */
    public static function load(?string $cookie, SessionStore $store, int $ttl = 7200, bool $secure = true, string $cookieName = self::COOKIE): self
    {
        // The cookie name ends up in a Set-Cookie header: only a plain identifier.
        if (preg_match('/^[A-Za-z0-9_]{1,40}$/', $cookieName) !== 1) {
            throw new \InvalidArgumentException('A session cookie name must be a short identifier.');
        }

        $valid = is_string($cookie) && preg_match(self::ID_PATTERN, $cookie) === 1;
        $session = new self($valid ? (string) $cookie : bin2hex(random_bytes(32)), $store, $ttl, $secure, $cookieName);
        $session->fromCookie = $valid;

        return $session;
    }

    /**
     * Whether the request arrived with a session cookie. CSRF only has meaning
     * when the browser already holds session state: a client with no cookie has
     * nothing a forged form could reuse.
     */
    public function fromCookie(): bool
    {
        return $this->fromCookie;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function isStarted(): bool
    {
        return $this->data !== null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->start()[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->start());
    }

    public function set(string $key, mixed $value): void
    {
        $data = $this->start();
        $data[$key] = $value;
        $this->data = $data;
    }

    public function remove(string $key): void
    {
        $data = $this->start();
        unset($data[$key]);
        $this->data = $data;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->start();
    }

    /**
     * Takes an exclusive lock on this session, for read-modify-write sequences.
     *
     * Not automatic: holding it for the whole request serialises every request of
     * one user, which is the classic reason AJAX feels slow. Call it when a lost
     * update would be a bug (a cart, a counter), not by default.
     */
    public function lock(): void
    {
        if (!$this->store instanceof LockableSessionStore) {
            throw new \RuntimeException('This session store cannot lock: ' . $this->store::class);
        }

        $this->store->lock($this->id);
        $this->locked = true;
    }

    public function unlock(): void
    {
        if ($this->locked && $this->store instanceof LockableSessionStore) {
            $this->store->unlock($this->id);
        }

        $this->locked = false;
    }

    public function isLocked(): bool
    {
        return $this->locked;
    }

    /**
     * New id, same data. Call it on login: a session id that existed before
     * authentication is a session fixation waiting to happen.
     */
    public function regenerate(): void
    {
        $data = $this->start();
        $wasLocked = $this->locked;

        $this->unlock();
        $this->store->destroy($this->id);
        $this->id = bin2hex(random_bytes(32));
        $this->data = $data;

        if ($wasLocked) {
            $this->lock();
        }
    }

    /**
     * Closes every session of this store whose data matches — the current one too
     * when it matches, so call login() afterwards to hand that browser a fresh id.
     *
     * @param callable(array<string, mixed>): bool $match
     */
    public function purge(callable $match): int
    {
        return $this->store->purge($match);
    }

    public function destroy(): void
    {
        $this->store->destroy($this->id);
        $this->data = [];
        $this->destroyed = true;
    }

    public function save(): void
    {
        if ($this->data === null || $this->destroyed) {
            return;
        }

        $this->store->write($this->id, $this->data, $this->ttl);
    }

    /**
     * The cookie to send back, or null when the session was never used — in which
     * case the browser must not receive one at all.
     */
    public function cookie(): ?Cookie
    {
        if ($this->destroyed) {
            return new Cookie($this->name, '', 1, '/', $this->secure);
        }

        if ($this->data === null) {
            return null;
        }

        return new Cookie($this->name, $this->id, time() + $this->ttl, '/', $this->secure);
    }

    /** @return array<string, mixed> */
    private function start(): array
    {
        if ($this->data === null) {
            $this->data = $this->store->read($this->id);
        }

        return $this->data;
    }
}
