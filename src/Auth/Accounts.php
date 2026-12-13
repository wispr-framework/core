<?php

declare(strict_types=1);

namespace Wispr\Auth;

/**
 * The kernel asks where users come from; the screens also need to create one and
 * to change a password. Two extra methods, no ORM, no schema knowledge.
 */
interface Accounts extends UserRepository
{
    public function findOneBy(string $column, string $value): ?Account;

    public function findById(int|string $id): ?Account;

    /**
     * @param string|null $publicName the name the person chose for their link, already
     *        a slug; null means "derive one", which is what a caller with no form does
     */
    public function create(string $email, string $name, string $passwordHash, ?string $publicName = null): Account;

    public function updatePassword(User $user, string $passwordHash): void;

    /**
     * Records that the address was proved. Called from the link, once: the
     * first confirmation wins and a second link changes nothing.
     */
    public function markEmailVerified(int|string $id): void;
}
