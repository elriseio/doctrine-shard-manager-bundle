<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardStrategyInterface
{
    /**
     * Resolve the shard ID for the given key and options.
     *
     * @param mixed $key     The sharding key (e.g., user ID, partition key)
     * @param array $options Additional options for resolving the shard (optional)
     *
     * @return string|null The resolved shard ID, or null if not found
     */
    public function resolveShardId(mixed $key, array $options = []): ?string;

    /**
     * Get the total number of shards.
     *
     * @return int The total number of shards
     */
    public function getTotalShards(): int;

    /**
     * Resolve the shard index for the given key.
     *
     * @param mixed $key The sharding key
     *
     * @return int The resolved shard index
     */
    public function resolveShardIndex(mixed $key): int;

    /**
     * Generate a cache key for the given sharding key.
     *
     * @param mixed $key The sharding key
     *
     * @return string The generated cache key
     */
    public function getCacheKey(mixed $key): string;
}
