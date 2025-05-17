<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class Sharding
{
    public function __construct(
        public string $strategy,
        public string|array $key,
        public int $shardCount = 1,
        public array $ranges = [],
    ) {
    }
}
