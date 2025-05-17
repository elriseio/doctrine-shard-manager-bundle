<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Context;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;

class ShardContext implements ShardContextInterface
{
    public function __construct(
        private ShardStrategyInterface $resolver,
        private ConnectionManagerInterface $connectionManager,
        private EntityManagerProxyInterface $entityManagerProxy,
    ) {
    }

    /**
     * Выполнить callback в контексте нужного шарда (connection + EM).
     *
     * @param callable(EntityManagerInterface, string): mixed $callback
     */
    public function withKey(mixed $key, callable $callback): mixed
    {
        $shardId = $this->resolver->resolveShardId($key);

        // Переключаемся на нужный connection (если у тебя пул коннектов)
        $this->connectionManager->switchToShard($shardId);

        // Получаем правильный EntityManager для этого шарда
        $em = $this->entityManagerProxy->forShard($shardId);

        // Прокидываем EM и shardId в колбэк
        return $callback($em, $shardId);
    }
}
