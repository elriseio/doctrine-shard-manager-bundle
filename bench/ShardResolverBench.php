<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class ShardResolverBench
{
    private ShardResolver $resolver;

    private ShardResolver $compositeResolver;

    private ResolverBenchEntity $entity;

    private CompositeResolverBenchEntity $compositeEntity;

    public function setUp(): void
    {
        $strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16));

        $this->resolver = new ShardResolver(
            ['hash' => $strategy],
            [
                ResolverBenchEntity::class => [
                    'strategy' => 'hash',
                    'key' => 'userId',
                    'shardCount' => 16,
                ],
            ],
        );

        $this->compositeResolver = new ShardResolver(
            ['hash' => $strategy],
            [
                CompositeResolverBenchEntity::class => [
                    'strategy' => 'hash',
                    'key' => ['tenantId', 'userId'],
                    'shardCount' => 16,
                ],
            ],
        );

        $this->entity = new ResolverBenchEntity(7);
        $this->compositeEntity = new CompositeResolverBenchEntity('tenant-42', 7);
    }

    public function tearDown(): void
    {
    }

    public function benchResolveFromEntity(): void
    {
        $this->resolver->resolveShardId($this->entity);
    }

    public function benchResolveFromId(): void
    {
        $this->resolver->resolveShardIdFromId(7, ResolverBenchEntity::class);
    }

    public function benchResolveFromCriteria(): void
    {
        $this->compositeResolver->resolveShardIdFromCriteria(
            ['tenantId' => 'tenant-42', 'userId' => 7],
            CompositeResolverBenchEntity::class,
        );
        $this->compositeResolver->resolveShardId($this->compositeEntity);
    }
}

#[Sharding(strategy: 'hash', key: 'userId', shardCount: 16)]
final class ResolverBenchEntity
{
    public function __construct(private int $userId)
    {
    }

    public function getUserId(): int
    {
        return $this->userId;
    }
}

#[Sharding(strategy: 'hash', key: ['tenantId', 'userId'], shardCount: 16)]
final class CompositeResolverBenchEntity
{
    public function __construct(
        private string $tenantId,
        private int $userId,
    ) {
    }

    public function getTenantId(): string
    {
        return $this->tenantId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }
}
