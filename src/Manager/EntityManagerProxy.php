<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Manager;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use RuntimeException;

class EntityManagerProxy implements EntityManagerProxyInterface
{
    private ?EntityManagerInterface $currentEntityManager;

    public function __construct(
        private ShardConnectionManagerInterface $connectionManager,
        private array $entityManagers = [],
    ) {
        $this->currentEntityManager = reset($entityManagers) ?: null;
    }

    /**
     * Получить EntityManager для конкретного шарда.
     */
    public function forShard(string $shardId): EntityManagerInterface
    {
        if (!isset($this->entityManagers[$shardId])) {
            if($this->currentEntityManager) {
                // Если у нас есть текущий EntityManager, то можно его использовать
                return $this->currentEntityManager;
            }

            throw new RuntimeException("Missing EntityManager for shard '$shardId'");
        }

        // Переключить текущий Connection (опционально, если важно)
        $this->connectionManager->switchToShard($shardId);

        // Запоминаем активный EntityManager (можно использовать если нужен getCurrent)
        $this->currentEntityManager = $this->entityManagers[$shardId];

        return $this->entityManagers[$shardId];
    }

    /**
     * Получить текущий EntityManager (например, после явного выбора шарда).
     */
    public function getCurrentEntityManager(): EntityManagerInterface
    {
        if (!$this->currentEntityManager) {
            throw new RuntimeException('Current EntityManager is not set');
        }

        return $this->currentEntityManager;
    }

    /**
     * Получить список всех доступных EntityManager-ов (по shardId).
     */
    public function getEntityManagers(): array
    {
        return $this->entityManagers;
    }
}
