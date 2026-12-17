<?php

declare(strict_types=1);

namespace Wispr\Session;

/**
 * Where session data lives. Narrow on purpose: a Redis store, an in-memory
 * store for tests, or a file store must all fit behind these three methods.
 */
interface SessionStore
{
    /** @return array<string, mixed> Empty when the session is unknown or expired. */
    public function read(string $id): array;

    /** @param array<string, mixed> $data */
    public function write(string $id, array $data, int $ttl): void;

    public function destroy(string $id): void;

    /**
     * Deletes every stored session whose data the callback accepts, and returns
     * how many went. A password change calls it through Authenticator: a session
     * opened before the reset must not outlive it.
     *
     * @param callable(array<string, mixed>): bool $match
     */
    public function purge(callable $match): int;
}
