<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Manager;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use RuntimeException;

class EntityManagerProxy implements EntityManagerProxyInterface
{
    private ?EntityManagerInterface $currentEntityManager;

    public function __construct(
        private ConnectionManagerInterface $connectionManager,
        private array $entityManagers, // [shardId => EntityManagerInterface]
    ) {
        $this->connectionManager = $connectionManager;
        $this->entityManagers = $entityManagers;
        // Можно выбрать дефолтный менеджер, если хочешь
        $this->currentEntityManager = reset($entityManagers) ?: null;
    }

    /**
     * Получить EntityManager для конкретного шарда.
     */
    public function forShard(string $shardId): EntityManagerInterface
    {
        if (!isset($this->entityManagers[$shardId])) {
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
