<?php

declare(strict_types=1);

namespace Wispr;

/**
 * The whole site, closed on purpose — one file, and nothing else has to work.
 *
 * `wispr ooo` writes var/ooo; the front controller reads it before the kernel, the
 * session or the database and answers 503 with a small page. That is the difference
 * with Laravel's `down`: no artisan command boots the app, no compiled view, no
 * configuration — the check survives the very failure that closed the site (a bad
 * release, a broken database).
 *
 * `wispr live` deletes the file; the next request is served normally.
 */
final class OutOfOrder
{
    public const FILE = 'ooo';

    public static function path(string $root): string
    {
        return rtrim($root, '/') . '/var/' . self::FILE;
    }

    /**
     * The note left by `wispr ooo`, or null when the site is live. An empty string is
     * a closed site with no note.
     */
    public static function note(string $root): ?string
    {
        $file = self::path($root);

        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);

        return is_string($raw) ? trim($raw) : '';
    }

    public static function close(string $root, string $note = ''): void
    {
        $dir = dirname(self::path($root));

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        file_put_contents(self::path($root), trim($note));
    }

    /** @return bool true when it was closed and is now live again */
    public static function open(string $root): bool
    {
        $file = self::path($root);

        if (!is_file($file)) {
            return false;
        }

        return @unlink($file);
    }

    /**
     * The 503 page. It carries its own styles (the stylesheet may be part of what
     * is broken): the policy for this response allows inline style and nothing else,
     * and no script runs on it.
     */
    public static function response(string $note = ''): Response
    {
        return Response::html(self::page($note), 503)
            ->withHeader('Retry-After', '3600')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'")
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'no-referrer');
    }

    private static function page(string $note): string
    {
        $extra = $note === '' ? '' : '<p class="note">' . htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';

        return '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex">'
            . '<title>Out of order</title>'
            . '<style>'
            . 'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f7f5f0;color:#1c1a16;'
            . 'font:16px/1.55 system-ui,-apple-system,Segoe UI,sans-serif}'
            . 'main{max-width:34rem;padding:2.5rem 1.5rem;text-align:center}'
            . 'h1{font-size:2rem;line-height:1.15;margin:0 0 .75rem}'
            . 'p{margin:.5rem 0;color:#4a463d}'
            . '.fr{color:#6b665a}'
            . '.note{margin-top:1.25rem;color:#1c1a16;font-weight:600}'
            . '</style></head><body><main>'
            . '<h1>Out of order</h1>'
            . '<p>This site is closed for a moment. Please come back shortly.</p>'
            . '<p class="fr" lang="fr">Ce site est momentanément fermé. Reviens dans un instant.</p>'
            . $extra
            . '</main></body></html>';
    }
}
