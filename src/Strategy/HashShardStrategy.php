<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Exception;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

class HashShardStrategy implements ShardStrategyInterface
{
    public function __construct(
        private int $totalShards,
        private string $shardPrefix = 'shard_',
        private int $cacheTtl = 86400,
        private ?CacheItemPoolInterface $cache = null,
        private ?LoggerInterface $logger = null,
    ) {
        if ($totalShards < 1) {
            throw new InvalidArgumentException('Total shards must be greater than 0');
        }
    }

    public function resolveShardId(mixed $key, array $options = []): ?string
    {
        if ($key === null || (is_string($key) && trim($key) === '')) {
            throw new InvalidArgumentException('Sharding key cannot be null or empty');
        }

        $totalShards = $options['shardCount'] ?? $this->totalShards;
        $shardPrefix = $options['shardPrefix'] ?? $this->shardPrefix;

        $cacheKey = $this->getCacheKey($key);

        try {
            if ($this->cache) {
                $cacheItem = $this->cache->getItem($cacheKey);

                if ($cacheItem->isHit()) {
                    return $cacheItem->get();
                }
            }
        } catch (Exception $e) {
            $this->logger?->warning("Cache error: {$e->getMessage()}");
            return null;
        }

        $stringKey = $this->normalizeKey($key);

        $hash = $this->calculateHash($stringKey);
        $shardIndex = $hash % $totalShards;
        $shardId = $shardPrefix . $shardIndex;

        if ($this->cache && isset($cacheItem)) {
            $cacheItem->set($shardId)->expiresAfter($this->cacheTtl);
            $this->cache->save($cacheItem);
        }

        $this->logger?->debug('Resolved shard for key {key}: {shard}', ['key' => $key, 'shard' => $shardId]);

        return $shardId;
    }

    /**
     * Cache key (md5 of the normalized key).
     */
    public function getCacheKey(mixed $key): string
    {
        return 'shard_mapping_' . md5($this->normalizeKey($key));
    }

    /**
     * Get the numeric shard index (e.g., for internal purposes).
     */
    public function resolveShardIndex(mixed $key): int
    {
        $stringKey = $this->normalizeKey($key);
        $hash = $this->calculateHash($stringKey);

        return $hash % $this->totalShards;
    }

    /**
     * Get the total number of shards.
     */
    public function getTotalShards(): int
    {
        return $this->totalShards;
    }

    /**
     * Normalizes the key for sharding.
     */
    private function normalizeKey(mixed $key): string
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

    /**
     * Calculates a numeric hash.
     * Uses murmur3f if available, otherwise sha256 (first 8 bytes).
     */
    private function calculateHash(string $key): int
    {
        if (in_array('murmur3f', hash_algos())) {
            $hash = hash('murmur3f', $key, true);
        } else {
            // SHA256, первые 8 байт
            $hash = substr(hash('sha256', $key, true), 0, 8);
        }

        // Always 8 bytes, little-endian unsigned int
        $unpacked = unpack('P', $hash);
        $hashInt = $unpacked ? $unpacked[1] : 0;

        return abs((int) $hashInt);
    }
}
