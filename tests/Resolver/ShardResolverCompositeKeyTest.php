<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Resolver;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use PHPUnit\Framework\TestCase;

/**
 * @see docs/components/resolver.md::I-RES5
 * @see docs/RUNBOOK.md::Failure Mode 3
 *
 * DE-014 — partial composite-key criteria MUST raise, extras in criteria MUST be ignored.
 */
class ShardResolverCompositeKeyTest extends TestCase
{
    public function testPartialCompositeKeyRaisesRuntimeException(): void
    {
        $strategy = new CompositeKeyHashStrategy();

        $resolver = new ShardResolver(
            strategies: ['hash' => $strategy],
            shardingConfigs: [
                CompositeKeyEntity::class => [
                    'strategy' => 'hash',
                    'key' => ['tenantId', 'region'],
                    'shardCount' => 4,
                ],
            ],
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Missing key 'region' in criteria for " . CompositeKeyEntity::class);

        $resolver->resolveShardIdFromCriteria(['tenantId' => 1], CompositeKeyEntity::class);
    }

    public function testExtrasInCriteriaAreIgnored(): void
    {
        $strategy = new CompositeKeyHashStrategy();

        $resolver = new ShardResolver(
            strategies: ['hash' => $strategy],
            shardingConfigs: [
                CompositeKeySingle::class => [
                    'strategy' => 'hash',
                    'key' => 'tenantId',
                    'shardCount' => 4,
                ],
            ],
        );

        $shardId = $resolver->resolveShardIdFromCriteria(
            ['tenantId' => 1, 'unused' => 'x'],
            CompositeKeySingle::class,
        );

        $this->assertSame('shard_1', $shardId);
        $this->assertSame([1, ['shardCount' => 4, 'ranges' => []]], $strategy->calledWith[0]);
    }

    public function testFullCompositeKeyStillResolves(): void
    {
        $strategy = new CompositeKeyHashStrategy();

        $resolver = new ShardResolver(
            strategies: ['hash' => $strategy],
            shardingConfigs: [
                CompositeKeyEntity::class => [
                    'strategy' => 'hash',
                    'key' => ['tenantId', 'region'],
                    'shardCount' => 10,
                ],
            ],
        );

        $shardId = $resolver->resolveShardIdFromCriteria(
            ['tenantId' => 2, 'region' => 8],
            CompositeKeyEntity::class,
        );

        $this->assertSame('shard_0', $shardId);
        $this->assertSame(
            [['tenantId' => 2, 'region' => 8], ['shardCount' => 10, 'ranges' => []]],
            $strategy->calledWith[0],
        );
    }
}

#[Sharding(strategy: 'hash', key: 'tenantId', shardCount: 4)]
class CompositeKeySingle
{
}

#[Sharding(strategy: 'hash', key: ['tenantId', 'region'], shardCount: 4)]
class CompositeKeyEntity
{
}

class CompositeKeyHashStrategy implements ShardStrategyInterface
{
    public int $callCount = 0;

    public array $calledWith = [];

    public function resolveShardId(mixed $key, array $options = []): string
    {
        $this->callCount++;
        $this->calledWith[] = [$key, $options];

        $count = $options['shardCount'] ?? 1;
        $value = is_array($key) ? array_sum($key) : (int) $key;

        return 'shard_'.($value % $count);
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