<?php

declare(strict_types=1);

namespace Wispr\Cli;

use Wispr\Console\Args;
use Wispr\Console\Output;
use Wispr\Container;
use Wispr\ErrorCatalogue;
use Wispr\Kernel;
use Wispr\Map\MapCompiler;
use Wispr\Mcp\Server;
use Wispr\OutOfOrder;
use Wispr\Surface;

/**
 * The framework CLI, shared by every application.
 *
 * An app's bin/wispr is three lines: it hands its root and its argv to this
 * class. The fixed commands — map, describe, explain, serve, mcp, new — plus
 * whatever the map discovered.
 */
final class Application
{
    /**
     * The archetypes `wispr new` knows, and the package each one installs.
     *
     * An explicit list, not "whatever Composer can resolve": a typo must fail
     * with a sentence rather than silently create a blank project.
     *
     * @var array<string, string>
     */
    public const ARCHETYPES = [
        'blank' => 'wispr/app',
        'api' => 'wispr/api',
        'blog' => 'wispr/blog',
    ];

    private const NEW_USAGE = 'usage: wispr new <blank|api|blog> <directory>';

    /** @param list<string> $argv */
    public static function main(string $root, array $argv, ?Container $container = null): int
    {
        $command = $argv[1] ?? 'help';
        $output = new Output();

        return match ($command) {
            'map' => self::map($root, $argv, $output),
            'audit' => self::audit($root, $argv, $output),
            'describe' => self::describe($root, $argv, $output),
            'explain' => self::explain($argv, $output),
            'serve' => self::serve($root, $argv, $output),
            'mcp' => self::mcp($root, $output),
            'ooo' => self::outOfOrder($root, $argv, $output),
            'live' => self::live($root, $output),
            'new' => self::create($root, $argv, $output),
            'help', '--help', '-h' => self::help($output),
            default => self::run($root, $command, $argv, $output, $container),
        };
    }

    /**
     * Validate `wispr new` before it touches the disk or the network.
     *
     * Kept apart from `create()` so the rules are testable without Composer:
     * a known archetype is accepted, an unknown one is refused, the directory
     * must stay under the current working directory, and it must be empty.
     *
     * @param list<string> $argv the full argv, command included
     * @return array{ok: bool, package: string, directory: string, path: string, messages: list<string>}
     */
    public static function planNew(string $cwd, array $argv): array
    {
        $archetype = $argv[2] ?? '';
        $directory = $argv[3] ?? '';

        if ($archetype === '' || $directory === '') {
            return self::refuseNew(self::NEW_USAGE);
        }

        if (!isset(self::ARCHETYPES[$archetype])) {
            return self::refuseNew(sprintf('unknown archetype: %s', $archetype), self::NEW_USAGE);
        }

        $base = realpath($cwd);
        $base = $base === false ? $cwd : $base;
        $path = self::normalizePath($directory, $base);
        $prefix = rtrim($base, '/') . '/';

        // Lexical, before Composer sees the argument: `../x`, `/etc/x` and a
        // bare `.` all resolve outside (or onto) the working directory.
        if (!str_starts_with($path, $prefix) || $path === rtrim($base, '/')) {
            return self::refuseNew(sprintf('refusing a directory outside the current working directory: %s', $directory));
        }

        if (is_file($path)) {
            return self::refuseNew(sprintf('refusing to write over a file: %s', $directory));
        }

        if (is_dir($path)) {
            // An existing symlink can point out of the tree even when its
            // name does not; the realpath decides.
            $real = realpath($path);

            if ($real !== false && !str_starts_with($real, $prefix)) {
                return self::refuseNew(sprintf('refusing a directory outside the current working directory: %s', $directory));
            }

            $entries = scandir($path);

            if ($entries !== false && array_diff($entries, ['.', '..']) !== []) {
                return self::refuseNew(sprintf('refusing to write into a non-empty directory: %s', $directory));
            }
        }

        return [
            'ok' => true,
            'package' => self::ARCHETYPES[$archetype],
            'directory' => $directory,
            'path' => $path,
            'messages' => [],
        ];
    }

    /**
     * @return array{ok: bool, package: string, directory: string, path: string, messages: list<string>}
     */
    private static function refuseNew(string $message, ?string $usage = null): array
    {
        return [
            'ok' => false,
            'package' => '',
            'directory' => '',
            'path' => '',
            'messages' => $usage === null ? [$message] : [$message, $usage],
        ];
    }

