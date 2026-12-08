<?php

declare(strict_types=1);

namespace Wispr\Auth;

/**
 * What the authenticator needs to know about a user. An interface, not a base
 * class: the application owns its model, the framework only asks three questions.
 */
interface User
{
    public function id(): int|string;

    /** The stored hash, as produced by PasswordHasher. */
    public function passwordHash(): string;

    /** The base32 TOTP secret, or null when two-factor is off. */
    public function twoFactorSecret(): ?string;
}
