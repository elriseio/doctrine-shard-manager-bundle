<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Context;

use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Event\ContextEnteredEvent;
use Elrise\Bundle\DoctrineShardManager\Event\SagaCompletedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\SagaFailedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\SagaRolledBackEvent;
use Elrise\Bundle\DoctrineShardManager\Event\SagaShardCommittedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\SagaStartedEvent;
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

        return $this->runInShardContext($shardId, 'withEntity', fn ($em) => $callback($em, $shardId));
    }

    #[\Override]
    public function withShard(string $shardId, callable $callback): mixed
    {
        return $this->runInShardContext($shardId, 'withShard', fn ($em) => $callback($em));
    }

    /**
     * Saga-pattern cross-shard write coordination.
     *
     * @param list<object>                                                $entities
     * @param callable(EntityManagerInterface, list<object>, bool): mixed $callback
     *                                                                              Third arg is `_rollback_` flag when the saga is compensating
     */
    public function withEntities(array $entities, callable $callback): mixed
    {
        if ([] === $entities) {
            return null;
        }

        $groups = $this->groupEntitiesByShard($entities);
        $shardIds = array_keys($groups);

        $startedAt = hrtime(true);
        $this->eventDispatcher?->dispatch(new SagaStartedEvent(\count($entities), \count($shardIds)));

        $committedShards = [];
        $failedShard = null;
        $failureCause = null;
        $totalRows = 0;

        try {
            foreach ($shardIds as $shardId) {
                $shardEntities = $groups[$shardId];
                $em = $this->entityManagerProxy->forShard($shardId);

                $shardStartedAt = hrtime(true);
                $rows = $callback($em, $shardEntities, false);
                $durationMs = (int) ((hrtime(true) - $shardStartedAt) / 1_000_000);

                $committedShards[] = $shardId;
                $totalRows += \is_int($rows) ? $rows : 1;
                $this->eventDispatcher?->dispatch(new SagaShardCommittedEvent($shardId, \count($shardEntities), $durationMs));
            }
        } catch (\Throwable $cause) {
            $failedShard = $shardIds[\count($committedShards)] ?? 'unknown';
            $failureCause = $cause;
        }

        if (null !== $failureCause) {
            $rolledBack = [];
            foreach (array_reverse($committedShards) as $shardId) {
                $em = $this->entityManagerProxy->forShard($shardId);
                try {
                    $callback($em, $groups[$shardId], true);
                    $rolledBack[] = $shardId;
                    $this->eventDispatcher?->dispatch(new SagaRolledBackEvent($shardId, \count($groups[$shardId]), $failureCause));
                } catch (\Throwable $rollbackCause) {
                    $this->eventDispatcher?->dispatch(new SagaRolledBackEvent($shardId, \count($groups[$shardId]), $rollbackCause));
                }
            }

            $this->eventDispatcher?->dispatch(new SagaFailedEvent($failedShard, $failureCause, $rolledBack));

            throw $failureCause;
        }

        $totalDurationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);
        $this->eventDispatcher?->dispatch(new SagaCompletedEvent($totalRows, $totalDurationMs));

        return $totalRows;
    }

    /**
     * @param list<object> $entities
     *
     * @return array<string, list<object>>
     */
    private function groupEntitiesByShard(array $entities): array
    {
        $groups = [];
        foreach ($entities as $entity) {
            $shardId = $this->resolver->resolveShardId($entity);
            $groups[$shardId] ??= [];
            $groups[$shardId][] = $entity;
        }

        return $groups;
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
