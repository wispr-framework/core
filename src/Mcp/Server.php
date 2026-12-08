<?php

declare(strict_types=1);

namespace Wispr\Mcp;

use Wispr\ErrorCatalogue;
use Wispr\Kernel;
use Wispr\Map\MapCompiler;
use Wispr\Surface;

/**
 * The MCP surface: JSON-RPC 2.0 over stdio, one message per line.
 *
 * Every capability the kernel ships must appear here, and every tool answers from
 * the compiled map — never from a second description of it. An agent that can call
 * these tools is grounded on the application instead of guessing at it.
 */
final class Server
{
    private const PROTOCOL = '2024-11-05';

    public function __construct(private readonly string $root)
    {
    }

    /**
     * Handles one decoded message. Returns null for a notification, which by
     * protocol gets no response.
     *
     * @param array<string, mixed> $message
     * @return array<string, mixed>|null
     */
    public function handle(array $message): ?array
    {
        $method = $message['method'] ?? null;

        if (!is_string($method)) {
            return null;
        }

        $id = $message['id'] ?? null;

        return match ($method) {
            'initialize' => $this->respond($id, [
                'protocolVersion' => self::PROTOCOL,
                'capabilities' => (object) ['tools' => (object) []],
                'serverInfo' => ['name' => 'wispr', 'version' => '0.1.0'],
            ]),
            'tools/list' => $this->respond($id, ['tools' => $this->tools()]),
            'tools/call' => $this->call($id, $message['params'] ?? null),
            'ping' => $this->respond($id, (object) []),
            // notifications/initialized and anything unknown: no answer.
            default => null,
        };
    }

    /** Reads stdin until it closes. */
    public function run(): int
    {
        $input = fopen('php://stdin', 'r');
        $output = fopen('php://stdout', 'w');

        if ($input === false || $output === false) {
            return 1;
        }

        while (($line = fgets($input)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $message = json_decode($line, true);

            if (!is_array($message)) {
                fwrite($output, json_encode($this->error(null, -32700, 'Parse error'), JSON_UNESCAPED_SLASHES) . "\n");
                fflush($output);

                continue;
            }

            $response = $this->handle($message);

            if ($response === null) {
                continue;
            }

            fwrite($output, json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
            fflush($output);
        }

        return 0;
    }

    /** @return list<array<string, mixed>> */
    private function tools(): array
    {
        return [
            [
                'name' => 'wispr_describe',
                'description' => 'The whole surface of the application: every route with its handler and injected arguments, every console command, every error code. Answers from app.map.php.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            ],
            [
                'name' => 'wispr_explain',
                'description' => 'What a Wispr error code means, its HTTP status, and the fix to apply.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['code' => ['type' => 'string', 'description' => 'An error code, for example E_MAP_STALE.']],
                    'required' => ['code'],
                ],
            ],
            [
                'name' => 'wispr_map_check',
                'description' => 'Whether the committed app.map.php still matches the code. Answers ok or stale, and never rewrites the file.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            ],
            [
                'name' => 'wispr_map',
                'description' => 'Recompiles app.map.php from the attributes and returns how many routes and commands it wrote. Run it after adding or renaming a route.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function call(mixed $id, mixed $params): array
    {
        $name = is_array($params) && is_string($params['name'] ?? null) ? $params['name'] : '';
        $arguments = is_array($params) && is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $text = match ($name) {
                'wispr_describe' => $this->describe(),
                'wispr_explain' => $this->explain($arguments['code'] ?? null),
                'wispr_map_check' => $this->mapCheck(),
                'wispr_map' => $this->map(),
                default => throw new \InvalidArgumentException('Unknown tool: ' . $name),
            };

            return $this->respond($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => false]);
        } catch (\Throwable $e) {
            return $this->respond($id, ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
        }
    }

    private function describe(): string
    {
        $kernel = new Kernel(require $this->root . '/app.map.php');

        return (string) json_encode(Surface::of($kernel->map()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    private function explain(mixed $code): string
    {
        if (!is_string($code) || $code === '') {
            throw new \InvalidArgumentException('wispr_explain needs a code, for example E_MAP_STALE.');
        }

        $entry = ErrorCatalogue::of($code);

        return sprintf("%s - status %d\n%s\nfix: %s", $code, $entry['status'], $entry['message'], $entry['fix']);
    }

    private function mapCheck(): string
    {
        $compiler = new MapCompiler((require $this->root . '/boot.php')['scan'], $this->root);
        $rendered = $compiler->render($compiler->compile());
        $current = is_file($this->root . '/app.map.php') ? (string) file_get_contents($this->root . '/app.map.php') : '';

        return $current === $rendered
            ? 'ok - app.map.php matches the code'
            : 'stale - app.map.php does not match the code. Run wispr_map.';
    }

    private function map(): string
    {
        $compiler = new MapCompiler((require $this->root . '/boot.php')['scan'], $this->root);
        $map = $compiler->compile();
        file_put_contents($this->root . '/app.map.php', $compiler->render($map));

        return sprintf('map written: %d routes, %d commands', count($map['routes']), count($map['commands']));
    }

    /** @return array<string, mixed> */
    private function respond(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /** @return array<string, mixed> */
    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
