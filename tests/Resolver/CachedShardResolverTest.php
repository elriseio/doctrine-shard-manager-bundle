<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Resolver;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Elrise\Bundle\DoctrineShardManager\Resolver\CachedShardResolver;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class CachedShardResolverTest extends TestCase
{
    public function testCacheMissInvokesWrappedResolver(): void
    {
        $strategy = new CacheTestStrategy();
        $inner = new ShardResolver(['hash' => $strategy]);
        $cache = new ArrayAdapter();
        $decorated = new CachedShardResolver($inner, $cache);

        $entity = new CacheTestEntity(5);
        $result = $decorated->resolveShardId($entity);

        $this->assertSame('shard_1', $result);
        $this->assertSame(1, $strategy->callCount);
    }

    public function testCacheHitDoesNotInvokeWrappedResolver(): void
    {
        $strategy = new CacheTestStrategy();
        $inner = new ShardResolver(['hash' => $strategy]);
        $cache = new ArrayAdapter();
        $decorated = new CachedShardResolver($inner, $cache);

        $entity = new CacheTestEntity(5);
        $decorated->resolveShardId($entity);
        $decorated->resolveShardId($entity);
        $decorated->resolveShardId($entity);

        $this->assertSame(1, $strategy->callCount, 'wrapped resolver must be invoked exactly once across three lookups');
    }

    public function testCachePoolExceptionFallsThroughToWrappedResolver(): void
    {
        $strategy = new CacheTestStrategy();
        $inner = new ShardResolver(['hash' => $strategy]);
        $cache = new ThrowingCachePool();
        $decorated = new CachedShardResolver($inner, $cache);

        $entity = new CacheTestEntity(5);

        $this->expectException(\RuntimeException::class);
        $decorated->resolveShardId($entity);
    }
}

#[Sharding(strategy: 'hash', key: 'userId', shardCount: 4)]
class CacheTestEntity
{
    public function __construct(private int $userId)
    {
    }

    public function getUserId(): int
    {
        return $this->userId;
    }
}

class CacheTestStrategy implements ShardStrategyInterface
{
    public int $callCount = 0;

    public function resolveShardId(mixed $key, array $options = []): string
    {
        $this->callCount++;

        return 'shard_'.(((int) $key) % ($options['shardCount'] ?? 1));
    }

    public function getTotalShards(): int
    {
        return 1;
    }

    public function resolveShardIndex(mixed $key): int
    {
        return 0;
    }

    public function getCacheKey(mixed $key): string
    {
        return '';
    }
}

class ThrowingCachePool extends ArrayAdapter
{
    public function getItem($key): \Symfony\Component\Cache\CacheItem
    {
        throw new \RuntimeException('cache pool unavailable');
    }
}