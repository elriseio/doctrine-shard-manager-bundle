<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Finder;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Event\FanOutFailedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\FanOutShardCompletedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\FanOutStartedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\ReplicaFallbackEvent;
use Elrise\Bundle\DoctrineShardManager\Event\ReplicaSelectedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\ReplicaUnreachableEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Read-only helper that fans a query out to multiple shards and yields
 * results lazily via a Generator.
 *
 * v1 is sequential; each shard is queried one after another in the order
 * given by `$shardIds`. The generator holds one row at a time across the
 * fan-out, so memory is bounded by the largest single-shard result set.
 *
 * The class is intentionally side-effect-free with respect to
 * `ShardContext` (the write-path state machine). It only consults
 * `ShardConnectionManager::getConnectionForShard` and never invokes
 * `switchToShard` or `getCurrentConnection`.
 *
 * @see docs/contracts/sharded-finder.md  v1 contract
 * @see docs/adr/0004-cross-shard-read-coordinator.md  Wave 4 decision
 */
final class ShardedFinder
{
    private bool $started = false;

    public function __construct(
        private readonly ShardConnectionManagerInterface $connectionManager,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private readonly bool $defaultReplicaAware = false,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(Connection): iterable<T> $query
     * @param list<string>                      $shardIds
     *
     * @return \Generator<int, T, mixed, void>
     */
    public function find(callable $query, array $shardIds, bool $replicaAware = false): \Generator
    {
        $effectiveReplicaAware = $replicaAware || $this->defaultReplicaAware;

        if (!$this->started) {
            $this->started = true;
            $this->eventDispatcher?->dispatch(new FanOutStartedEvent(\count($shardIds), array_values($shardIds)));
        }

        foreach ($shardIds as $shardId) {
            $start = hrtime(true);
            $rowCount = 0;

            try {
                $connection = $effectiveReplicaAware
                    ? $this->resolveReplicaConnection($shardId)
                    : $this->connectionManager->getConnectionForShard($shardId);
            } catch (\Throwable $e) {
                $durationUs = (int) ((hrtime(true) - $start) / 1000);
                $this->eventDispatcher?->dispatch(new FanOutFailedEvent($shardId, 'connection_resolution', $e));

                throw new \RuntimeException(sprintf("ShardedFinder failed on shard '%s' during connection resolution: %s", $shardId, $e->getMessage()), 0, $e);
            }

            try {
                $rows = $query($connection);
            } catch (\Throwable $e) {
                $durationUs = (int) ((hrtime(true) - $start) / 1000);
                $this->eventDispatcher?->dispatch(new FanOutFailedEvent($shardId, 'query_execution', $e));

                throw new \RuntimeException(sprintf("ShardedFinder failed on shard '%s' during query: %s", $shardId, $e->getMessage()), 0, $e);
            }

            foreach ($rows as $row) {
                ++$rowCount;
                yield $row;
            }

            $durationUs = (int) ((hrtime(true) - $start) / 1000);
            $this->eventDispatcher?->dispatch(new FanOutShardCompletedEvent($shardId, $rowCount, $durationUs));
        }
    }

    private function resolveReplicaConnection(string $shardId): Connection
    {
        $described = $this->connectionManager->describeShard($shardId);
        $replicas = $described['replicas'];

        $lastError = null;
        foreach ($replicas as $replica) {
            try {
                $replica->executeQuery('SELECT 1');
                $this->eventDispatcher?->dispatch(new ReplicaSelectedEvent($shardId, 'replica', $this->hostOf($replica)));

                return $replica;
            } catch (\Throwable $e) {
                $lastError = $e;
                $this->eventDispatcher?->dispatch(new ReplicaUnreachableEvent($shardId, $this->hostOf($replica), $e));
            }
        }

        if ([] !== $replicas) {
            $this->eventDispatcher?->dispatch(new ReplicaFallbackEvent($shardId, 'replica', 'primary'));
        }

        try {
            $described['primary']->executeQuery('SELECT 1');
            $this->eventDispatcher?->dispatch(new ReplicaSelectedEvent($shardId, 'primary', $this->hostOf($described['primary'])));

            return $described['primary'];
        } catch (\Throwable $e) {
            $cause = $lastError ?? $e;
            throw new \RuntimeException(sprintf("ShardedFinder could not reach any replica or primary for shard '%s': %s", $shardId, $cause->getMessage()), 0, $cause);
        }
    }

    private function hostOf(Connection $connection): string
    {
        $params = $connection->getParams();

        return isset($params['host']) && \is_string($params['host']) ? $params['host'] : 'unknown';
    }
}
