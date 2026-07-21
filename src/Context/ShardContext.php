<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Context;

use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Event\ContextEnteredEvent;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class ShardContext implements ShardContextInterface
{
    private ?string $currentShardId = null;

    private readonly LoggerInterface $logger;

    public function __construct(
        private ShardResolverInterface $resolver,
        private ShardConnectionManagerInterface $connectionManager,
        private EntityManagerProxyInterface $entityManagerProxy,
        ?LoggerInterface $logger = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    #[\Override]
    public function withEntity(object $entity, callable $callback): mixed
    {
        $shardId = $this->resolver->resolveShardId($entity);

        return $this->runInShardContext($shardId, 'withEntity', function ($em) use ($callback, $shardId) {
            return $callback($em, $shardId);
        });
    }

    #[\Override]
    public function withShard(string $shardId, callable $callback): mixed
    {
        return $this->runInShardContext($shardId, 'withShard', fn ($em) => $callback($em));
    }

    private function runInShardContext(string $shardId, string $callbackType, callable $callback): mixed
    {
        $start = hrtime(true);
        $this->connectionManager->switchToShard($shardId);
        $em = $this->entityManagerProxy->forShard($shardId);
        $this->currentShardId = $shardId;

        try {
            return $callback($em);
        } finally {
            $this->currentShardId = null;
            $durationUs = (int) ((hrtime(true) - $start) / 1000);

            $this->logger->debug('ShardContext entered', [
                'shard_id' => $shardId,
                'callback_type' => $callbackType,
                'duration_us' => $durationUs,
            ]);

            $this->eventDispatcher?->dispatch(new ContextEnteredEvent($shardId, $callbackType, $durationUs));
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
