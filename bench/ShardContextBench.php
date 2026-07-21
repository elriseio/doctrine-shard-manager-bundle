<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Context\ShardContext;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;
use PHPUnit\Framework\MockObject\Generator\Generator;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class ShardContextBench
{
    private ShardContextInterface $context;

    private ContextBenchEntity $entity;

    public function setUp(): void
    {
        $entityManager = (new Generator())->testDouble(EntityManagerInterface::class, false, [], [], '', false, true, true);
        assert($entityManager instanceof EntityManagerInterface);

        $entityManagerProxy = new class($entityManager) implements EntityManagerProxyInterface {
            public function __construct(private readonly EntityManagerInterface $entityManager)
            {
            }

            public function forShard(string $shardId): EntityManagerInterface
            {
                return $this->entityManager;
            }

            public function getCurrentEntityManager(): EntityManagerInterface
            {
                return $this->entityManager;
            }

            public function getEntityManagers(): array
            {
                return ['shard_0' => $this->entityManager];
            }

            public function getAvailableShards(): array
            {
                return ['shard_0'];
            }
        };

        $connectionManager = new class implements ShardConnectionManagerInterface {
            public function getConnectionForShard(string $shardId): \Doctrine\DBAL\Connection
            {
                throw new \RuntimeException('not used');
            }

            public function switchToShard(string $shardId): void
            {
            }

            public function getCurrentConnection(): \Doctrine\DBAL\Connection
            {
                throw new \RuntimeException('not used');
            }

            public function listShardIds(): array
            {
                return ['shard_3'];
            }

            public function describeShard(string $shardId): array
            {
                throw new \RuntimeException('not used');
            }
        };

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

        $this->context = new ShardContext($resolver, $connectionManager, $entityManagerProxy);
        $this->entity = new ContextBenchEntity(7);
    }

    public function tearDown(): void
    {
    }

    public function benchWithShard(): void
    {
        $this->context->withShard('shard_3', static fn (): null => null);
    }

    public function benchWithEntity(): void
    {
        $this->context->withEntity($this->entity, static fn (): null => null);
    }
}

#[Sharding(strategy: 'hash', key: 'userId', shardCount: 16)]
final class ContextBenchEntity
{
    public function __construct(private int $userId)
    {
    }

    public function getUserId(): int
    {
        return $this->userId;
    }
}
