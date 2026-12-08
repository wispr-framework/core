<?php

declare(strict_types=1);

namespace Wispr\Validation;

/**
 * A rule name the framework does not know.
 *
 * The legacy validator returned true for an unknown rule: a typo in 'required'
 * validated everything. Typing is not a detail here, it is the bug.
 *
 * This is a programming error, not a client error: it is thrown when the rules
 * are read, never as a 422.
 */
final class UnknownRule extends \LogicException
{
    public static function named(string $rule, string $field): self
    {
        return new self(sprintf(
            'Unknown validation rule "%s" on field "%s". Known rules: %s.',
            $rule,
            $field,
            implode(', ', Validator::RULES),
        ));
    }

    public static function missingArgument(string $rule, string $field): self
    {
        return new self(sprintf(
            'Validation rule "%s" on field "%s" requires an argument, for example "%s:3".',
            $rule,
            $field,
            $rule,
        ));
    }
}
