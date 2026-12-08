<?php

declare(strict_types=1);

namespace Wispr\Map;

#[\Attribute(\Attribute::TARGET_METHOD)]
final class Post
{
    public function __construct(public readonly string $uri)
    {
    }
}
