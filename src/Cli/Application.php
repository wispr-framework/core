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
use Wispr\Surface;

/**
 * The framework CLI, shared by every application.
 *
 * An app's bin/wispr is three lines: it hands its root and its argv to this
 * class. Five commands, no more: map, describe, explain, serve, and whatever the
 * map discovered.
 */
final class Application
{
    /** @param list<string> $argv */
    public static function main(string $root, array $argv, ?Container $container = null): int
    {
        $command = $argv[1] ?? 'help';
        $output = new Output();

        return match ($command) {
            'map' => self::map($root, $argv, $output),
            'describe' => self::describe($root, $argv, $output),
            'explain' => self::explain($argv, $output),
            'serve' => self::serve($root, $argv, $output),
            'mcp' => self::mcp($root, $output),
            'help', '--help', '-h' => self::help($output),
            default => self::run($root, $command, $argv, $output, $container),
        };
    }

    /** @param list<string> $argv */
    private static function map(string $root, array $argv, Output $output): int
    {
        $compiler = new MapCompiler((require $root . '/boot.php')['scan'], $root);
        $map = $compiler->compile();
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
        $output->line('  wispr describe [--json] print the whole surface of the app');
        $output->line('  wispr explain CODE      what a failure means and how to fix it');
        $output->line('  wispr serve [addr]      start the development server');
        $output->line('  wispr mcp               serve the map to an agent over MCP (stdio)');
        $output->line('  wispr <command>         run a discovered console command');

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
