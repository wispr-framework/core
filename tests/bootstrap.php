<?php

declare(strict_types=1);

/**
 * The kernel's own tests, shipped with the package.
 *
 * They live here rather than only in an application so the published archive can
 * prove itself: a clone plus `composer install` runs this, with no app and no
 * workshop around it.
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Wispr\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

require $root . '/src/helpers.php';
require $root . '/tests/Harness.php';
