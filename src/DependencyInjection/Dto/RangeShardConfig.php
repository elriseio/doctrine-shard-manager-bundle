<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto;

use DateTimeInterface;
use InvalidArgumentException;

final readonly class RangeShardConfig
{
    /**
     * @param array<int, array{min: int|float|string|DateTimeInterface|null, max: int|float|string|DateTimeInterface|null, shard: string}> $rangeTable
     */
    public function __construct(
        public array $rangeTable,
        public int $shardIndexOffset = 0,
        public int $cacheTtl = 86400,
        public string $shardPrefix = 'shard_',
    ) {
        foreach ($rangeTable as $index => $range) {
            if (!isset($range['shard'])) {
                throw new InvalidArgumentException("Missing 'shard' key in range #$index");
            }

            if (!is_string($range['shard']) || trim($range['shard']) === '') {
                throw new InvalidArgumentException("Invalid 'shard' value in range #$index");
            }
        }
    }
}
