<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Exception;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class CompositeShardStrategy implements ShardStrategyInterface
{
    public function __construct(
        private iterable $strategies,
        private ?CacheItemPoolInterface $cache = null,
        private int $cacheTtl = 3600,
        private ?LoggerInterface $logger = null,
    ) {
        $strategies = iterator_to_array($strategies);

        if (empty($strategies)) {
            throw new InvalidArgumentException('At least one shard strategy must be provided');
        }

        if ($cacheTtl <= 0) {
            throw new InvalidArgumentException('Cache TTL must be positive');
        }

        $this->strategies = array_filter($strategies, static fn ($s) => $s instanceof ShardStrategyInterface);

        if (empty($this->strategies)) {
            throw new InvalidArgumentException('No valid shard strategies provided');
        }
    }

    public function resolveShardId(mixed $key, array $options = []): ?string
    {
        $cacheKey = $this->getCacheKey($key);

        try {
            $item = $this->cache->getItem($cacheKey);

            if ($item->isHit()) {
                $this->logger?->debug('Shard resolved from cache', ['key' => $cacheKey, 'shard' => $item->get()]);

                return $item->get();
            }
        } catch (Exception $e) {
            $this->logger?->warning('Cache error: ' . $e->getMessage(), ['key' => $cacheKey]);

            return null;
        }

        foreach ($this->strategies as $strategy) {
            try {
                $shard = $strategy->resolveShardId($key);

                if ($shard !== null) {
                    try {
                        if (isset($item)) {
                            $item->set($shard)->expiresAfter($this->cacheTtl);
                            $this->cache->save($item);
                        }
                    } catch (Exception $e) {
                        $this->logger?->warning('Failed to save shard to cache: ' . $e->getMessage(), ['key' => $cacheKey]);
                    }

                    $this->logger?->debug('Shard resolved', ['key' => $key, 'shard' => $shard, 'strategy' => get_class($strategy)]);

                    return $shard;
                }
            } catch (Exception $e) {
                $this->logger?->warning('Strategy failed: ' . $e->getMessage(), ['strategy' => get_class($strategy), 'key' => $key]);

                return null;
            }
        }

        throw new RuntimeException('Cannot resolve shard for key: ' . var_export($key, true));
    }

    public function getTotalShards(): int
    {
        foreach ($this->strategies as $strategy) {
            try {
                return $strategy->getTotalShards();
            } catch (Exception $e) {
                $this->logger?->warning('Failed to get total shards: ' . $e->getMessage(), ['strategy' => get_class($strategy)]);
            }
        }
        throw new RuntimeException('No shard strategies available');
    }

    public function resolveShardIndex(mixed $key): int
    {
        foreach ($this->strategies as $strategy) {
            try {
                return $strategy->resolveShardIndex($key);
            } catch (Exception $e) {
                $this->logger?->warning('Strategy failed: ' . $e->getMessage(), ['strategy' => get_class($strategy), 'key' => $key]);
            }
        }
        throw new RuntimeException('Cannot resolve shard index for key: ' . var_export($key, true));
    }

    public function getCacheKey(mixed $key): string
    {
        if (is_scalar($key) || is_null($key)) {
            return 'shard:' . md5((string) $key);
        }

        if (is_array($key)) {
            return 'shard:' . md5(json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        if (is_object($key) && method_exists($key, '__toString')) {
            return 'shard:' . md5((string) $key);
        }
        throw new InvalidArgumentException('Unsupported key type for cache: ' . gettype($key));
    }
}
