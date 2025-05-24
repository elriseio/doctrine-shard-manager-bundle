<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto\HashShardConfig;
use Exception;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

final class HashShardStrategy extends AbstractShardStrategy
{
    public function __construct(
        private HashShardConfig $config,
        private ?CacheItemPoolInterface $cache = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function resolveShardId(mixed $key, array $options = []): ?string
    {
        if (null === $key || (is_string($key) && '' === trim($key))) {
            throw new InvalidArgumentException('Sharding key cannot be null or empty');
        }

        $totalShards = $options['shardCount'] ?? $this->config->totalShards;
        $shardPrefix = $options['shardPrefix'] ?? $this->config->shardPrefix;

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

        $shardId = $this->generateShardId($key);

        if ($this->cache && isset($cacheItem)) {
            $cacheItem->set($shardId)->expiresAfter($this->config->cacheTtl);
            $this->cache->save($cacheItem);
        }

        $this->logger?->debug('Resolved shard for key {key}: {shard}', ['key' => $key, 'shard' => $shardId]);

        return $shardId;
    }

    public function getCacheKey(mixed $key): string
    {
        return $this->defaultCacheKey($key, 'shard_mapping_');
    }

    /**
     * Get the numeric shard index (e.g., for internal purposes).
     */
    public function resolveShardIndex(mixed $key): int
    {
        $shardId = $this->generateShardId($key);

        // Если нет префикса — просто учитываем offset
        if ('' === $this->config->shardPrefix) {
            return -1;
        }

        return $this->resolveShardIndexFromId(
            shardId: $shardId,
            shardPrefix: $this->config->shardPrefix,
            shardIndexOffset: $this->config->shardIndexOffset,
        );
    }

    /**
     * Get the total number of shards.
     */
    public function getTotalShards(): int
    {
        return $this->config->totalShards;
    }

    /**
     * Calculates a numeric hash.
     */
    private function calculateHash(string $key): int
    {
        // Используем только SHA256
        $hash = substr(hash('sha256', $key, true), 0, 8);
        $unpacked = unpack('P', $hash);

        return abs((int) ($unpacked[1] ?? 0));
    }

    private function generateShardId(mixed $key): string
    {
        $stringKey = $this->normalizeKey($key);
        $hash = $this->calculateHash($stringKey);
        $shardIndex = ($hash % $this->config->totalShards) + $this->config->shardIndexOffset;

        return $this->config->shardPrefix . $shardIndex;
    }
}
