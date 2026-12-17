<?php

declare(strict_types=1);

namespace Wispr\Cli;

/**
 * Static security checks over an application: `wispr audit`.
 *
 * The audit is a reviewer that never gets tired, not a pentest: it looks for the
 * mistakes a code review catches by reading — a state-changing route whose
 * handler never checks the CSRF token, a query built by interpolation, a value
 * printed without `e()`, a secret shape in a source file, a front controller
 * that forgot the production guard or the security headers, an .env that git
 * would track.
 *
 * Every finding names a file and a line; a deliberate exception is written next
 * to the code as `audit-ignore: <check> <reason>` so the next reader sees why.
 * The report is data (an array of findings), so the CLI formats it and a test
 * asserts on it without HTTP.
 */
final class Audit
{
    private const STATE_CHANGING = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** What a state-changing handler must call to prove the request came from the site. */
    private const GUARD = '/guardStrict\s*\(|->guard\s*\(|->verify\s*\(|->posted\s*\(|assertToken\s*\(/';

    private const IGNORE = '/audit-ignore:\s*([a-z-]+)/';

    /** Shapes no source file should ever carry. */
    private const SECRETS = [
        '/-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----/' => 'a private key block',
        '/\bAKIA[0-9A-Z]{16}\b/' => 'an AWS access key id',
        '/\bsk_live_[A-Za-z0-9]{10,}/' => 'a live Stripe secret key',
        '/\bghp_[A-Za-z0-9]{20,}/' => 'a GitHub personal access token',
    ];

    /**
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public function run(string $root): array
    {
        $issues = [];

        foreach ($this->sources($root) as $relative => $path) {
            $text = (string) file_get_contents($path);

            $issues = [...$issues, ...self::rawSql($relative, $text)];
            $issues = [...$issues, ...self::rawOutput($relative, $text)];
            $issues = [...$issues, ...self::secrets($relative, $text)];
        }

        $issues = [...$issues, ...$this->routes($root)];
        $issues = [...$issues, ...self::frontController($root)];
        $issues = [...$issues, ...self::ignoreFile($root)];
        $issues = [...$issues, ...self::headers($root)];

        return $issues;
    }

    /**
     * Every PHP file the application may edit: what `boot.php` scans, plus the
     * front controller. Vendor and var/ are not ours to fix.
     *
     * @return array<string, string> path relative to the root => absolute path
     */
    public function sources(string $root): array
    {
        $boot = $root . '/boot.php';

        if (!is_file($boot)) {
            return [];
        }

        $parsed = require $boot;

        if (!is_array($parsed) || !is_array($parsed['scan'] ?? null)) {
            return [];
        }

        $files = [];
        $rootReal = rtrim((string) realpath($root), '/');

        foreach ($parsed['scan'] as $prefix => $directory) {
            if (!is_string($directory) || !is_dir($directory)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                $absolute = (string) realpath($file->getPathname());
                $relative = str_starts_with($absolute, $rootReal . '/')
                    ? substr($absolute, strlen($rootReal) + 1)
                    : $absolute;

                $files[$relative] = $absolute;
            }
        }

        $index = $rootReal . '/public/index.php';

        if (is_file($index)) {
            $files['public/index.php'] = $index;
        }

        ksort($files);

        return $files;
    }

    /**
     * A query or exec whose argument is built from a variable — the shape every
     * injection starts with.
     *
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public static function rawSql(string $file, string $text): array
    {
        if (self::ignored($text, 'raw-sql')) {
            return [];
        }

        // The receiver names a database ($db, $pdo, $this->pdo, $connection…) and the
        // argument carries a variable. An XPath selector ($xpath->query('//meta[@' …)) is
        // not SQL — the receiver is what tells the two apart, not the method name.
        $pattern = '/(\$[A-Za-z_][\w]*(?:\s*->\s*[A-Za-z_]\w*)*)\s*->\s*(query|exec|prepare)\s*\(\s*(?:"[^"]*\$|\'[^\']*\$|"[^"]*"\s*\.|\'[^\']*\'\s*\.)/';

        $issues = [];

        foreach (self::lines($text) as $number => $line) {
            if (preg_match_all($pattern, $line, $matches, PREG_SET_ORDER) === 0) {
                continue;
            }

            foreach ($matches as $match) {
                if (preg_match('/(db|pdo|conn|sql|database|mysqli|link)/i', $match[1]) === 1) {
                    $issues[] = self::issue('error', 'raw-sql', $file, $number + 1, 'query argument interpolates a variable; bind it instead');

                    break;
                }
            }
        }

        return $issues;
    }

    /**
     * A variable printed straight into HTML: `<?= $var`, `echo $this->x` — the
     * one thing `e()` exists to prevent.
     *
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public static function rawOutput(string $file, string $text): array
    {
        if (self::ignored($text, 'raw-output')) {
            return [];
        }

        $issues = [];

        foreach (self::lines($text) as $number => $line) {
            if (preg_match('/<\?=\s*\$|(?<![:\w])echo\s+\$|(?<![:\w])print\s+\$/', $line) === 1) {
                $issues[] = self::issue('error', 'raw-output', $file, $number + 1, 'printed without e()');
            }
        }

        return $issues;
    }

    /**
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public static function secrets(string $file, string $text): array
    {
        if (self::ignored($text, 'secret')) {
            return [];
        }

        $issues = [];

        foreach (self::SECRETS as $pattern => $what) {
            foreach (self::lines($text) as $number => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $issues[] = self::issue('error', 'secret', $file, $number + 1, 'a source file carries ' . $what);
                }
            }
        }

        return $issues;
    }

    /**
     * Every state-changing route's handler proves the request came from the site.
     *
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public function routes(string $root): array
    {
        $mapFile = $root . '/app.map.php';

        if (!is_file($mapFile)) {
            return [self::issue('error', 'map', 'app.map.php', null, 'no map: run wispr map first')];
        }

        /** @var mixed $map */
        $map = require $mapFile;

