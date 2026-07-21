<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Context;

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

    #[\Override]
    public function withEntity(object $entity, callable $callback): mixed
    {
        $shardId = $this->resolver->resolveShardId($entity);
        $this->connectionManager->switchToShard($shardId);
        $em = $this->entityManagerProxy->forShard($shardId);
        $this->currentShardId = $shardId;

        try {
            return $callback($em, $shardId);
        } finally {
            $this->currentShardId = null;
        }
    }

    #[\Override]
    public function withShard(string $shardId, callable $callback): mixed
    {
        $this->connectionManager->switchToShard($shardId);
        $em = $this->entityManagerProxy->forShard($shardId);
        $this->currentShardId = $shardId;

        try {
            return $callback($em);
        } finally {
            $this->currentShardId = null;
        }
    }

    #[\Override]
    public function getCurrentShardId(): ?string
    {
        return $this->currentShardId;
    }

    #[\Override]
    public function getAvailableShards(): array
    {
        return $this->entityManagerProxy->getAvailableShards();
    }
}
