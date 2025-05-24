<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Manager;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Exception\MissingEntityManagerException;

final class EntityManagerProxy implements EntityManagerProxyInterface
{
    private ?EntityManagerInterface $currentEntityManager = null;

    public function __construct(
        private readonly ShardConnectionManagerInterface $connectionManager,
        private readonly array $entityManagers = [],
    ) {
    }

    /**
     * Получить EntityManager для конкретного шарда.
     */
    public function forShard(string $shardId): EntityManagerInterface
    {
        if (!isset($this->entityManagers[$shardId])) {
            throw new MissingEntityManagerException("EntityManager for shard '$shardId' not found.");
        }

        $this->connectionManager->switchToShard($shardId);
        $this->currentEntityManager = $this->entityManagers[$shardId];

        return $this->currentEntityManager;
    }

    /**
     * Получить текущий EntityManager.
     */
    public function getCurrentEntityManager(): EntityManagerInterface
    {
        if (!$this->currentEntityManager) {
            throw new MissingEntityManagerException('Current EntityManager is not set.');
        }

        return $this->currentEntityManager;
    }

    /**
     * Получить список всех EntityManager-ов.
     */
    public function getEntityManagers(): array
    {
        return $this->entityManagers;
    }
}
