<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Resolver;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use PHPUnit\Framework\TestCase;

/**
 * @see docs/components/resolver.md::I-RES1
 *
 * Invariant under test: when both `doctrine_shard.sharding_configs.<FQCN>`
 * (the "DI config") and `#[Sharding(...)]` (the attribute) declare
 * sharding for the same FQCN, the DI config wins.
 */
class ShardResolverPrecedenceTest extends TestCase
{
    public function testDiConfigStrategyWinsOverAttributeStrategy(): void
    {
        $hashStrategy = new PrecedenceHashStrategy();
        $rangeStrategy = new PrecedenceRangeStrategy();

        $resolver = new ShardResolver(
            strategies: ['hash' => $hashStrategy, 'range' => $rangeStrategy],
            shardingConfigs: [
                PrecedenceUser::class => [
                    'strategy' => 'range',
                    'key' => 'userId',
                    'shardCount' => 4,
                ],
            ],
        );

        $user = new PrecedenceUser(5);
        $shardId = $resolver->resolveShardId($user);

        $this->assertSame('range_5', $shardId);
        $this->assertSame(1, $rangeStrategy->callCount, 'range strategy must be selected by DI config');
        $this->assertSame(0, $hashStrategy->callCount, 'attribute hash strategy must be overridden');
    }

    public function testDiConfigKeyWinsOverAttributeKey(): void
    {
        $strategy = new PrecedenceHashStrategy();

        $resolver = new ShardResolver(
            strategies: ['hash' => $strategy],
            shardingConfigs: [
                PrecedenceTenant::class => [
                    'strategy' => 'hash',
                    'key' => 'tenant_id',
                    'shardCount' => 4,
                ],
            ],
        );

        $entity = new PrecedenceTenant(tenantIdGetter: 5, tenant_id: 7);
        $shardId = $resolver->resolveShardId($entity);

        $this->assertSame('shard_3', $shardId);
        $this->assertSame(
            [7, ['shardCount' => 4, 'ranges' => []]],
            $strategy->calledWith[0],
            'resolver must extract key `tenant_id` from property (DI override), not from `getTenantId()`',
        );
    }

    public function testDiConfigShardCountWinsOverAttributeShardCount(): void
    {
        $strategy = new PrecedenceHashStrategy();

        $resolver = new ShardResolver(
            strategies: ['hash' => $strategy],
            shardingConfigs: [
                PrecedenceUser::class => [
                    'strategy' => 'hash',
                    'key' => 'userId',
                    'shardCount' => 8,
                ],
            ],
        );

        $user = new PrecedenceUser(11);
        $resolver->resolveShardId($user);

        $this->assertSame(
            [11, ['shardCount' => 8, 'ranges' => []]],
            $strategy->calledWith[0],
            'resolver must propagate DI shardCount=8 to the strategy, not the attribute shardCount=4',
        );
    }
}

#[Sharding(strategy: 'hash', key: 'userId', shardCount: 4)]
class PrecedenceUser
{
    public function __construct(private int $userId)
    {
    }

    public function getUserId(): int
    {
        return $this->userId;
    }
}

#[Sharding(strategy: 'hash', key: 'tenantId', shardCount: 4)]
class PrecedenceTenant
{
    public function __construct(
        private int $tenantIdGetter,
        public int $tenant_id,
    ) {
    }

    public function getTenantId(): int
    {
        return $this->tenantIdGetter;
    }
}

class PrecedenceHashStrategy implements ShardStrategyInterface
{
    public int $callCount = 0;

    public array $calledWith = [];

    public function resolveShardId(mixed $key, array $options = []): string
    {
        ++$this->callCount;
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

class PrecedenceRangeStrategy implements ShardStrategyInterface
{
    public int $callCount = 0;

    public function resolveShardId(mixed $key, array $options = []): string
    {
        ++$this->callCount;

        return 'range_'.(int) $key;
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