    /**
     * Resolve a path against a base without touching the filesystem: the
     * directory does not exist yet, so realpath() cannot be used.
     */
    private static function normalizePath(string $path, string $base): string
    {
        $path = str_replace('\\', '/', $path);
        $absolute = str_starts_with($path, '/') ? $path : rtrim($base, '/') . '/' . $path;
        $segments = [];

        foreach (explode('/', $absolute) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return '/' . implode('/', $segments);
    }

    /**
     * `wispr new <archetype> <directory>`: the thin wrapper the docs promised.
     * Composer does the install; this decides whether the arguments say so.
     *
     * @param list<string> $argv
     */
    private static function create(string $root, array $argv, Output $output): int
    {
        $cwd = getcwd();
        $plan = self::planNew($cwd === false ? $root : $cwd, $argv);

        if (!$plan['ok']) {
            foreach ($plan['messages'] as $message) {
                $output->error($message);
            }

            return 1;
        }

        $composer = self::composer();

        if ($composer === null) {
            $output->error('composer is not on PATH. Install Composer, then run:');
            $output->line('  ' . self::createProjectCommand('composer', $plan));

            return 1;
        }

        $command = self::createProjectCommand($composer, $plan);
        $output->line($command);
        passthru($command, $status);

        return (int) $status;
    }

    /** @param array{package: string, path: string} $plan */
    private static function createProjectCommand(string $composer, array $plan): string
    {
        // Quote the binary only when it needs it: /usr/bin/composer is
        // readable, a path with a space is not.
        $binary = preg_match('#^[A-Za-z0-9_./-]+$#', $composer) === 1
            ? $composer
            : escapeshellarg($composer);

        return sprintf(
            '%s create-project %s %s --stability=alpha',
            $binary,
            escapeshellarg($plan['package']),
            escapeshellarg($plan['path']),
        );
    }

    /** The Composer binary, looked up on PATH — never assumed to exist. */
    private static function composer(): ?string
    {
        $path = getenv('PATH');
        $path = $path === false ? '' : $path;

        foreach (explode(PATH_SEPARATOR, $path) as $directory) {
            if ($directory === '') {
                continue;
            }

            $candidate = rtrim($directory, '/') . '/composer';

            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param list<string> $argv */
    private static function map(string $root, array $argv, Output $output): int
    {
        $compiler = new MapCompiler((require $root . '/boot.php')['scan'], $root);
        $map = $compiler->compile();

        // Warnings go to stderr and do not fail the command: a map is still written,
        // but a prefix that resolves nothing is exactly how a route disappears
        // without anyone noticing, so it must be said out loud.
        foreach ($map['warnings'] as $warning) {
            $output->error('warning: ' . $warning);
        }

        $rendered = $compiler->render($map);

        if (in_array('--check', $argv, true)) {
            $current = is_file($root . '/app.map.php') ? (string) file_get_contents($root . '/app.map.php') : '';

            if ($current !== $rendered) {
                $output->error('app.map.php is stale. Run: wispr map');

                return 1;
            }

            $output->line('ok - app.map.php matches the code');

            return 0;
        }

        file_put_contents($root . '/app.map.php', $rendered);
        $output->line(sprintf('map written: %d routes, %d commands', count($map['routes']), count($map['commands'])));

        return 0;
    }

    /** @param list<string> $argv */
    /**
     * Static security checks, for CI: a state-changing route without a CSRF check,
     * a query built by interpolation, a value printed without e(), a secret in a
     * source file, a front controller without the production guard or the headers.
     * Exit code 1 on an error — `--strict` also fails on a warning.
     *
     * @param list<string> $argv
     */
    private static function audit(string $root, array $argv, Output $output): int
    {
        $issues = (new Audit())->run($root);
        $errors = count(array_filter($issues, static fn (array $i): bool => $i['severity'] === 'error'));
        $warnings = count($issues) - $errors;

        if (in_array('--json', $argv, true)) {
            $output->line((string) json_encode(
                ['errors' => $errors, 'warnings' => $warnings, 'issues' => $issues],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
            ));
        } else {
            foreach ($issues as $issue) {
                $output->line(sprintf(
                    '%-7s %-11s %s%s  %s',
                    $issue['severity'],
                    $issue['check'],
                    $issue['file'],
                    $issue['line'] === null ? '' : ':' . $issue['line'],
                    $issue['message'],
                ));
            }

            $output->line(sprintf('%d error(s), %d warning(s)', $errors, $warnings));

            if ($errors === 0 && $warnings === 0) {
                $output->line('audit: clean');
            }
        }

        $strict = in_array('--strict', $argv, true);

        return $errors > 0 || ($strict && $warnings > 0) ? 1 : 0;
    }

    private static function describe(string $root, array $argv, Output $output): int
    {
        $kernel = new Kernel(require $root . '/app.map.php');
        $surface = Surface::of($kernel->map());

        if (in_array('--json', $argv, true)) {
            $output->line((string) json_encode($surface, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return 0;
        }

        foreach ($surface['routes'] as $route) {
            $output->line(sprintf('%-6s %-24s %s', $route['verb'], $route['path'], $route['handler']));
        }

        $output->line();

        foreach ($surface['commands'] as $command) {
            $output->line(sprintf('%-6s %-24s %s', 'CLI', $command['name'], $command['description']));
        }

        $output->line();
        $output->line(sprintf(
            '%d routes, %d commands, %d error codes - PHP %s',
            count($surface['routes']),
            count($surface['commands']),
            count($surface['errorCodes']),
            PHP_VERSION,
        ));

        return 0;
    }

    /** @param list<string> $argv */
    private static function explain(array $argv, Output $output): int
    {
        $code = $argv[2] ?? '';

        if ($code === '') {
            $output->error('usage: wispr explain <ERROR_CODE>');

            return 1;
        }

        $entry = ErrorCatalogue::of($code);
        $output->line(sprintf('%s - status %d', $code, $entry['status']));
        $output->note($entry['message']);
        $output->line('  fix: ' . $entry['fix']);

        return 0;
    }

    /** @param list<string> $argv */
    private static function serve(string $root, array $argv, Output $output): int
    {
        $address = $argv[2] ?? '127.0.0.1:8000';
        $documentRoot = $root . '/public';

        $output->line(sprintf('Serving %s on http://%s (Ctrl-C to stop)', $documentRoot, $address));

        passthru(sprintf(
            'APP_ENV=dev %s -S %s -t %s %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($address),
            escapeshellarg($documentRoot),
            escapeshellarg($root . '/public/index.php'),
        ));

        return 0;
    }

    private static function mcp(string $root, Output $output): int
    {
        $output->error('wispr mcp: JSON-RPC over stdio, one message per line');

        return (new Server($root))->run();
    }

    private static function help(Output $output): int
    {
        $output->line('wispr - a PHP 8.6 framework');
        $output->line('  small kernel, explicit map, no magic at boot');
        $output->line();
        $output->line('  wispr map [--check]     rebuild app.map.php from attributes');
        $output->line('  wispr audit [--json]    static security checks over the application');
        $output->line('  wispr describe [--json] print the whole surface of the app');
        $output->line('  wispr explain CODE      what a failure means and how to fix it');
        $output->line('  wispr serve [addr]      start the development server');
        $output->line('  wispr mcp               serve the map to an agent over MCP (stdio)');
        $output->line('  wispr ooo [note]        close the site: every page answers 503 until wispr live');
        $output->line('  wispr live              reopen the site closed by wispr ooo');
        $output->line('  wispr new <type> <dir>  create a project from the blank, api or blog archetype');
        $output->line('  wispr <command>         run a discovered console command');

        return 0;
    }

    /**
     * Out of order: the whole site closed on purpose, for a deploy, a migration or a
     * broken release. Deliberately not Laravel's `down`: the flag is one file the
     * front controller reads before the kernel boots — it works when the application
     * itself cannot boot.
     *
     * @param list<string> $argv
     */
    private static function outOfOrder(string $root, array $argv, Output $output): int
    {
        $note = trim(implode(' ', array_slice($argv, 2)));

        OutOfOrder::close($root, $note);
        $output->line('Out of order: every page answers 503 until `wispr live`' . ($note === '' ? '.' : ": {$note}"));

        return 0;
    }

    private static function live(string $root, Output $output): int
    {
        $output->line(OutOfOrder::open($root) ? 'Live again.' : 'Already live.');

        return 0;
    }

    /**
     * A discovered command is instantiated by the container, so an application
     * that wants its own services in a command hands them in here. Without
     * this, a command whose constructor takes a repository cannot run.
     *
     * @param list<string> $argv
     */
    private static function run(string $root, string $command, array $argv, Output $output, ?Container $container = null): int
    {
        $kernel = new Kernel(require $root . '/app.map.php', $container);

        return $kernel->run($command, Args::parse(array_slice($argv, 2)), $output);
    }
}
