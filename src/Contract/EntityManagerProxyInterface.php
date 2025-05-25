<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\ORM\EntityManagerInterface;

interface EntityManagerProxyInterface
{
    /**
     * Get the EntityManager for a specific shard.
     */
    public function forShard(string $shardId): EntityManagerInterface;

    /**
     * Get the currently active EntityManager (if state is implemented).
     */
    public function getCurrentEntityManager(): EntityManagerInterface;

    /**
     * Get a list of all EntityManagers.
     *
     * @return array<string, EntityManagerInterface>
     */
    public function getEntityManagers(): array;

    /**
     * Get a list of available shard IDs.
     *
     * @return string[]
     */
    public function getAvailableShards(): array;
}
