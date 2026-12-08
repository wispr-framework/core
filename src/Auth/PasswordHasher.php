<?php

declare(strict_types=1);

namespace Wispr\Auth;

/**
 * Argon2id, with parameters a login form can afford.
 *
 * PHP's defaults (64 MiB, t=4) measured 184 ms on this machine; 19 MiB and t=2 is
 * the OWASP baseline and costs 21 ms. Eight times cheaper, still out of reach of
 * a GPU farm, and a failed login no longer costs a tenth of a second of CPU.
 */
final class PasswordHasher
{
    /** @var array{memory_cost: int, time_cost: int, threads: int} */
    public const OPTIONS = ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1];

    /**
     * A real Argon2id hash of a random string. Verifying against it costs exactly
     * what verifying a real password costs, which is the point: an unknown user
     * must not answer faster than a known one.
     */
    public const DUMMY_HASH = '$argon2id$v=19$m=19456,t=2,p=1$Y1RlcjhtTS42U09iaDhlaw$TzC3ASEF08lVmewcDA9Wl3MO9kfsjP+VC0QJzvb41PM';

    public function hash(string $plain): string
    {
        return password_hash($plain, PASSWORD_ARGON2ID, self::OPTIONS);
    }

    public function verify(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    /** True when the stored hash was made with weaker parameters. */
    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, self::OPTIONS);
    }
}
