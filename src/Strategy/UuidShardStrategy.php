<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Strategy;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\UuidShardConfig;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

final class UuidShardStrategy extends AbstractShardStrategy
{
    private int $shardMask;

    public function __construct(
        private readonly UuidShardConfig $config,
        private readonly ?CacheItemPoolInterface $cache = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $bits = $this->config->shardBits;

        if ($bits < 1 || $bits > 8) {
            throw new \InvalidArgumentException('Shard bits must be between 1 and 8');
        }

        if ($this->config->totalShards > (1 << $bits)) {
            throw new \InvalidArgumentException("Shard count ({$this->config->totalShards}) exceeds max for $bits bits");
        }

        $this->shardMask = (1 << $bits) - 1; // Mask for extracting bits (e.g., 0b1111 for 4 bits)
    }

    #[\Override]
    public function resolveShardId(mixed $key, array $options = []): string
    {
        $cacheKey = $this->getCacheKey($key);

        try {
            if ($this->cache) {
                $item = $this->cache->getItem($cacheKey);

                if ($item->isHit()) {
                    $this->logger?->debug('Shard resolved from cache', ['key' => $key, 'shard' => $item->get()]);

                    return $item->get();
                }
            }
        } catch (\Exception $e) {
            $this->logger?->warning('Cache error: '.$e->getMessage(), ['key' => $key]);
        }

        // UUIDv7 validation
        if (!is_string($key) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $key)) {
            throw new \InvalidArgumentException('Expected valid UUIDv7 string as key');
        }

        $hex = str_replace('-', '', $key);

        // Assume shard is encoded in the 7th byte (positions 12–13 in hex)
        $byte9 = hexdec(substr($hex, 18, 2)); // 9th byte of UUID — clock_seq_low
        $shardIndex = $byte9 & $this->shardMask;

        if ($shardIndex >= $this->config->totalShards) {
            throw new \RuntimeException("Shard index $shardIndex exceeds configured shard count $this->config->totalShards");
        }

        $shardId = $this->config->shardPrefix.$shardIndex;

        if ($this->cache && isset($item)) {
            $item->set($shardId)->expiresAfter($this->config->cacheTtl);
            $this->cache->save($item);
        }

        $this->logger?->debug("UUIDv7 strategy resolved shard $shardId for UUID $key");

        return $shardId;
    }

    #[\Override]
    public function resolveShardIndex(mixed $key, array $options = []): int
    {
        $shardId = $this->resolveShardId($key, $options);

        return $this->resolveShardIndexFromId(
            $shardId,
            $this->config->shardPrefix,
            $this->config->shardIndexOffset,
        );
    }

    #[\Override]
    public function getTotalShards(): int
    {
        return $this->config->totalShards;
    }

    #[\Override]
    public function getCacheKey(mixed $key): string
    {
        return $this->defaultCacheKey($key, 'uuid_shard_');
    }

    /**
     * Generates a UUIDv7 with an embedded shard number.
     *
     * @param int $shardIndex The shard index (0 <= $shardIndex < $shardCount)
     *
     * @return string UUIDv7 with encoded shard
     */
    public function generateUuidWithShard(int $shardIndex): string
    {
        if ($shardIndex < 0 || $shardIndex >= $this->config->totalShards) {
            throw new \InvalidArgumentException("Invalid shard index: $shardIndex");
        }

        // 1. timestamp (in milliseconds), 48 bits = 12 hex
        $timestamp = (int) (microtime(true) * 1000);
        $timeHex = str_pad(dechex($timestamp), 12, '0', STR_PAD_LEFT);

        // 2. random 64 bits (16 hex)
        $randHex = bin2hex(random_bytes(10));

        // 3. time_hi_and_version: 16 bits, first 4 — '0111' (version 7)
        $timeHigh = hexdec(substr($randHex, 0, 4));
        $timeHigh = ($timeHigh & 0x0FFF) | 0x7000; // mask 0111 xxxx xxxx xxxx
        $timeHighHex = str_pad(dechex($timeHigh), 4, '0', STR_PAD_LEFT);

        // 4. clock_seq_hi_and_reserved: top 2 bits = '10'
        $clockSeqHi = hexdec(substr($randHex, 4, 2));
        $clockSeqHi = ($clockSeqHi & 0x3F) | 0x80; // mask 10xx xxxx
        $clockSeqHiHex = str_pad(dechex($clockSeqHi), 2, '0', STR_PAD_LEFT);

        // 5. Insert shard into the next byte
        $clockSeqLow = hexdec(substr($randHex, 6, 2));
        $clockSeqLow = ($clockSeqLow & 0xF0) | ($shardIndex & $this->shardMask);
        $clockSeqLowHex = str_pad(dechex($clockSeqLow), 2, '0', STR_PAD_LEFT);

        // 6. Remaining node (48 bits = 12 hex)
        $node = substr($randHex, 8, 12);

        // Assemble UUIDv7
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
