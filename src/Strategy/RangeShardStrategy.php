<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Exception;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class RangeShardStrategy implements ShardStrategyInterface
{
    private array $ranges = []; // [[min, max, shard], ...]
    private array $uniqueShards = [];

    public function __construct(
        array $rangeTable,
        private int $cacheTtl = 86400,
        private ?CacheItemPoolInterface $cache = null,
        private ?LoggerInterface $logger = null,
    ) {
        $this->initializeRanges($rangeTable);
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
            $cacheItem->set($shard)->expiresAfter($this->cacheTtl);
            $this->cache->save($cacheItem);
        }

        $this->logger?->debug('Resolved shard for key {key}: {shard}', ['key' => $key, 'shard' => $shard]);

        return $shard;
    }

    public function resolveShardIndex(mixed $key): int
    {
        $key = $this->validateKey($key);
        $shard = $this->findShard($key);

        return array_search($shard, $this->uniqueShards, true);
    }

    public function getTotalShards(): int
    {
        return count($this->uniqueShards);
    }

    public function getCacheKey(mixed $key): string
    {
        return 'range_shard_' . md5($key);
    }

    private function initializeRanges(array $rangeTable): void
    {
        $ranges = [];

        foreach ($rangeTable as $rangeConfig) {

            // Поддержка двух форматов: строка "min-max" или массив ['min' => ..., 'max' => ..., 'shard' => ...]
            if (is_string($rangeConfig) && str_contains($rangeConfig, '-')) {
                [$min, $max] = explode('-', $rangeConfig, 2);
                $shard = $rangeConfig['shard'] ?? (string) array_key_last($rangeTable);
            } elseif (is_array($rangeConfig) && isset($rangeConfig['min'], $rangeConfig['max'], $rangeConfig['shard'])) {
                $min = $rangeConfig['min'];
                $max = $rangeConfig['max'];
                $shard = $rangeConfig['shard'];
            } else {
                throw new InvalidArgumentException('Invalid range format');
            }

            if (!is_numeric($min)) {
                $min = strtotime((string) $min);
            }
            if (!is_numeric($max)) {
                $max = strtotime((string) $max);
            }

            if (!is_numeric($min) || !is_numeric($max)) {
                throw new InvalidArgumentException("Invalid range values: min=$min, max=$max");
            }

            $min = (float) $min;
            $max = (float) $max;


            if ($min > $max) {
                throw new InvalidArgumentException("Range min ($min) > max ($max)");
            }

            if (!is_string($shard) || empty($shard)) {
                throw new InvalidArgumentException('Shard must be a non-empty string');
            }

            $ranges[] = [$min, $max, $shard];
            $this->uniqueShards[$shard] = true;
        }

        // Проверка пересечений
        $this->checkRangeOverlaps($ranges);

        // Сортировка для бинарного поиска
        usort($ranges, static fn ($a, $b) => $a[0] <=> $b[0]);
        $this->ranges = $ranges;
        $this->uniqueShards = array_keys($this->uniqueShards);
    }

    private function checkRangeOverlaps(array $ranges): void
    {
        for ($i = 0; $i < count($ranges) - 1; ++$i) {
            $current = $ranges[$i];
            $next = $ranges[$i + 1];

            if ($current[1] >= $next[0]) {
                throw new InvalidArgumentException("Overlapping ranges: [{$current[0]},{$current[1]}] and [{$next[0]},{$next[1]}]");
            }
        }
    }

    private function validateKey(mixed $key): float
    {
        if ($key instanceof \DateTimeInterface) {
            return (float) $key->format('U.u');
        }

        if (is_string($key) && strtotime($key) !== false) {
            return (float) strtotime($key);
        }

        if (is_numeric($key)) {
            return (float) $key;
        }

        throw new InvalidArgumentException('Key must be numeric, datetime, or parsable date string');
    }

    private function findShard(float $key): string
    {
        // Бинарный поиск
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
}
