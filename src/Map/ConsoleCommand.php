<?php

declare(strict_types=1);

namespace Wispr\Map;

#[\Attribute(\Attribute::TARGET_METHOD)]
final class ConsoleCommand
{
    public function __construct(
        public readonly string $name,
        public readonly string $description = '',
    ) {
    }
}
