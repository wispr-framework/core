<?php

declare(strict_types=1);

namespace Wispr;

/**
 * The packages an application scans, read from Composer instead of copied.
 *
 * A scan prefix says "this directory contributes routes". Written by hand in
 * boot.php it is a silent trap: a package that renames its namespace keeps
 * autoloading — Composer reads its composer.json — while the map stops seeing its
 * controllers, so the route simply does not exist any more. No error, no warning,
 * a page that answers 404 and a class that resolves perfectly.
 *
 * So boot.php names packages, and the prefixes come from their own composer.json:
 * the file that defines a name is the file a rename edits, and there is only one
 * of those.
 */
final class Packages
{
    /**
     * @return array<string, string> PSR-4 prefix => directory, with a trailing slash
     */
    public static function scan(string $vendorDirectory, string ...$names): array
    {
        $vendor = rtrim($vendorDirectory, '/');
        $prefixes = [];

        foreach ($names as $name) {
            $composer = $vendor . '/' . $name . '/composer.json';

            // A package listed as contributing routes but absent from vendor/ is
            // a broken install, not an optional dependency: say so here, where the
            // name is known, rather than mapping a directory that is not there.
            if (!is_file($composer)) {
                throw ErrorCatalogue::error('E_PACKAGE_NOT_INSTALLED', ['package' => $name]);
            }

            $declared = json_decode((string) file_get_contents($composer), true);
            $map = is_array($declared) ? ($declared['autoload']['psr-4'] ?? null) : null;

            if (!is_array($map)) {
                continue;
            }

            foreach ($map as $prefix => $directories) {
                // PSR-4 allows a list of directories per prefix; the last one wins
                // here because a scan needs one path, and a package that splits its
                // sources across two roots is a package to fix, not to support.
                foreach ((array) $directories as $directory) {
                    $prefixes[(string) $prefix] = $vendor . '/' . $name . '/' . trim((string) $directory, '/') . '/';
                }
            }
        }

        return $prefixes;
    }
}
