<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Repository;

use Doctrine\DBAL\LockMode;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardedRepositoryInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;

readonly class ShardedRepository implements ShardedRepositoryInterface
{
    public function __construct(
        private ShardContextInterface $context,
        private ShardResolverInterface $resolver,
    ) {
    }

    #[\Override]
    public function findOneById(mixed $id, string $entityClass, LockMode|int|null $lockMode = null, ?int $lockVersion = null): ?object
    {
        $shardId = $this->resolver->resolveShardIdFromId($id, $entityClass);

        return $this->context->withShard($shardId, function ($em) use ($id, $entityClass, $lockMode, $lockVersion) {
            return $em->getRepository($entityClass)->find($id, $lockMode, $lockVersion);
        });
    }

    #[\Override]
    public function findBy(array $criteria, string $entityClass, ?string $shardId = null): array
    {
        $shardId ??= $this->resolver->resolveShardIdFromCriteria($criteria, $entityClass);

        return $this->context->withShard($shardId, function ($em) use ($entityClass, $criteria) {
            return $em->getRepository($entityClass)->findBy($criteria);
        });
    }

    #[\Override]
    public function findOneBy(array $criteria, string $entityClass, ?string $shardId = null): ?object
    {
        $shardId ??= $this->resolver->resolveShardIdFromCriteria($criteria, $entityClass);

        return $this->context->withShard($shardId, function ($em) use ($entityClass, $criteria) {
            return $em->getRepository($entityClass)->findOneBy($criteria);
        });
    }


    #[\Override]
    public function persistToShard(object $entity): object
    {
        return $this->context->withEntity($entity, function ($em) use ($entity) {
            $em->persist($entity);
            return $entity;
        });
    }

    #[\Override]
    public function removeFromShard(object $entity): void
    {
        $this->context->withEntity($entity, fn($em) => $em->remove($entity));
    }

    #[\Override]
    public function flushShard(object $entity): object
    {
        return $this->context->withEntity($entity, function ($em) use ($entity) {
            $em->flush();
            return $entity;
        });
    }
}
