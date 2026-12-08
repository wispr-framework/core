<?php

declare(strict_types=1);

namespace Wispr\Map;

#[\Attribute(\Attribute::TARGET_METHOD)]
final class Get
{
    public function __construct(public readonly string $uri)
    {
    }
}
