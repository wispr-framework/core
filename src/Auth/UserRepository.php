<?php

declare(strict_types=1);

namespace Wispr\Auth;

/**
 * Where users come from. The framework never touches SQL: an application binds
 * this to its database, and a test binds it to an array.
 */
interface UserRepository
{
    /**
     * @param string $column A column the application knows about, e.g. 'email'.
     *                       Never user input.
     */
    public function findOneBy(string $column, string $value): ?User;

    public function findById(int|string $id): ?User;
}
