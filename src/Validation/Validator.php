<?php

declare(strict_types=1);

namespace Wispr\Validation;

/**
 * Validates data against explicit rules and returns every message per field.
 *
 * Two rules of the house:
 *
 * 1. **No fail-open.** An unknown rule name is a programming error and throws.
 *    A typo must never turn into "everything is valid".
 * 2. **`required` means present**, not "truthy": 0 and false are valid values,
 *    null, '' and [] are not. Anything else surprises somebody at 2am.
 *
 * Rules: required, string, int, float, bool, email, date, min:N, max:N, in:a,b,c,
 * confirmed. `min` and `max` count characters, so they apply to strings.
 */
final class Validator
{
    public const RULES = [
        'required', 'string', 'int', 'float', 'bool', 'email', 'date',
        'min', 'max', 'in', 'confirmed',
    ];

    private const NEEDS_ARGUMENT = ['min', 'max', 'in'];

    /**
     * @param array<string, mixed> $data  Values, typically from a form or a JSON body
     * @param array<string, string|list<string>> $rules Field => 'required|email' or a list
     */
    public function validate(array $data, array $rules): Errors
    {
        $messages = [];

        foreach ($rules as $field => $definition) {
            $list = is_string($definition) ? explode('|', $definition) : $definition;
            $value = $data[$field] ?? null;

            foreach ($list as $rule) {
                [$name, $argument] = $this->parse($rule, $field);

                if ($this->passes($name, $argument, $value, $data, $field)) {
                    continue;
                }

                $messages[$field][] = $this->message($field, $name, $argument);

                break;
            }
        }

        return Errors::of($messages);
    }

    /** @return array{0: string, 1: string|null} */
    private function parse(string $rule, string $field): array
    {
        $parts = explode(':', $rule, 2);
        $name = trim($parts[0]);
        $argument = $parts[1] ?? null;

        if (!in_array($name, self::RULES, true)) {
            throw UnknownRule::named($name, $field);
        }

        if (in_array($name, self::NEEDS_ARGUMENT, true) && ($argument === null || $argument === '')) {
            throw UnknownRule::missingArgument($name, $field);
        }

        return [$name, $argument];
    }

    /** @param array<string, mixed> $data */
    private function passes(string $name, ?string $argument, mixed $value, array $data, string $field): bool
    {
        return match ($name) {
            'required' => $this->present($value),
            'string' => is_string($value),
            'int' => is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1),
            'float' => is_float($value) || (is_string($value) && is_numeric($value)),
            'bool' => is_bool($value) || in_array($value, ['1', '0', 'true', 'false', 'on', 'off'], true),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'date' => is_string($value) && $this->isIsoDate($value),
            'min' => is_string($value) && mb_strlen($value) >= (int) $argument,
            'max' => is_string($value) && mb_strlen($value) <= (int) $argument,
            'in' => is_string($value) && in_array($value, explode(',', (string) $argument), true),
            'confirmed' => $value === ($data[$field . '_confirmation'] ?? null),
            default => throw new \LogicException('Unreachable: ' . $name . ' was not validated by parse().'),
        };
    }

    private function present(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return !is_array($value) || $value !== [];
    }

    private function isIsoDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value) !== 1) {
            return false;
        }

        try {
            new \DateTimeImmutable($value);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    private function message(string $field, string $name, ?string $argument): string
    {
        // starts_at and startsAt must both read "Starts at": an error message
        // that quotes the raw field name looks like a bug to the reader.
        $spaced = (string) preg_replace('/(?<!^)[A-Z]/', ' $0', str_replace('_', ' ', $field));
        $label = ucfirst(mb_strtolower(trim($spaced)));

        return match ($name) {
            'required' => $label . ' is required.',
            'string' => $label . ' must be a string.',
            'int' => $label . ' must be an integer.',
            'float' => $label . ' must be a number.',
            'bool' => $label . ' must be true or false.',
            'email' => $label . ' must be a valid email address.',
            'date' => $label . ' must be an ISO 8601 date and time.',
            'min' => sprintf('%s must be at least %d characters.', $label, (int) $argument),
            'max' => sprintf('%s must be at most %d characters.', $label, (int) $argument),
            'in' => sprintf('%s must be one of: %s.', $label, (string) $argument),
            'confirmed' => $label . ' confirmation does not match.',
            default => throw new \LogicException('Unreachable: ' . $name . ' was not validated by parse().'),
        };
    }
}