        if (!is_array($map) || !is_array($map['routes'] ?? null)) {
            return [self::issue('error', 'map', 'app.map.php', null, 'app.map.php does not return a route list')];
        }

        $issues = [];
        $rootReal = rtrim((string) realpath($root), '/');

        foreach ($map['routes'] as $route) {
            if (!is_array($route) || !in_array($route['verb'] ?? '', self::STATE_CHANGING, true)) {
                continue;
            }

            $handler = $route['handler'] ?? null;

            if (!is_array($handler) || count($handler) !== 2) {
                continue;
            }

            [$class, $method] = $handler;

            if (!is_string($class) || !is_string($method) || !class_exists($class)) {
                $issues[] = self::issue(
                    'error',
                    'map',
                    'app.map.php',
                    null,
                    ($route['path'] ?? '?') . ' names ' . (is_string($class) ? $class : '?') . ', which does not load: regenerate the map',
                );

                continue;
            }

            if (!method_exists($class, $method)) {
                $issues[] = self::issue(
                    'error',
                    'map',
                    'app.map.php',
                    null,
                    ($route['path'] ?? '?') . ' names ' . $class . '::' . $method . ', which does not exist: regenerate the map',
                );

                continue;
            }

            $reflection = new \ReflectionMethod($class, $method);
            $path = $reflection->getFileName();

            if ($path === false) {
                continue;
            }

            $path = (string) realpath($path);
            $relative = str_starts_with($path, $rootReal . '/')
                ? substr($path, strlen($rootReal) + 1)
                : $path;

            $lines = (array) preg_split('/(?<=\n)/', (string) file_get_contents($path));
            // The docblock counts: a deliberate exception is written there, above the method.
            $source = ($reflection->getDocComment() ?: '') . "\n" . implode('', array_slice(
                $lines,
                $reflection->getStartLine() - 1,
                max(1, $reflection->getEndLine() - $reflection->getStartLine() + 1),
            ));

            if (preg_match(self::GUARD, $source) === 1 || self::ignored($source, 'csrf')) {
                continue;
            }

            $issues[] = self::issue(
                'error',
                'csrf',
                $relative,
                $reflection->getStartLine(),
                strtoupper((string) $route['verb']) . ' ' . (string) $route['path'] . ' (' . $class . '::' . $method . ') has no CSRF check',
            );
        }

        return $issues;
    }

    /**
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public static function frontController(string $root): array
    {
        $index = $root . '/public/index.php';

        if (!is_file($index)) {
            return [self::issue('warning', 'prod-guard', 'public/index.php', null, 'no front controller found')];
        }

        $text = (string) file_get_contents($index);
        $issues = [];

        $hasGuard = str_contains($text, 'APP_ENV') && str_contains($text, 'https://') && str_contains($text, 'prod');

        if (!$hasGuard) {
            $issues[] = self::issue(
                'error',
                'prod-guard',
                'public/index.php',
                null,
                'no APP_ENV=prod + https:// guard: a production host over plain http would boot',
            );
        }

        return $issues;
    }

    /**
     * The security headers are the framework's now: a front controller that sends
     * neither `Security\Headers` nor a CSP of its own is one that forgot them.
     *
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public static function headers(string $root): array
    {
        $index = $root . '/public/index.php';

        if (!is_file($index)) {
            return [];
        }

        $text = (string) file_get_contents($index);

        if (str_contains($text, 'Security\\Headers') || str_contains($text, 'Content-Security-Policy')) {
            return [];
        }

        return [self::issue('warning', 'csp', 'public/index.php', null, 'no Content-Security-Policy: use Wispr\\Security\\Headers')];
    }

    /**
     * `.env` and `var/` stay out of git; a repository without the two lines is one
     * push away from publishing its secrets.
     *
     * @return list<array{severity: string, check: string, file: string, line: int|null, message: string}>
     */
    public static function ignoreFile(string $root): array
    {
        $ignore = $root . '/.gitignore';

        if (!is_file($ignore)) {
            return [self::issue('warning', 'gitignore', '.gitignore', null, 'no .gitignore: .env and var/ could be committed')];
        }

        $lines = array_map(static fn (string $line): string => trim($line), self::lines((string) file_get_contents($ignore), false));

        $issues = [];

        foreach (['.env' => '/^\/?\.env$/', 'var/' => '/^\/?var\/?$/'] as $what => $pattern) {
            $found = false;

            foreach ($lines as $line) {
                if (preg_match($pattern, $line) === 1) {
                    $found = true;

                    break;
                }
            }

            if (!$found) {
                $issues[] = self::issue('warning', 'gitignore', '.gitignore', null, "$what is not ignored");
            }
        }

        return $issues;
    }

    /** @return list<string> */
    private static function lines(string $text, bool $keepNewlines = true): array
    {
        $lines = preg_split('/(?<=\n)/', $text) ?: [];

        return $keepNewlines ? $lines : array_map(static fn (string $line): string => rtrim($line, "\r\n"), $lines);
    }

    private static function ignored(string $text, string $check): bool
    {
        return preg_match('/audit-ignore:\s*' . preg_quote($check, '/') . '\b/', $text) === 1;
    }

    /**
     * @return array{severity: string, check: string, file: string, line: int|null, message: string}
     */
    private static function issue(string $severity, string $check, string $file, ?int $line, string $message): array
    {
        return ['severity' => $severity, 'check' => $check, 'file' => $file, 'line' => $line, 'message' => $message];
    }
}
