<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Tests\Db\RequiresDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

final class HashShardStrategyIntegrationTest extends TestCase
{
    use RequiresDatabase;

    public function testResolveShardIdReturnsConsistentShardForSameKey(): void
    {
        $strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16));

        $this->assertSame(
            $strategy->resolveShardId('integration-user-42'),
            $strategy->resolveShardId('integration-user-42'),
        );
    }

    public function testResolveShardIdDistributesKeysAcrossShards(): void
    {
        $strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16));
        $counts = array_fill(0, 16, 0);

        for ($index = 0; $index < 16000; ++$index) {
            $shardId = $strategy->resolveShardId('integration-key-' . $index);
            ++$counts[(int) substr((string) $shardId, 6)];
        }

        foreach ($counts as $count) {
            $this->assertGreaterThanOrEqual(800, $count);
            $this->assertLessThanOrEqual(1200, $count);
        }
    }

    public function testResolveShardIdReturnsCachedShardWithoutRecomputing(): void
    {
        $key = 'cached-integration-key';
        $expectedShard = 'shard_11';
        $cacheItem = $this->createMock(CacheItemInterface::class);
        $cacheItem->method('isHit')->willReturn(true);
        $cacheItem->method('get')->willReturn($expectedShard);

        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cache->expects($this->once())
            ->method('getItem')
            ->with((new HashShardStrategy(new HashShardConfig(totalShards: 16)))->getCacheKey($key))
            ->willReturn($cacheItem);

        $strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16), $cache);

        $this->assertSame($expectedShard, $strategy->resolveShardId($key));
    }

    protected function platformKey(): string
    {
        $platform = $_SERVER['SHARD_TEST_PLATFORM'] ?? $_ENV['SHARD_TEST_PLATFORM'] ?? getenv('SHARD_TEST_PLATFORM');

        if (is_string($platform) && '' !== trim($platform)) {
            return trim($platform);
        }

        $dsn = $_SERVER['SHARD_TEST_DSN'] ?? $_ENV['SHARD_TEST_DSN'] ?? getenv('SHARD_TEST_DSN');
        $normalizedDsn = is_string($dsn) ? strtolower($dsn) : '';

        return str_contains($normalizedDsn, 'postgres') || str_contains($normalizedDsn, 'pgsql')
            ? 'postgres16'
            : 'mysql84';
    }
}
