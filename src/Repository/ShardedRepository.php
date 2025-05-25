<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Repository;

use Doctrine\DBAL\LockMode;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardedRepositoryInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;

final class ShardedRepository implements ShardedRepositoryInterface
{
    public function __construct(
        private ShardResolverInterface $shardResolver,
        private EntityManagerProxyInterface $entityManagerProxy,
    ) {
    }

    public function findByShardId(mixed $id, string $entityClass, LockMode|int|null $lockMode = null, ?int $lockVersion = null): ?object
    {
        $shardId = $this->shardResolver->resolveShardIdFromId($id, $entityClass);
        $em = $this->entityManagerProxy->forShard($shardId);

        return $em->getRepository($entityClass)->find($id, $lockMode, $lockVersion);
    }

    public function persistToShard(object $entity): object
    {
        $shardId = $this->shardResolver->resolveShardId($entity);
        $em = $this->entityManagerProxy->forShard($shardId);
        $em->persist($entity);

        return $entity;
    }

    public function removeFromShard(object $entity): void
    {
        $shardId = $this->shardResolver->resolveShardId($entity);
        $em = $this->entityManagerProxy->forShard($shardId);
        $em->remove($entity);
    }

    public function flushShard(object $entity): object
    {
        $shardId = $this->shardResolver->resolveShardId($entity);
        $em = $this->entityManagerProxy->forShard($shardId);
        $em->flush();

        return $entity;
    }
}
