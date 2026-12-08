<?php

declare(strict_types=1);

namespace Wispr;

/**
 * The whole surface of an application, in one array.
 *
 * `wispr describe --json` prints it, and the MCP server serves it. One shape, two
 * consumers: a tool that answered something the map does not contain would be a
 * second source of truth, which is the thing this framework exists to avoid.
 */
final class Surface
{
    /**
     * @param array{routes: list<array<string, mixed>>, commands: list<array<string, mixed>>} $map
     * @return array{php: string, routes: list<array<string, mixed>>, commands: list<array<string, mixed>>, errorCodes: list<string>}
     */
    public static function of(array $map): array
    {
        $routes = [];

        foreach ($map['routes'] as $route) {
            /** @var list<array<string, mixed>> $args */
            $args = is_array($route['args'] ?? null) ? $route['args'] : [];

            $routes[] = [
                'verb' => $route['verb'],
                'path' => $route['path'],
                'params' => $route['params'],
                'handler' => $route['handler'][0] . '::' . $route['handler'][1],
                'injects' => array_map(
                    static function (array $argument): string {
                        $kind = (string) ($argument['kind'] ?? '');
                        $name = $argument['class'] ?? $argument['name'] ?? '';

                        return $kind === 'service' ? (string) $name : $kind . $name;
                    },
                    $args,
                ),
            ];
        }

        return [
            'php' => PHP_VERSION,
            'routes' => $routes,
            'commands' => $map['commands'],
            'errorCodes' => array_keys(ErrorCatalogue::CODES),
        ];
    }
}
