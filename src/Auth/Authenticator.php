<?php

declare(strict_types=1);

namespace Wispr\Auth;

use Wispr\Session\Session;

/**
 * Session-based authentication, with the two-factor flow kept from the legacy
 * module: a login with 2FA enabled stays pending until a valid code arrives.
 *
 * It knows nothing about a database or an ORM: users come from a repository the
 * application provides, so this class is testable with an array.
 */
final class Authenticator
{
    private const KEY = '_auth_id';

    private const PENDING = '_auth_pending';

    public function __construct(
        private readonly Session $session,
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher = new PasswordHasher(),
        private readonly Totp $totp = new Totp(),
    ) {
    }

    public function check(): bool
    {
        return $this->id() !== null;
    }

    public function id(): int|string|null
    {
        $id = $this->session->get(self::KEY);

        return is_int($id) || is_string($id) ? $id : null;
    }

    public function user(): ?User
    {
        $id = $this->id();

        return $id === null ? null : $this->users->findById($id);
    }

    /**
     * Verifies credentials. Returns true when the password is right — which is
     * either a completed login, or a pending one when the account has two-factor.
     */
    public function attempt(string $login, string $password, string $column = 'email'): bool
    {
        $user = $this->users->findOneBy($column, $login);

        // The verification runs even when no user matches, against a real dummy
        // hash: refusing instantly would turn the form into a user enumerator.
        $hash = $user instanceof User ? $user->passwordHash() : PasswordHasher::DUMMY_HASH;
        $valid = $this->hasher->verify($password, $hash);

        if (!$user instanceof User || !$valid) {
            return false;
        }

        $secret = $user->twoFactorSecret();

        if (is_string($secret) && $secret !== '') {
            $this->session->set(self::PENDING, $user->id());

            return true;
        }

        $this->login($user);

        return true;
    }

    /** Logs a known user in. The session id is renewed first: no fixation. */
    public function login(User $user): void
    {
        $this->session->regenerate();
        $this->session->set(self::KEY, $user->id());
        $this->session->remove(self::PENDING);
    }

    public function logout(): void
    {
        $this->session->remove(self::KEY);
        $this->session->remove(self::PENDING);
        $this->session->regenerate();
    }

    public function requiresTwoFactorConfirmation(): bool
    {
        return $this->pending() instanceof User;
    }

    /** Completes a pending login with a code from the authenticator app. */
    public function confirmTwoFactor(string $code): bool
    {
        $user = $this->pending();

        if (!$user instanceof User) {
            return false;
        }

        $secret = $user->twoFactorSecret();

        if (!is_string($secret) || $secret === '' || !$this->totp->verify($secret, $code)) {
            return false;
        }

        $this->login($user);

        return true;
    }

    private function pending(): ?User
    {
        $id = $this->session->get(self::PENDING);

        if (!is_int($id) && !is_string($id)) {
            return null;
        }

        return $this->users->findById($id);
    }
}
