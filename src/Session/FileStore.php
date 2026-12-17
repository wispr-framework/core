<?php

declare(strict_types=1);

namespace Wispr\Session;

/**
 * One JSON file per session, in a directory that is not web-reachable.
 *
 * The id is hashed into the filename, so a hostile cookie can never name a path,
 * and the id format is checked before anything touches the disk. Writes go
 * through a temporary file and a rename: two requests never see half a session.
 */
final class FileStore implements LockableSessionStore
{
    private const ID_PATTERN = '/^[a-f0-9]{64}$/';

    /** @var array<string, resource> */
    private array $locks = [];

    public function __construct(private readonly string $directory)
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0o700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Cannot create the session directory: ' . $this->directory);
        }

        @chmod($this->directory, 0o700);
    }

    public function read(string $id): array
    {
        $file = $this->path($id);

        if (!is_file($file)) {
            return [];
        }

        $raw = file_get_contents($file);

        if ($raw === false) {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            return [];
        }

        $expiresAt = $decoded['expires_at'] ?? null;

        if (!is_int($expiresAt) || $expiresAt < time()) {
            $this->destroy($id);

            return [];
        }

        $data = $decoded['data'] ?? null;

        return is_array($data) ? $data : [];
    }

    public function write(string $id, array $data, int $ttl): void
    {
        // One write in a hundred sweeps the directory: dead sessions from browsers
        // that never come back are collected without a cron job.
        if (random_int(1, 100) === 1) {
            $this->gc();
        }

        $payload = json_encode(['expires_at' => time() + $ttl, 'data' => $data], JSON_THROW_ON_ERROR);
        $file = $this->path($id);
        $temporary = tempnam($this->directory, 'sess');

        if ($temporary === false) {
            throw new \RuntimeException('Cannot create a temporary session file in ' . $this->directory);
        }

        file_put_contents($temporary, $payload);
        chmod($temporary, 0o600);
        rename($temporary, $file);
    }

    public function destroy(string $id): void
    {
        $file = $this->path($id);

        if (is_file($file)) {
            unlink($file);
        }
    }

    /**
     * Removes every expired session file, and returns how many went. Called
     * probabilistically from write(), and available to a maintenance command.
     */
    public function gc(): int
    {
        $removed = 0;
        $files = glob($this->directory . '/*.json');

        foreach ($files === false ? [] : $files as $file) {
            $raw = @file_get_contents($file);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $expiresAt = is_array($decoded) ? ($decoded['expires_at'] ?? null) : null;

            if (is_int($expiresAt) && $expiresAt >= time()) {
                continue;
            }

            @unlink($file);
            $removed++;
        }

        // Lock files are empty side files; one left a day behind belongs to a
        // session nobody is coming back to.
        $locks = glob($this->directory . '/*.lock');

        foreach ($locks === false ? [] : $locks as $lock) {
            $modified = @filemtime($lock);

            if ($modified !== false && $modified < time() - 86400) {
                @unlink($lock);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Deletes every live session whose data the callback accepts. The lock side
     * file goes with the data: nobody reopens a session id that is gone.
     *
     * @param callable(array<string, mixed>): bool $match
     */
    public function purge(callable $match): int
    {
        $removed = 0;
        $files = glob($this->directory . '/*.json');

        foreach ($files === false ? [] : $files as $file) {
            $raw = @file_get_contents($file);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;

            if (!is_array($decoded) || !is_array($decoded['data'] ?? null) || !$match($decoded['data'])) {
                continue;
            }

            @unlink(substr($file, 0, -5) . '.lock');

            if (@unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Takes an exclusive lock through a side file, not the data file: writes
     * replace the data file by rename, so locking that inode would protect
     * nothing.
     */
    public function lock(string $id): void
    {
        if (isset($this->locks[$id])) {
            return;
        }

        $handle = fopen($this->lockPath($id), 'c');

        if ($handle === false) {
            throw new \RuntimeException('Cannot open the session lock file.');
        }

        if (!flock($handle, LOCK_EX)) {
            fclose($handle);

            throw new \RuntimeException('Cannot lock the session.');
        }

        $this->locks[$id] = $handle;
    }

    public function unlock(string $id): void
    {
        if (!isset($this->locks[$id])) {
            return;
        }

        flock($this->locks[$id], LOCK_UN);
        fclose($this->locks[$id]);
        unset($this->locks[$id]);
    }

    public function isLocked(string $id): bool
    {
        return isset($this->locks[$id]);
    }

    private function lockPath(string $id): string
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new \InvalidArgumentException('Invalid session id.');
        }

        return $this->directory . '/' . hash('sha256', $id) . '.lock';
    }

    private function path(string $id): string
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new \InvalidArgumentException('Invalid session id.');
        }

        return $this->directory . '/' . hash('sha256', $id) . '.json';
    }
}
