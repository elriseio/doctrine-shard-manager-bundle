<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Elrise\Bundle\DoctrineShardManager\Strategy\CompositeShardStrategy;
use Exception;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class CompositeShardStrategyTest extends TestCase
{
    private $cache;
    private $logger;

    public function testResolvesFromFirstStrategy(): void
    {
        $strategy = $this->makeStrategy('shard_1', 0);
        $item = $this->createMock(CacheItemInterface::class);
        $item->method('isHit')->willReturn(false);

        $this->cache->method('getItem')->willReturn($item);

        $composite = new CompositeShardStrategy([$strategy], $this->cache, 100, $this->logger);
        $shard = $composite->resolveShardId('abc');
        $this->assertSame('shard_1', $shard);
    }

    public function testResolvesFromSecondStrategyIfFirstReturnsNull(): void
    {
        $strategy1 = $this->createMock(ShardStrategyInterface::class);
        $strategy1->method('resolveShardId')->willReturn(null);

        $strategy2 = $this->makeStrategy('shard_2', 1);

        $item = $this->createMock(CacheItemInterface::class);
        $item->method('isHit')->willReturn(false);

        $this->cache->method('getItem')->willReturn($item);

        $composite = new CompositeShardStrategy([$strategy1, $strategy2], $this->cache, 100, $this->logger);
        $shard = $composite->resolveShardId('abc');
        $this->assertSame('shard_2', $shard);
    }

    public function testThrowsIfNoStrategyResolves(): void
    {
        $strategy1 = $this->createMock(ShardStrategyInterface::class);
        $strategy1->method('resolveShardId')->willReturn(null);

        $strategy2 = $this->createMock(ShardStrategyInterface::class);
        $strategy2->method('resolveShardId')->willReturn(null);

        $item = $this->createMock(CacheItemInterface::class);
        $item->method('isHit')->willReturn(false);

        $this->cache->method('getItem')->willReturn($item);

        $composite = new CompositeShardStrategy([$strategy1, $strategy2], $this->cache, 100, $this->logger);

        $this->expectException(RuntimeException::class);
        $composite->resolveShardId('nope');
    }

    public function testCacheHitReturnsCachedShard(): void
    {
        $item = $this->createMock(CacheItemInterface::class);
        $item->method('isHit')->willReturn(true);
        $item->method('get')->willReturn('cached_shard');

        $this->cache->method('getItem')->willReturn($item);

        $strategy = $this->makeStrategy('will_not_be_used', 0);
        $composite = new CompositeShardStrategy([$strategy], $this->cache, 100, $this->logger);
        $shard = $composite->resolveShardId('test');
        $this->assertSame('cached_shard', $shard);
    }

    public function testCacheSetOnMiss(): void
    {
        $item = $this->createMock(CacheItemInterface::class);
        $item->method('isHit')->willReturn(false);
        $item->expects($this->once())->method('set')->with('shard_1')->willReturnSelf();
        $item->expects($this->once())->method('expiresAfter')->with(100)->willReturnSelf();

        $this->cache->expects($this->once())->method('save')->with($item);

        $this->cache->method('getItem')->willReturn($item);

        $strategy = $this->makeStrategy('shard_1', 0);
        $composite = new CompositeShardStrategy([$strategy], $this->cache, 100, $this->logger);
        $composite->resolveShardId('abc');
    }

    public function testGetTotalShardsUsesFirstWorkingStrategy(): void
    {
        $strategy1 = $this->makeStrategy('shard', 0, 10);
        $composite = new CompositeShardStrategy([$strategy1], $this->cache, 100, $this->logger);
        $this->assertSame(10, $composite->getTotalShards());
    }

    public function testGetTotalShardsSkipsFailingStrategies(): void
    {
        $strategyFail = $this->makeStrategy(null, null, null, true);
        $strategyOk = $this->makeStrategy('shard', 0, 42);
        $composite = new CompositeShardStrategy([$strategyFail, $strategyOk], $this->cache, 100, $this->logger);
        $this->assertSame(42, $composite->getTotalShards());
    }

    public function testResolveShardIndexUsesFirstWorkingStrategy(): void
    {
        $strategy = $this->makeStrategy('shard', 13);
        $composite = new CompositeShardStrategy([$strategy], $this->cache, 100, $this->logger);
        $this->assertSame(13, $composite->resolveShardIndex('foo'));
    }

    public function testResolveShardIndexSkipsFailingStrategies(): void
    {
        $strategyFail = $this->makeStrategy(null, null, null, true);
        $strategyOk = $this->makeStrategy('shard', 7);
        $composite = new CompositeShardStrategy([$strategyFail, $strategyOk], $this->cache, 100, $this->logger);
        $this->assertSame(7, $composite->resolveShardIndex('bar'));
    }

    public function testGetCacheKeyThrowsOnObjectWithoutToString(): void
    {
        $strategy = $this->makeStrategy('shard', 1);

        $composite = new class([$strategy], $this->cache, 100, $this->logger) extends CompositeShardStrategy {
            public function testGetCacheKeyProxy($key)
            {
                return $this->getCacheKey($key);
            }
        };

        $object = new class {};

        $this->expectException(InvalidArgumentException::class);
        $composite->testGetCacheKeyProxy($object);
    }

    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheItemPoolInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    private function makeStrategy($id, $index, $total = 3, $shouldThrow = false)
    {
        $mock = $this->createMock(ShardStrategyInterface::class);

        if ($shouldThrow) {
            $mock->method('resolveShardId')->willThrowException(new Exception('fail'));
            $mock->method('getTotalShards')->willThrowException(new Exception('fail'));
            $mock->method('resolveShardIndex')->willThrowException(new Exception('fail'));
        } else {
            $mock->method('resolveShardId')->willReturn($id);
            $mock->method('getTotalShards')->willReturn($total);
            $mock->method('resolveShardIndex')->willReturn($index);
        }

        return $mock;
    }
}
