<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Listener;

use Doctrine\Persistence\Event\LifecycleEventArgs;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;

/**
 * @deprecated
 */
final readonly class ShardResolverListener
{
    public function __construct(
        private ShardResolverInterface $shardResolver,
        private ShardConnectionManagerInterface $connectionManager,
    ) {
    }

    public function prePersist(LifecycleEventArgs $args): void
    {
        $this->switchToCorrectShard($args);
    }

    public function preUpdate(LifecycleEventArgs $args): void
    {
        $this->switchToCorrectShard($args);
    }

    public function preRemove(LifecycleEventArgs $args): void
    {
        $this->switchToCorrectShard($args);
    }

    private function switchToCorrectShard(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!is_object($entity)) {
            return;
        }

        try {
            $shardId = $this->shardResolver->resolveShardId($entity);
            $this->connectionManager->switchToShard($shardId);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Failed to resolve shard', 0, $e);
        }
    }
}
