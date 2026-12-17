<?php

declare(strict_types=1);

namespace Wispr;

use Wispr\Console\Args;
use Wispr\Console\Command;
use Wispr\Console\Output;
use Wispr\Map\MapCompiler;
use Wispr\Map\MapGuard;

/**
 * Boots from the compiled map: no scan, no reflection of the application at
 * request time. The binding plan (what to inject, and how) is in the map.
 */
final class Kernel
{
    /** @var list<array{verb: string, path: string, params: list<string>, args: list<array>, handler: array{0: string, 1: string}, regex: string}> */
    private array $routes = [];

    /** @var list<array{name: string, description: string, handler: array{0: string, 1: string}}> */
    private array $commands = [];

    private readonly Container $container;

    /**
     * Development boot: the sources are read now, in memory. Nothing is written,
     * so a route added in the editor is live on the next boot.
     *
     * @param array<string, string> $prefixes
     */
    public static function discover(array $prefixes, ?Container $container = null, bool $verbose = true): self
    {
        return new self((new MapCompiler($prefixes))->compile(), $container, $verbose);
    }

    /**
     * Boot from the compiled map.
     *
     * It does not hash the source tree. Verification costs about 4 µs per
     * source file on a real disk — 772 µs at 200 files, paid on every request
     * in the classic PHP lifecycle, which measured as an eleven-fold drop in
     * throughput. A map that no longer describes the code is a *deployment*
     * error, and the cheapest moment to catch it is the build:
     *
     *     wispr map --check     # recompiles and diffs, exit 1 on drift
     *
     * Set `WISPR_VERIFY_MAP=1` (or pass $verify = true) to also re-check at
     * boot — for a deployment that cannot run the build step, or a runtime that
     * boots once per worker, where the cost is paid once.
     *
     * @param array{routes: list<array>, commands: list<array>, sources?: array<string, mixed>} $map
     */
    public static function fromMap(
        array $map,
        string $baseDir,
        ?Container $container = null,
        bool $verbose = false,
        ?bool $verify = null,
    ): self {
        $verify ??= getenv('WISPR_VERIFY_MAP') === '1';

        if ($verify) {
            MapGuard::verify($map, $baseDir);
        }

        return new self($map, $container, $verbose);
    }

    /** @param array{routes: list<array>, commands: list<array>} $map */
    /** @var null|callable(int, array<string, mixed>): string */
    private static $errorView = null;

    public function __construct(
        private readonly array $map,
        ?Container $container = null,
        private readonly bool $verbose = true,
    ) {
        $this->container = $container ?? new Container();
        $this->routes = self::normaliseRoutes($map['routes']);
        $this->commands = self::normaliseCommands($map['commands']);
    }

    /**
     * @param array<array-key, mixed> $argument
     */
    private static function argument(array $argument, string $key): string
    {
        $value = $argument[$key] ?? null;

        if (!is_string($value)) {
            throw ErrorCatalogue::error('E_MAP_INVALID', ['argument' => $key]);
        }

        return $value;
    }

    /**
     * The map is a file: data, not code. A malformed entry has to fail with a
     * code an operator can act on, not with a TypeError three frames deep.
     *
     * @return list<array{verb: string, path: string, params: list<string>, args: list<array>, handler: array{0: string, 1: string}, regex: string}>
     */
    private static function normaliseRoutes(mixed $raw): array
    {
        $routes = [];

        foreach (is_array($raw) ? $raw : [] as $entry) {
            if (!is_array($entry)) {
                throw ErrorCatalogue::error('E_MAP_INVALID', ['entry' => 'route']);
            }

            $verb = $entry['verb'] ?? null;
            $path = $entry['path'] ?? null;
            $handler = $entry['handler'] ?? null;

            if (!is_string($verb) || !is_string($path) || !is_array($handler)) {
                throw ErrorCatalogue::error('E_MAP_INVALID', ['entry' => 'route']);
            }

            $class = $handler[0] ?? null;
            $method = $handler[1] ?? null;

            if (!is_string($class) || !is_string($method)) {
                throw ErrorCatalogue::error('E_MAP_INVALID', ['route' => $path]);
            }

            $params = $entry['params'] ?? [];
            $args = $entry['args'] ?? [];

            $routes[] = [
                'verb' => $verb,
                'path' => $path,
                'params' => array_values(array_filter(is_array($params) ? $params : [], 'is_string')),
                'args' => array_values(array_filter(is_array($args) ? $args : [], 'is_array')),
                'handler' => [$class, $method],
                'regex' => '#^' . (string) preg_replace('/\{[a-z_]+\}/', '([^/]+)', $path) . '$#',
            ];
        }

        return $routes;
    }

