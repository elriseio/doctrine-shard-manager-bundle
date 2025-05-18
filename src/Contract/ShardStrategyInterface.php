<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardStrategyInterface
{
    public function resolveShardId(mixed $key, array $options = []): ?string;

    public function getTotalShards(): int;

    public function resolveShardIndex(mixed $key): int;

    public function getCacheKey(mixed $key): string;
}
