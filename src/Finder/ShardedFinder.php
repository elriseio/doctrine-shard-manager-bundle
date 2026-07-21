<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Finder;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Event\FanOutFailedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\FanOutShardCompletedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\FanOutStartedEvent;
use Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager;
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
        private readonly ShardConnectionManager $connectionManager,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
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
    public function find(callable $query, array $shardIds): \Generator
    {
        if (!$this->started) {
            $this->started = true;
            $this->eventDispatcher?->dispatch(new FanOutStartedEvent(\count($shardIds), array_values($shardIds)));
        }

        foreach ($shardIds as $shardId) {
            $start = hrtime(true);
            $rowCount = 0;

            try {
                $connection = $this->connectionManager->getConnectionForShard($shardId);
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
}
