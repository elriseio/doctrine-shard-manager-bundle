<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use DateTime;
use DateTimeImmutable;
use Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto\RangeShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;
use RuntimeException;

class RangeShardStrategyTest extends TestCase
{
    public function testResolveShardIdBasicRanges(): void
    {
        $strategy = $this->createStrategy([
            ['min' => 0, 'max' => 9,    'shard' => 's1'],
            ['min' => 10, 'max' => 99,  'shard' => 's2'],
            ['min' => 100, 'max' => 999, 'shard' => 's3'],
        ]);

        $this->assertEquals('s1', $strategy->resolveShardId(0));
        $this->assertEquals('s1', $strategy->resolveShardId(9));
        $this->assertEquals('s2', $strategy->resolveShardId(10));
        $this->assertEquals('s2', $strategy->resolveShardId(99));
        $this->assertEquals('s3', $strategy->resolveShardId(100));
        $this->assertEquals('s3', $strategy->resolveShardId(555));
        $this->assertEquals('s3', $strategy->resolveShardId(999));
    }

    public function testResolveShardIdThrowsOnOutOfRange(): void
    {
        $strategy = $this->createStrategy([
            ['min' => 0, 'max' => 9,   'shard' => 's1'],
            ['min' => 10, 'max' => 99, 'shard' => 's2'],
        ]);
        $this->expectException(RuntimeException::class);
        $strategy->resolveShardId(150);
    }

    public function testResolveShardIndex(): void
    {
        $strategy = $this->createStrategy(
            rangeTable: [
                ['min' => 0, 'max' => 49, 'shard' => 'A'],
            ],
            shardPrefix: '',
        );

        $this->assertEquals(-1, $strategy->resolveShardIndex(5));   // A
    }

    public function testGetTotalShards(): void
    {
        $strategy = $this->createStrategy([
            ['min' => 0, 'max' => 49,   'shard' => 'A'],
            ['min' => 50, 'max' => 99,  'shard' => 'B'],
            ['min' => 100, 'max' => 199, 'shard' => 'A'],
        ]);
        $this->assertEquals(2, $strategy->getTotalShards());
    }

    public function testThrowsOnOverlappingRanges(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createStrategy([
            ['min' => 0, 'max' => 50,   'shard' => 'X'],
            ['min' => 40, 'max' => 99,  'shard' => 'Y'],
        ]);
    }

    public function testThrowsOnWrongRangeFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createStrategy([
            ['min' => 0, 'max' => 10], // missing 'shard'
        ]);
    }

    public function testThrowsOnNonNumericKey(): void
    {
        $strategy = $this->createStrategy([
            ['min' => 0, 'max' => 10, 'shard' => 'A'],
        ]);
        $this->expectException(InvalidArgumentException::class);
        $strategy->resolveShardId('not_a_number');
    }

    public function testCacheIsUsed(): void
    {
        $rangeTable = [
            ['min' => 0, 'max' => 9,    'shard' => 'foo'],
            ['min' => 10, 'max' => 99,  'shard' => 'bar'],
        ];
        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cacheItem = $this->createMock(CacheItemInterface::class);
        $cacheKey = 'range_shard_' . md5('15');

        $cache->expects($this->once())
            ->method('getItem')
            ->with($cacheKey)
            ->willReturn($cacheItem);

        $cacheItem->expects($this->once())->method('isHit')->willReturn(false);
        $cacheItem->expects($this->once())->method('set')->with('bar')->willReturnSelf();
        $cacheItem->expects($this->once())->method('expiresAfter')->willReturnSelf();
        $cache->expects($this->once())->method('save')->with($cacheItem);

        $config = new RangeShardConfig(
            rangeTable: $rangeTable,
            cacheTtl: 100,
        );

        $strategy = new RangeShardStrategy($config, $cache, new NullLogger());
        $this->assertEquals('bar', $strategy->resolveShardId(15));
    }

    public function testResolveShardIdLargeRanges(): void
    {
        $strategy = $this->createStrategy([
            ['min' => 0,           'max' => 999_999,     'shard' => 'S0'],
            ['min' => 1_000_000,   'max' => 9_999_999,   'shard' => 'S1'],
            ['min' => 10_000_000,  'max' => 99_999_999,  'shard' => 'S2'],
            ['min' => 100_000_000, 'max' => 999_999_999, 'shard' => 'S3'],
        ]);

        $this->assertEquals('S0', $strategy->resolveShardId(0));
        $this->assertEquals('S0', $strategy->resolveShardId(999_999));
        $this->assertEquals('S1', $strategy->resolveShardId(1_000_000));
        $this->assertEquals('S2', $strategy->resolveShardId(10_000_000));
        $this->assertEquals('S3', $strategy->resolveShardId(100_000_000));
    }

    public function testResolveShardIndexLargeRanges(): void
    {
        $strategy = $this->createStrategy(
            rangeTable: [
                ['min' => 0,           'max' => 999_999,     'shard' => 'S0'],
                ['min' => 1_000_000,   'max' => 9_999_999,   'shard' => 'S1'],
                ['min' => 10_000_000,  'max' => 99_999_999,  'shard' => 'S2'],
                ['min' => 100_000_000, 'max' => 999_999_999, 'shard' => 'S3'],
            ], shardPrefix: '',
        );

        $this->assertEquals(-1, $strategy->resolveShardIndex(0));
        $this->assertEquals(-1, $strategy->resolveShardIndex(1_000_000));
        $this->assertEquals(-1, $strategy->resolveShardIndex(10_000_000));
        $this->assertEquals(-1, $strategy->resolveShardIndex(100_000_000));
    }

    public function testThrowsOnLargeOutOfRange(): void
    {
        $strategy = $this->createStrategy([
            ['min' => 0,           'max' => 999_999,     'shard' => 'S0'],
            ['min' => 1_000_000,   'max' => 9_999_999,   'shard' => 'S1'],
        ]);
        $this->expectException(RuntimeException::class);
        $strategy->resolveShardId(2_000_000_000);
    }

    public function testResolveShardIdSupportsDateTime(): void
    {
        $strategy = $this->createStrategy([
            ['min' => strtotime('2020-01-01'), 'max' => strtotime('2020-12-31'), 'shard' => 'year2020'],
            ['min' => strtotime('2021-01-01'), 'max' => strtotime('2021-12-31'), 'shard' => 'year2021'],
        ]);

        $this->assertEquals('year2020', $strategy->resolveShardId(new DateTime('2020-06-01')));
        $this->assertEquals('year2021', $strategy->resolveShardId(new DateTimeImmutable('2021-08-15')));
        $this->assertEquals('year2020', $strategy->resolveShardId(strtotime('2020-03-01')));
    }

    public function testResolveShardIdSupportsStringDate(): void
    {
        $strategy = $this->createStrategy([
            ['min' => '2020-01-01', 'max' => '2020-12-31', 'shard' => 's2020'],
            ['min' => '2021-01-01', 'max' => '2021-12-31', 'shard' => 's2021'],
        ]);

        $this->assertEquals('s2020', $strategy->resolveShardId('2020-07-01'));
        $this->assertEquals('s2021', $strategy->resolveShardId('2021-05-15'));
    }

    public function testResolveShardIndexWithPrefixAndOffset(): void
    {
        $strategy = new RangeShardStrategy(
            new RangeShardConfig(
                rangeTable: [['min' => 0, 'max' => 10, 'shard' => 's_101']],
                shardIndexOffset: 100,
                shardPrefix: 's_',
            ),
        );

        $this->assertEquals(1, $strategy->resolveShardIndex(5)); // 101 - 100
    }

    public function testResolveShardIndexWithInvalidSuffix(): void
    {
        $strategy = new RangeShardStrategy(
            new RangeShardConfig(
                rangeTable: [['min' => 0, 'max' => 10, 'shard' => 'sh_one']],
                shardPrefix: 'sh_',
            ),
        );

        $this->expectException(RuntimeException::class);
        $strategy->resolveShardIndex(5);
    }

    public function testSupportsFloatAndMixedRangeBoundaries(): void
    {
        $strategy = new RangeShardStrategy(
            new RangeShardConfig(
                rangeTable: [
                    ['min' => 0.0, 'max' => 10, 'shard' => 'float'],
                    ['min' => 11, 'max' => '2025-01-01', 'shard' => 'date'],
                ],
            ),
        );

        $this->assertEquals('float', $strategy->resolveShardId(5.5));
        $this->assertEquals('date', $strategy->resolveShardId(strtotime('2024-01-01')));
    }

    private function createStrategy(array $rangeTable, int $cacheTtl = 86400, string $shardPrefix = 'shard_'): RangeShardStrategy
    {
        return new RangeShardStrategy(
            new RangeShardConfig(
                rangeTable: $rangeTable,
                cacheTtl: $cacheTtl,
                shardPrefix: $shardPrefix,
            ),
            null,
            null,
        );
    }
}
