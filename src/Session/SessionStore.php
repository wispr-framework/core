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
}
