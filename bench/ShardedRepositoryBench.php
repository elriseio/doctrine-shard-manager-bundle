<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Repository\ShardedRepository;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;
use PHPUnit\Framework\MockObject\Generator\Generator;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class ShardedRepositoryBench
{
    private ShardedRepository $repository;

    public function setUp(): void
    {
        $resolver = new class implements ShardResolverInterface {
            public function resolveShardId(object $entity): string
            {
                return 'shard_3';
            }

            public function resolveShardIdFromId(mixed $id, string $entityClass): string
            {
                return 'shard_3';
            }

            /** @param array<string, mixed> $criteria */
            public function resolveShardIdFromCriteria(array $criteria, string $entityClass): string
            {
                return 'shard_3';
            }
        };

        $entityManager = (new Generator())->testDouble(EntityManagerInterface::class, false, [], [], '', false, true, true);
        assert($entityManager instanceof EntityManagerInterface);

        $context = new class($entityManager) implements ShardContextInterface {
            public function __construct(private readonly EntityManagerInterface $entityManager)
            {
            }

            public function withEntity(object $entity, callable $callback): mixed
            {
                return $callback($this->entityManager, 'shard_3');
            }

            public function withShard(string $shardId, callable $callback): mixed
            {
                return $callback($this->entityManager);
            }

            public function getCurrentShardId(): ?string
            {
                return 'shard_3';
            }

            public function getAvailableShards(): array
            {
                return ['shard_0', 'shard_1', 'shard_2', 'shard_3'];
            }
        };

        $this->repository = new ShardedRepository($context, $resolver);
    }

    public function tearDown(): void
    {
    }

    public function benchFindOneById(): void
    {
        $this->repository->findOneById(42, RepositoryBenchEntity::class);
    }
}

#[Sharding(strategy: 'hash', key: 'id', shardCount: 16)]
final class RepositoryBenchEntity
{
    public function __construct(private int $id)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }
}
