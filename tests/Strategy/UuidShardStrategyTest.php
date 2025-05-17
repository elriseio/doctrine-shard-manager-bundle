<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class UuidShardStrategyTest extends TestCase
{
    public function testConstructWithValidParameters(): void
    {
        $strategy = new UuidShardStrategy(16, 'shard_', null, 3600, null, 4);
        $this->assertEquals(16, $strategy->getTotalShards());
    }

    public function testConstructWithInvalidShardCount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new UuidShardStrategy(0);
    }

    public function testConstructWithInvalidShardBits(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new UuidShardStrategy(16, 'shard_', null, 3600, null, 9);
    }

    public function testConstructWithShardCountExceedingBits(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new UuidShardStrategy(17, 'shard_', null, 3600, null, 4);
    }

    public function testGenerateUuidWithShard(): void
    {
        $strategy = new UuidShardStrategy(16, 'shard_', null, 3600, null, 4);
        $uuid = $strategy->generateUuidWithShard(5);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid,
        );

        $shardId = $strategy->resolveShardId($uuid);
        $this->assertEquals('shard_5', $shardId);
    }

    public function testResolveShardIdWithValidUuid(): void
    {
        $strategy = new UuidShardStrategy(16, 'shard_', null, 3600, null, 4);
        $uuid = $strategy->generateUuidWithShard(3);
        $shardId = $strategy->resolveShardId($uuid);
        $this->assertEquals('shard_3', $shardId);
    }

    public function testResolveShardIdWithInvalidUuid(): void
    {
        $strategy = new UuidShardStrategy(16);
        $this->expectException(InvalidArgumentException::class);
        $strategy->resolveShardId('invalid-uuid');
    }

    public function testResolveShardIdWithCacheHit(): void
    {
        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cacheItem = $this->createMock(CacheItemInterface::class);
        $cacheItem->method('isHit')->willReturn(true);
        $cacheItem->method('get')->willReturn('shard_2');
        $cache->method('getItem')->willReturn($cacheItem);

        $strategy = new UuidShardStrategy(16, 'shard_', $cache);
        $uuid = '01890a5d-3b1a-7c1b-8b1a-9c2b3d4e5f6a';
        $shardId = $strategy->resolveShardId($uuid);

        $this->assertEquals('shard_2', $shardId);
    }

    public function testResolveShardIdWithCacheMissSavesValue(): void
    {
        $cache = new ArrayAdapter();
        $strategy = new UuidShardStrategy(16, 'shard_', $cache);
        $uuid = $strategy->generateUuidWithShard(7);

        $shardId = $strategy->resolveShardId($uuid);
        $cacheItem = $cache->getItem('uuid_shard_' . md5($uuid));

        $this->assertTrue($cacheItem->isHit());
        $this->assertEquals($shardId, $cacheItem->get());
    }

    public function testResolveShardIndex(): void
    {
        $strategy = new UuidShardStrategy(16);
        $uuid = $strategy->generateUuidWithShard(5);
        $index = $strategy->resolveShardIndex($uuid);
        $this->assertEquals(5, $index);
    }

    public function testLoggerCalledOnResolve(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with(
            $this->stringContains('UUIDv7 strategy resolved shard'),
            $this->anything(),
        );

        $strategy = new UuidShardStrategy(16, 'shard_', null, 3600, $logger);
        $uuid = $strategy->generateUuidWithShard(2);
        $strategy->resolveShardId($uuid);
    }
}
