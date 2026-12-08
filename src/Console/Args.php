<?php

declare(strict_types=1);

namespace Wispr\Console;

/**
 * The arguments of one command line, parsed once.
 *
 * `--name=value`, `--name value`, `--flag`, and bare tokens. A single `--`
 * stops option parsing, so a value that starts with a dash still reaches the
 * command.
 */
final class Args
{
    /**
     * @param list<string>            $positional
     * @param array<string, string|bool> $options
     */
    private function __construct(
        public readonly array $positional,
        public readonly array $options,
    ) {
    }

    /** @param list<string> $argv Tokens after the command name */
    public static function parse(array $argv): self
    {
        $positional = [];
        $options = [];
        $count = count($argv);

        for ($index = 0; $index < $count; $index++) {
            $token = $argv[$index];

            if ($token === '--') {
                foreach (array_slice($argv, $index + 1) as $rest) {
                    $positional[] = $rest;
                }

                break;
            }

            if (!str_starts_with($token, '--')) {
                $positional[] = $token;

                continue;
            }

            $name = substr($token, 2);

            if (str_contains($name, '=')) {
                [$name, $value] = explode('=', $name, 2);
                $options[$name] = $value;

                continue;
            }

            $next = $argv[$index + 1] ?? null;

            if ($next !== null && !str_starts_with($next, '-')) {
                $options[$name] = $next;
                $index++;

                continue;
            }

            $options[$name] = true;
        }

        return new self($positional, $options);
    }

    public function argument(int $index, ?string $default = null): ?string
    {
        return $this->positional[$index] ?? $default;
    }

    /** A present option is a string; an absent one falls back to the default. */
    public function option(string $name, ?string $default = null): ?string
    {
        $value = $this->options[$name] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->options);
    }

    /** True for `--flag`, and for `--flag=1`. */
    public function flag(string $name): bool
    {
        $value = $this->options[$name] ?? null;

        return $value === true || $value === '1' || $value === 'true';
    }
}
