<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\ORM\EntityManagerInterface;

interface EntityManagerProxyInterface
{
    /**
     * Получить EntityManager для конкретного шарда.
     */
    public function forShard(string $shardId): EntityManagerInterface;

    /**
     * Получить текущий активный EntityManager (если реализовано состояние).
     */
    public function getCurrentEntityManager(): EntityManagerInterface;

    /**
     * Получить список всех EntityManager-ов.
     *
     * @return array<string, EntityManagerInterface>
     */
    public function getEntityManagers(): array;
}
