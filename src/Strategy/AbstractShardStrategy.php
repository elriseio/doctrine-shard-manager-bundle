<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use InvalidArgumentException;
use RuntimeException;

abstract class AbstractShardStrategy implements ShardStrategyInterface
{
    protected function resolveShardIndexFromId(
        string $shardId,
        string $shardPrefix,
        int $shardIndexOffset,
    ): int {
        if ('' === $shardPrefix) {
            return -1; // Нет числового индекса
        }

        if (!str_starts_with($shardId, $shardPrefix)) {
            throw new RuntimeException("Shard ID '$shardId' does not start with prefix '$shardPrefix'");
        }

        $rawIndex = substr($shardId, strlen($shardPrefix));

        if (!ctype_digit($rawIndex)) {
            throw new RuntimeException("Shard ID '$shardId' does not end with numeric index");
        }

        $index = (int) $rawIndex - $shardIndexOffset;

        if ($index < 0) {
            throw new RuntimeException("Shard index '$rawIndex' is below offset $shardIndexOffset");
        }

        return $index;
    }

    protected function defaultCacheKey(mixed $key, string $prefix): string
    {
        return $prefix . md5($this->normalizeKey($key));
    }

    /**
     * Normalizes the key for sharding.
     */
    protected function normalizeKey(mixed $key): string
    {
        if (is_object($key) && method_exists($key, '__toString')) {
            return (string) $key;
        }

        if (is_scalar($key)) {
            return (string) $key;
        }

        if (is_array($key)) {
            return json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        throw new InvalidArgumentException('Unsupported sharding key type: ' . gettype($key));
    }
}
