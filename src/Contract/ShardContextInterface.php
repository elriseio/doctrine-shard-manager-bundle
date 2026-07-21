<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\ORM\EntityManagerInterface;

interface ShardContextInterface
{
    /**
     * Execute a callback in the context of the required shard (connection + EntityManager).
     *
     * @param object                                          $entity   Shard key (for example, userId or partitionId)
     * @param callable(EntityManagerInterface, string): mixed $callback Callback that receives the EntityManager and shardId
     */
    public function withEntity(object $entity, callable $callback): mixed;

    /**
     * Execute a callback in the context of the specified shard.
     *
     * @param string                                  $shardId  The shard identifier
     * @param callable(EntityManagerInterface): mixed $callback Callback that receives the EntityManager
     *
     * @return mixed The value returned by the callback
     */
    public function withShard(string $shardId, callable $callback): mixed;

    /**
     * Get the current shard ID.
     *
     * @return string|null The current shard ID or null if not set
     */
    public function getCurrentShardId(): ?string;

    /**
     * Get a list of available shard IDs.
     *
     * @return string[]
     */
    public function getAvailableShards(): array;
}
