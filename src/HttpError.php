<?php

declare(strict_types=1);

namespace Wispr;

final class HttpError extends \RuntimeException
{
    /** @param array<string, mixed> $extra payload added to the JSON error body */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly string $fix,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }
}
