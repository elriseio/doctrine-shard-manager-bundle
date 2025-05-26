<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardResolverInterface
{
    /**
     * Resolve the shard ID for the given entity.
     *
     * @param object $entity The entity for which to resolve the shard ID
     *
     * @return string The resolved shard ID
     */
    public function resolveShardId(object $entity): string;

    /**
     * Resolve the shard ID for the given entity ID and class.
     *
     * @param mixed  $id          The entity identifier
     * @param string $entityClass The class name of the entity
     *
     * @return string The resolved shard ID
     */
    public function resolveShardIdFromId(mixed $id, string $entityClass): string;

    /**
     * Resolve shard ID using array of criteria and entity class.
     */
    public function resolveShardIdFromCriteria(array $criteria, string $entityClass): string;

}
