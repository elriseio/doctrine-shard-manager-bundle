<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto;

use InvalidArgumentException;

final readonly class UuidShardConfig
{
    public function __construct(
        public int $totalShards,
        public int $cacheTtl = 86400,
        public int $shardIndexOffset = 0,
        public int $shardBits = 4,
        public string $shardPrefix = 'shard_',
    ) {
        if ($this->totalShards < 1) {
            throw new InvalidArgumentException('Total shards must be greater than 0');
        }
    }
}
