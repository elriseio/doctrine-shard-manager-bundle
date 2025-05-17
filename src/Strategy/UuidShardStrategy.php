<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Exception;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class UuidShardStrategy implements ShardStrategyInterface
{
    private int $shardMask;

    public function __construct(
        private int $totalShards,
        private string $shardPrefix = 'shard_',
        private ?CacheItemPoolInterface $cache = null,
        private int $cacheTtl = 3600,
        private ?LoggerInterface $logger = null,
        private int $shardBits = 4, // Количество бит для кодирования шарда
    ) {
        if ($totalShards < 1) {
            throw new InvalidArgumentException('Shard count must be greater than 0');
        }

        if ($shardBits < 1 || $shardBits > 8) {
            throw new InvalidArgumentException('Shard bits must be between 1 and 8');
        }

        if ($totalShards > (1 << $shardBits)) {
            throw new InvalidArgumentException("Shard count ($totalShards) exceeds maximum for $shardBits bits (" . (1 << $shardBits) . ')');
        }

        $this->shardMask = (1 << $shardBits) - 1; // Маска для извлечения бит (например, 0b1111 для 4 бит)
    }

    public function resolveShardId(mixed $key, array $options = []): string
    {
        // Проверка кэша
        $cacheKey = $this->getCacheKey($key);

        try {
            if ($this->cache) {
                $item = $this->cache->getItem($cacheKey);

                if ($item->isHit()) {
                    $this->logger?->debug('Shard resolved from cache', ['key' => $key, 'shard' => $item->get()]);

                    return $item->get();
                }
            }
        } catch (Exception $e) {
            $this->logger?->warning('Cache error: ' . $e->getMessage(), ['key' => $key]);
        }

        // Валидация UUIDv7
        if (!is_string($key) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $key)) {
            throw new InvalidArgumentException('Expected valid UUIDv7 string as key');
        }

        // Извлечение шарда из UUID
        $hex = str_replace('-', '', $key);
        // Предположим, шард закодирован в 7-м байте (позиции 12–13 в hex)
        $byte9 = hexdec(substr($hex, 18, 2)); // 9-й байт UUID — это clock_seq_low
        $shardIndex = $byte9 & $this->shardMask;

        if ($shardIndex >= $this->totalShards) {
            throw new RuntimeException("Shard index $shardIndex exceeds configured shard count $this->totalShards");
        }

        $shardId = $this->shardPrefix . $shardIndex;

        // Сохранение в кэш
        if ($this->cache && isset($item)) {
            $item->set($shardId)->expiresAfter($this->cacheTtl);
            $this->cache->save($item);
        }

        $this->logger?->debug("UUIDv7 strategy resolved shard $shardId for UUID $key");

        return $shardId;
    }

    public function resolveShardIndex(mixed $key, array $options = []): int
    {
        $shardId = $this->resolveShardId($key, $options);

        return (int) preg_replace('/^' . preg_quote($this->shardPrefix, '/') . '/', '', $shardId);
    }

    public function getTotalShards(): int
    {
        return $this->totalShards;
    }

    public function getCacheKey(mixed $key): string
    {
        return 'uuid_shard_' . md5((string) $key);
    }

    /**
     * Генерирует UUIDv7 с встроенным номером шарда.
     *
     * @param int $shardIndex Индекс шарда (0 <= $shardIndex < $shardCount)
     * @return string UUIDv7 с закодированным шардом
     */
    public function generateUuidWithShard(int $shardIndex): string
    {
        if ($shardIndex < 0 || $shardIndex >= $this->totalShards) {
            throw new InvalidArgumentException("Invalid shard index: $shardIndex");
        }

        // 1. timestamp (в миллисекундах), 48 бит = 12 hex
        $timestamp = (int) (microtime(true) * 1000);
        $timeHex = str_pad(dechex($timestamp), 12, '0', STR_PAD_LEFT);

        // 2. random 64 бит (16 hex)
        $randHex = bin2hex(random_bytes(10));

        // 3. time_hi_and_version: 16 бит, первые 4 — '0111' (версия 7)
        $timeHigh = hexdec(substr($randHex, 0, 4));
        $timeHigh = ($timeHigh & 0x0FFF) | 0x7000; // маска 0111 xxxx xxxx xxxx
        $timeHighHex = str_pad(dechex($timeHigh), 4, '0', STR_PAD_LEFT);

        // 4. clock_seq_hi_and_reserved: верхние 2 бита = '10'
        $clockSeqHi = hexdec(substr($randHex, 4, 2));
        $clockSeqHi = ($clockSeqHi & 0x3F) | 0x80; // маска 10xx xxxx
        $clockSeqHiHex = str_pad(dechex($clockSeqHi), 2, '0', STR_PAD_LEFT);

        // 5. Вставка шарда в следующий байт
        $clockSeqLow = hexdec(substr($randHex, 6, 2));
        $clockSeqLow = ($clockSeqLow & 0xF0) | ($shardIndex & $this->shardMask);
        $clockSeqLowHex = str_pad(dechex($clockSeqLow), 2, '0', STR_PAD_LEFT);

        // 6. Оставшийся node (48 бит = 12 hex)
        $node = substr($randHex, 8, 12);

        // Сборка UUIDv7
        $uuid = sprintf(
            '%s-%s-%s-%s%s-%s',
            substr($timeHex, 0, 8),
            substr($timeHex, 8, 4),
            $timeHighHex,
            $clockSeqHiHex,
            $clockSeqLowHex,
            $node,
        );

        return strtolower($uuid);
    }
}
