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
    public function findOneById(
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
     * @return object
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
     * @return object
     */
    public function flushShard(object $entity): object;

    /**
     * Find entities by criteria in the specified shard or all shards.
     *
     * @param array $criteria Search criteria
     * @param string $entityClass Entity FQCN
     * @param string|null $shardId Optional shard ID to search in
     * @return array<object> List of found entities
     */
    public function findBy(array $criteria, string $entityClass, ?string $shardId = null): array;

    /**
     * Find a single entity by criteria in the specified shard or all shards.
     *
     * @param array $criteria Search criteria
     * @param string $entityClass Entity FQCN
     * @param string|null $shardId Optional shard ID to search in
     * @return object|null The found entity or null if not found
     */
    public function findOneBy(array $criteria, string $entityClass, ?string $shardId = null): ?object;
}
