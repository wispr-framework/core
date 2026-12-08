<?php

declare(strict_types=1);

namespace Wispr\Session;

/**
 * A store that can hold an exclusive lock on one session.
 *
 * Not every store needs one: Redis has its own story, and an in-memory store is
 * per process. The session asks for a lock only when the application calls
 * lock(), so a store without this capability is not a broken store.
 */
interface LockableSessionStore extends SessionStore
{
    /**
     * Blocks until this process owns the session. Held until unlock(), or until
     * the process ends.
     */
    public function lock(string $id): void;

    public function unlock(string $id): void;

    /** @return bool true when this process currently owns the lock */
    public function isLocked(string $id): bool;
}
