<?php

declare(strict_types=1);

namespace Wispr\Map;

use Wispr\ErrorCatalogue;

/**
 * Production boots from the committed map, and only from a map that still
 * describes the code. A stale map is refused at boot rather than served as a
 * 404 three hours later: the cheapest moment to notice is the one before the
 * first request.
 */
final class MapGuard
{
    /**
     * @param array{routes?: list<array>, commands?: list<array>, sources?: array{prefixes?: array<string, string>, fingerprint?: string}} $map
     * @param string $baseDir the directory holding app.map.php
     */
    public static function verify(array $map, string $baseDir): void
    {
        $expected = $map['sources']['fingerprint'] ?? null;

        // A map without a fingerprint was written by an older compiler: there
        // is nothing to compare, and refusing to boot would be worse.
        if ($expected === null) {
            return;
        }

        $actual = Source::fingerprint($map['sources']['prefixes'] ?? [], $baseDir);

        if (hash_equals($expected, $actual)) {
            return;
        }

        throw ErrorCatalogue::error('E_MAP_STALE', ['base' => $baseDir]);
    }
}
