<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

#[AllowMockObjectsWithoutExpectations]
class HashShardStrategyTest extends TestCase
{
    public function testResolveShardIdReturnsConsistentShard(): void
    {
        $strategy = $this->createStrategy(8);

        $key1 = 'user_123';
        $key2 = 456789;
        $key3 = ['complex', 'key', 2024];

        $shard1 = $strategy->resolveShardId($key1);
        $shard2 = $strategy->resolveShardId($key2);
        $shard3 = $strategy->resolveShardId($key3);

        $this->assertMatchesRegularExpression('/^shard_\d+$/', $shard1);
        $this->assertMatchesRegularExpression('/^shard_\d+$/', $shard2);
        $this->assertMatchesRegularExpression('/^shard_\d+$/', $shard3);

        $this->assertEquals($shard1, $strategy->resolveShardId($key1));
        $this->assertEquals($shard2, $strategy->resolveShardId($key2));
        $this->assertEquals($shard3, $strategy->resolveShardId($key3));
    }

    public function testResolveShardIdWithCacheUsesCacheValue(): void
    {
        $key = 'cache_test';
        $expectedShard = 'shard_5';

        $cacheItem = $this->createMock(CacheItemInterface::class);
        $cacheItem->method('isHit')->willReturn(true);
        $cacheItem->method('get')->willReturn($expectedShard);

        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cache->method('getItem')->willReturn($cacheItem);

        $strategy = new HashShardStrategy(
            new HashShardConfig(10, 'shard_', 60),
            $cache,
        );

        $shard = $strategy->resolveShardId($key);

        $this->assertEquals($expectedShard, $shard);
    }

    public function testResolveShardIdWithCacheSavesValueIfNotCached(): void
    {
        $key = 'uncached_key';

        $cacheItem = $this->createMock(CacheItemInterface::class);
        $cacheItem->method('isHit')->willReturn(false);
        $cacheItem->expects($this->once())->method('set')->willReturn($cacheItem);
        $cacheItem->expects($this->once())->method('expiresAfter');

        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cache->method('getItem')->willReturn($cacheItem);
        $cache->expects($this->once())->method('save')->with($cacheItem);

        $strategy = new HashShardStrategy(
            new HashShardConfig(4, 'shard_', 60),
            $cache,
        );

        $strategy->resolveShardId($key);
    }

    public function testResolveShardIdThrowsOnInvalidTotalShards(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new HashShardConfig(0);
    }

    public function testResolveShardIdThrowsOnNullKey(): void
    {
        $strategy = $this->createStrategy(2);
        $this->expectException(\InvalidArgumentException::class);
        $strategy->resolveShardId(null);
    }

    public function testResolveShardIdThrowsOnEmptyStringKey(): void
    {
        $strategy = $this->createStrategy(2);
        $this->expectException(\InvalidArgumentException::class);
        $strategy->resolveShardId('');
    }

    public function testResolveShardIdThrowsOnUnsupportedKeyType(): void
    {
        $strategy = $this->createStrategy(2);
        $resource = fopen('php://memory', 'r');
        $this->expectException(\InvalidArgumentException::class);
        $strategy->resolveShardId($resource);
        fclose($resource);
    }

    public function testResolveShardIdObjectWithToString(): void
    {
        $obj = new class {
            public function __toString(): string
            {
                return 'my-object';
            }
        };
        $strategy = $this->createStrategy(3);
        $shard = $strategy->resolveShardId($obj);
        $this->assertMatchesRegularExpression('/^shard_\d+$/', $shard);
    }

    public function testResolveShardIndexReturnsInteger(): void
    {
        $strategy = $this->createStrategy(5);
        $index = $strategy->resolveShardIndex('foo');
        $this->assertIsInt($index);
        $this->assertGreaterThanOrEqual(0, $index);
        $this->assertLessThan(5, $index);
    }

    public function testResolveShardIdWithCustomShardPrefix(): void
    {
        $strategy = $this->createStrategy(4, 'custom_');
        $shardId = $strategy->resolveShardId('test_key');
        $this->assertMatchesRegularExpression('/^custom_[0-3]$/', $shardId);
    }

    public function testGetCacheKeyIsDeterministic(): void
    {
        $strategy = $this->createStrategy(4);
        $this->assertEquals(
            $strategy->getCacheKey('abc'),
            $strategy->getCacheKey('abc'),
        );
    }

    private function createStrategy(
        int $totalShards,
        string $prefix = 'shard_',
        ?CacheItemPoolInterface $cache = null,
    ): HashShardStrategy {
        return new HashShardStrategy(
            new HashShardConfig(
                totalShards: $totalShards,
                shardPrefix: $prefix,
            ),
            $cache,
        );
    }
}
