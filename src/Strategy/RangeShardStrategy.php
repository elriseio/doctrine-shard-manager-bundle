<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use DateTimeImmutable;
use DateTimeInterface;
use Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto\RangeShardConfig;
use Exception;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class RangeShardStrategy extends AbstractShardStrategy
{
    private array $ranges = [];
    private array $uniqueShards = [];

    public function __construct(
        private readonly RangeShardConfig $config,
        private readonly ?CacheItemPoolInterface $cache = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->initializeRanges($this->config->rangeTable);
    }

    public function resolveShardId(mixed $key, array $options = []): ?string
    {
        if (empty($this->ranges) && isset($options['ranges'])) {
            $this->initializeRanges($options['ranges']);
        }

        $key = $this->validateKey($key);

        // Проверяем кэш
        $cacheKey = $this->getCacheKey((string) $key);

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

        // Поиск диапазона
        $shard = $this->findShard($key);

        // Сохраняем в кэш
        if ($this->cache && isset($cacheItem)) {
            $cacheItem->set($shard)->expiresAfter($this->config->cacheTtl);
            $this->cache->save($cacheItem);
        }

        $this->logger?->debug('Resolved shard for key {key}: {shard}', ['key' => (string) $key, 'shard' => $shard]);

        return $shard;
    }

    public function resolveShardIndex(mixed $key): int
    {
        $key = $this->validateKey($key);
        $shardId = $this->findShard($key);

        return $this->resolveShardIndexFromId(
            shardId: $shardId,
            shardPrefix: $this->config->shardPrefix,
            shardIndexOffset: $this->config->shardIndexOffset,
        );
    }

    public function getTotalShards(): int
    {
        return count($this->uniqueShards);
    }

    public function getCacheKey(mixed $key): string
    {
        return $this->defaultCacheKey($key, 'range_shard_');
    }

    private function initializeRanges(array $rangeTable): void
    {
        $this->uniqueShards = [];
        $ranges = [];

        foreach ($rangeTable as $rangeConfig) {
            if (!is_array($rangeConfig) || !isset($rangeConfig['shard'])) {
                throw new InvalidArgumentException('Invalid range format');
            }

            $min = $this->normalizeBoundary($rangeConfig['min'] ?? null, -INF);
            $max = $this->normalizeBoundary($rangeConfig['max'] ?? null, INF);
            $shard = $rangeConfig['shard'];

            if ($min > $max) {
                throw new InvalidArgumentException("Range min ($min) > max ($max)");
            }

            if (!is_string($shard) || '' === trim($shard)) {
                throw new InvalidArgumentException('Shard must be a non-empty string');
            }

            $ranges[] = [$min, $max, $shard];
            $this->uniqueShards[$shard] = true;
        }

        $this->checkRangeOverlaps($ranges);

        usort($ranges, static fn ($a, $b) => $a[0] <=> $b[0]);
        $this->ranges = $ranges;
        $this->uniqueShards = array_keys($this->uniqueShards);
    }

    private function checkRangeOverlaps(array $ranges): void
    {
        for ($i = 0; $i < count($ranges) - 1; ++$i) {
            $current = $ranges[$i];
            $next = $ranges[$i + 1];

            if ($current[1] > $next[0]) {
                throw new InvalidArgumentException("Overlapping ranges: [{$current[0]},{$current[1]}] and [{$next[0]},{$next[1]}]");
            }
        }
    }

    private function validateKey(mixed $key): int
    {
        if ($key instanceof DateTimeInterface) {
            return (int) $key->format('U');
        }

        if (is_string($key) && false !== strtotime($key)) {
            return (int) strtotime($key);
        }

        if (is_numeric($key)) {
            return (int) $key;
        }

        throw new InvalidArgumentException('Key must be numeric, datetime, or parsable date string');
    }

    private function findShard(float $key): string
    {
        $left = 0;
        $right = count($this->ranges) - 1;

        while ($left <= $right) {
            $mid = (int) (($left + $right) / 2);
            [$min, $max, $shard] = $this->ranges[$mid];

            if ($key >= $min && $key <= $max) {
                return $shard;
            }

            if ($key < $min) {
                $right = $mid - 1;
            } else {
                $left = $mid + 1;
            }
        }

        throw new RuntimeException("No shard for key $key");
    }

    private function normalizeBoundary(mixed $value, float $default): float
    {
        if (null === $value) {
            return $default;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            return (float) (new DateTimeImmutable($value))->format('U');
        }

        if ($value instanceof DateTimeInterface) {
            return (float) $value->format('U');
        }

        throw new InvalidArgumentException('Invalid boundary value: ' . var_export($value, true));
    }
}
