<?php

namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardedRepositoryInterface
{
    /**
     * Find entity by ID and determine the correct shard based on configuration.
     *
     * @param mixed    $id          Entity identifier
     * @param string   $entityClass Entity FQCN
     * @param int|null $lockMode    Lock mode (optional)
     * @param int|null $lockVersion Lock version (optional)
     */
    public function findByShardId(
        mixed $id,
        string $entityClass,
        ?int $lockMode = null,
        ?int $lockVersion = null,
    ): ?object;

    /**
     * Persist the given entity to the appropriate shard.
     *
     * @param object $entity The entity to persist
     *
     * @return void
     */
    public function persistToShard(object $entity): object;

    /**
     * Remove the given entity from the appropriate shard.
     *
     * @param object $entity The entity to remove
     */
    public function removeFromShard(object $entity): void;

    /**
     * Flush changes for the given entity's shard.
     *
     * @param object $entity The entity whose shard should be flushed
     *
     * @return void
     */
    public function flushShard(object $entity): object;
}
