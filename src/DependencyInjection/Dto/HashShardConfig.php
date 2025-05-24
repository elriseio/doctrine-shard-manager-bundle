<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto;

use InvalidArgumentException;

final readonly class HashShardConfig
{
    public function __construct(
        public int $totalShards,
        public string $shardPrefix = 'shard_',
        public int $shardIndexOffset = 0,
        public int $cacheTtl = 86400,
    ) {
        if ($this->totalShards < 1) {
            throw new InvalidArgumentException('Total shards must be greater than 0');
        }
    }
}
