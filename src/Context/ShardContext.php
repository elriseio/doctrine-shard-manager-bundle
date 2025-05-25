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
     * Execute a callback in the context of the required shard (connection + EM).
     *
     * @param callable(EntityManagerInterface, string): mixed $callback
     */
    public function withEntity(object $entity, callable $callback): mixed
    {
        $shardId = $this->resolver->resolveShardId($entity);

        // Switch to the required connection (if you have a connection pool)
        $this->connectionManager->switchToShard($shardId);

        // Get the correct EntityManager for this shard
        $em = $this->entityManagerProxy->forShard($shardId);

        $this->currentShardId = $shardId;

        try {
            // Pass EM and shardId to the callback
            return $callback($em, $shardId);
        } finally {
            $this->currentShardId = null;
        }
    }

    public function getCurrentShardId(): ?string
    {
        return $this->currentShardId;
    }

    public function getAvailableShards(): array
    {
        return $this->entityManagerProxy->getAvailableShards();
    }
}
