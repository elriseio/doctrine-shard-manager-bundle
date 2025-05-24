<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Context;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;

final class ShardContext implements ShardContextInterface
{
    private ?string $currentShardId = null;

    public function __construct(
        private ShardResolverInterface $resolver,
        private ShardConnectionManagerInterface $connectionManager,
        private EntityManagerProxyInterface $entityManagerProxy,
    ) {
    }

    /**
     * Выполнить callback в контексте нужного шарда (connection + EM).
     *
     * @param callable(EntityManagerInterface, string): mixed $callback
     */
    public function withEntity(object $entity, callable $callback): mixed
    {
        $shardId = $this->resolver->resolveShardId($entity);

        // Переключаемся на нужный connection (если у тебя пул коннектов)
        $this->connectionManager->switchToShard($shardId);

        // Получаем правильный EntityManager для этого шарда
        $em = $this->entityManagerProxy->forShard($shardId);

        $this->currentShardId = $shardId;

        try {
            // Прокидываем EM и shardId в колбэк
            return $callback($em, $shardId);
        } finally {
            $this->currentShardId = null;
        }
    }

    public function getCurrentShardId(): ?string
    {
        return $this->currentShardId;
    }
}