    /**
     * @return list<array{name: string, description: string, handler: array{0: string, 1: string}}>
     */
    private static function normaliseCommands(mixed $raw): array
    {
        $commands = [];

        foreach (is_array($raw) ? $raw : [] as $entry) {
            if (!is_array($entry)) {
                throw ErrorCatalogue::error('E_MAP_INVALID', ['entry' => 'command']);
            }

            $name = $entry['name'] ?? null;
            $description = $entry['description'] ?? null;
            $handler = $entry['handler'] ?? null;

            if (!is_string($name) || !is_string($description) || !is_array($handler)) {
                throw ErrorCatalogue::error('E_MAP_INVALID', ['entry' => 'command']);
            }

            $class = $handler[0] ?? null;
            $method = $handler[1] ?? null;

            if (!is_string($class) || !is_string($method)) {
                throw ErrorCatalogue::error('E_MAP_INVALID', ['command' => $name]);
            }

            $commands[] = [
                'name' => $name,
                'description' => $description,
                'handler' => [$class, $method],
            ];
        }

        return $commands;
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->call($this->resolve($request), $request);
        } catch (HttpError $e) {
            return $this->render($request, $e);
        } catch (\Throwable $e) {
            error_log((string) $e);

            // In development an unexpected error explains itself; in production
            // it keeps a code and an id, and the log owns the detail.
            return $this->render($request, ErrorCatalogue::error('E_INTERNAL', $this->verbose ? [
                'detail' => $e->getMessage(),
                'class' => $e::class,
                'at' => $e->getFile() . ':' . $e->getLine(),
            ] : []));
        }
    }

    public function run(string $name, ?Args $args = null, ?Output $output = null): int
    {
        $args ??= Args::parse([]);
        $output ??= new Output();

        foreach ($this->commands as $command) {
            if ($command['name'] !== $name) {
                continue;
            }

            [$class, $method] = $command['handler'];
            $service = $this->container->get($class);

            if ($service instanceof Command) {
                return $service->run($args, $output);
            }

            // A plain method still runs: the attribute is enough for a command
            // that takes no input.
            $service->{$method}();

            return 0;
        }

        $output->error("Unknown command: {$name}");

        $names = array_column($this->commands, 'name');
        $output->error($names === [] ? 'No command is mapped.' : 'Available: ' . implode(', ', $names));
        $output->error('Run `wispr map` after adding one.');

        return 1;
    }

    /** @return array{routes: list<array>, commands: list<array>} */
    public function map(): array
    {
        return $this->map;
    }

    /** @return list<array{name: string, description: string}> */
    public function commands(): array
    {
        return $this->commands;
    }

    /** @return array{verb: string, path: string, handler: array{0: string, 1: string}, params: array<string, string>, args: list<array>, regex: string} */
    private function resolve(Request $request): array
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }

            $pathMatched = true;

            if ($route['verb'] !== $request->method) {
                continue;
            }

            $params = [];
            foreach ($route['params'] as $index => $name) {
                $params[$name] = urldecode($matches[$index + 1]);
            }

            return [...$route, 'params' => $params];
        }

        throw ErrorCatalogue::error($pathMatched ? 'E_METHOD_NOT_ALLOWED' : 'E_ROUTE_NOT_FOUND');
    }

    /** @param array{verb: string, path: string, handler: array{0: string, 1: string}, params: array<string, string>, args: list<array>, regex: string} $route */
    private function call(array $route, Request $request): Response
    {
        [$class, $method] = $route['handler'];

        try {
            $controller = $this->container->get($class);
        } catch (\RuntimeException $e) {
            error_log($e->getMessage());

            throw ErrorCatalogue::error('E_CONTAINER');
        }

        $arguments = [];

        foreach ($route['args'] as $argument) {
            $kind = $argument['kind'] ?? null;

            if (!is_string($kind)) {
                throw ErrorCatalogue::error('E_MAP_INVALID', ['argument' => 'kind']);
            }

            $arguments[] = match ($kind) {
                'request' => $request,
                'service' => $this->container->get(self::argument($argument, 'class')),
                'param' => $this->cast(
                    $route['params'][self::argument($argument, 'name')] ?? null,
                    is_string($argument['cast'] ?? null) ? $argument['cast'] : null,
                ),
                default => throw ErrorCatalogue::error('E_MAP_INVALID', ['argument' => $kind]),
            };
        }

        $result = $controller->{$method}(...$arguments);

        if (!$result instanceof Response) {
            throw ErrorCatalogue::error('E_HANDLER_INVALID');
        }

        return $result;
    }

    private function cast(?string $value, ?string $cast): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($cast) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            default => $value,
        };
    }

    /**
     * How a refusal looks is the application's business: the kernel knows the code and the
     * fix, not the site's shell. A page left plain is a page a reader thinks is broken.
     *
     * @param callable(int, array<string, mixed>): string $view
     */
    public static function dressErrors(callable $view): void
    {
        self::$errorView = $view;
    }

    private function render(Request $request, HttpError $e): Response
    {
        return self::renderError($request, $e, $this->verbose);
    }

    /**
     * Public because a boot failure happens before a Kernel exists: the front
     * controller still has to answer with the code and the fix.
     *
     * In production a 5xx keeps its code — that is the operator's handle — but
     * loses the fix, the extra payload and its message detail: paths and
     * internals go to the log, under an id the response carries.
     */
    public static function renderError(Request $request, HttpError $e, bool $verbose = true): Response
    {
        $payload = ['code' => $e->errorCode, 'message' => $e->getMessage(), 'fix' => $e->fix] + $e->extra;

        if (!$verbose && $e->status >= 500) {
            $id = bin2hex(random_bytes(6));

            error_log(sprintf(
                '[%s] %s %s | fix: %s | extra: %s',
                $id,
                $e->errorCode,
                $e->getMessage(),
                $e->fix,
                json_encode($e->extra, JSON_UNESCAPED_SLASHES) ?: '{}',
            ));

            $payload = ['code' => $e->errorCode, 'id' => $id, 'message' => 'Internal error.'];
        }

        if ($request->wantsJson()) {
            return Response::json(['error' => $payload], $e->status);
        }

        if (self::$errorView !== null) {
            return Response::html((self::$errorView)($e->status, $payload), $e->status);
        }

        $html = '<h1>' . $e->status . ' : ' . e($payload['code']) . '</h1><p>' . e($payload['message']) . '</p>';

        if (isset($payload['fix'])) {
            $html .= '<pre>' . e($payload['fix']) . '</pre>';
        }

        return Response::html($html, $e->status);
    }
}
