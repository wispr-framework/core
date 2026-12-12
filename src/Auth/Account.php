<?php

declare(strict_types=1);

namespace Wispr\Auth;

/**
 * A user the auth screens can talk about: the kernel's User, plus the two fields
 * an email or a form needs. The application implements it; no package knows a
 * schema.
 */
interface Account extends User
{
    public function email(): string;

    public function name(): string;

    /**
     * When this address was proved, or null while it has not been.
     *
     * The screens read it to decide what an account may do before confirmation —
     * publish, promise, collect — and the application decides what to write.
     */
    public function emailVerifiedAt(): ?string;
}
