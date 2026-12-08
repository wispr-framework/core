<?php

declare(strict_types=1);

namespace Wispr\Validation;

/**
 * The result of a validation pass: field => list of messages. Empty means valid.
 */
final class Errors
{
    /** @param array<string, list<string>> $messages */
    private function __construct(private readonly array $messages)
    {
    }

    /** @param array<string, list<string>> $messages */
    public static function of(array $messages): self
    {
        return new self($messages);
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function isEmpty(): bool
    {
        return $this->messages === [];
    }

    /** @return array<string, list<string>> */
    public function all(): array
    {
        return $this->messages;
    }

    public function first(string $field): ?string
    {
        return $this->messages[$field][0] ?? null;
    }
}
