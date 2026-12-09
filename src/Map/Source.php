<?php

declare(strict_types=1);

namespace Wispr\Map;

use Wispr\ErrorCatalogue;

/**
 * The source tree, as the compiler and the guard both need to see it.
 * One walk, one definition of "what is a source file", so a fingerprint can
 * never disagree with the thing that produced it.
 */
final class Source
{
    /** @return list<string> absolute paths, sorted */
    public static function phpFiles(string $directory): array
    {
        $files = [];

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            );
        } catch (\UnexpectedValueException) {
            // A scan prefix pointing at a directory that does not exist or cannot
            // be read is a configuration mistake, and it must say so: the raw
            // exception names an internal SPL class and no path the user set.
            throw ErrorCatalogue::error('E_MAP_SCAN_UNREADABLE', ['path' => $directory]);
        }

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * A hash of the contents of every source file, keyed by PSR-4 prefix.
     *
     * Contents, never mtimes: a git checkout or a deploy rewrites mtimes
     * without touching a byte, and would otherwise fail every verification.
     *
     * SHA-256 rather than SHA-1: this is a consistency check, not a security
     * boundary, but a framework that advertises security by design should not
     * ship a primitive that reviewers have to question. Fields are separated by
     * NUL bytes so a concatenation can never be read two ways.
     *
     * @param array<string, string> $prefixes prefix => directory relative to $baseDir
     */
    public static function fingerprint(array $prefixes, string $baseDir): string
    {
        $lines = [];

        foreach ($prefixes as $prefix => $relative) {
            $absolute = $baseDir . '/' . $relative;

            if (!is_dir($absolute)) {
                continue;
            }

            $base = rtrim(str_replace('\\', '/', (string) realpath($absolute)), '/');

            foreach (self::phpFiles($absolute) as $file) {
                $path = str_replace('\\', '/', (string) realpath($file));
                $lines[] = $prefix . "\0" . substr($path, strlen($base) + 1) . "\0" . hash_file('sha256', $file);
            }
        }

        sort($lines);

        return hash('sha256', implode("\0", $lines));
    }
}
