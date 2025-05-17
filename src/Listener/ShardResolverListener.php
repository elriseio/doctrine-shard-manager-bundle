<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Listener;

use Doctrine\Persistence\Event\LifecycleEventArgs;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Manager\ConnectionManager;

class ShardResolverListener
{
    private ShardResolverInterface $shardResolver;
    private ConnectionManager $connectionManager;

    public function __construct(
        ShardResolverInterface $shardResolver,
        ConnectionManager $connectionManager,
    ) {
        $this->shardResolver = $shardResolver;
        $this->connectionManager = $connectionManager;
    }

    public function prePersist(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        // Определяем shardId через резолвер
        $shardId = $this->shardResolver->resolveShardId($entity);

        // Переключаемся на нужный shard в connection manager
        $this->connectionManager->switchToShard($shardId);
    }
}
