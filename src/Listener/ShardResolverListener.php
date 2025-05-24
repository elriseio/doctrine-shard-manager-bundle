<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Listener;

use Doctrine\Persistence\Event\LifecycleEventArgs;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager;

class ShardResolverListener
{
    private ShardResolverInterface $shardResolver;
    private ShardConnectionManager $connectionManager;

    public function __construct(
        ShardResolverInterface $shardResolver,
        ShardConnectionManager $connectionManager,
    ) {
        $this->shardResolver = $shardResolver;
        $this->connectionManager = $connectionManager;
    }

    public function prePersist(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        // Determine shardId using the resolver
        $shardId = $this->shardResolver->resolveShardId($entity);

        // Switch to the required shard in the connection manager
        $this->connectionManager->switchToShard($shardId);
    }
}
