<?php

declare(strict_types=1);

/**
 * The escape helper: the one global the kernel keeps.
 *
 * Escaping is the default, and raw output must be asked for explicitly. A
 * second helper with the same name and different semantics is a trap, so this
 * is the only one.
 */
if (!function_exists('e')) {
    function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
