<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Manager;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Event\ConnectionAcquiredEvent;
use Elrise\Bundle\DoctrineShardManager\Exception\MissingShardConnectionException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class ShardConnectionManager implements ShardConnectionManagerInterface
{
    private ?Connection $currentConnection = null;

    private readonly LoggerInterface $logger;

    /**
     * @param array<string, Connection|array{primary: Connection, replicas?: list<Connection>}> $connections
     */
    public function __construct(
        private readonly array $connections = [],
        ?LoggerInterface $logger = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @return list<string>
     */
    public function listShardIds(): array
    {
        return array_keys($this->connections);
    }

    /**
     * @return array{primary: Connection, replicas: list<Connection>}
     */
    public function describeShard(string $shardId): array
    {
        $entry = $this->connections[$shardId] ?? throw new MissingShardConnectionException("Connection for shard '$shardId' not found.");

        if (\is_array($entry) && \array_key_exists('primary', $entry)) {
            return [
                'primary' => $entry['primary'],
                'replicas' => $entry['replicas'] ?? [],
            ];
        }

        if (!$entry instanceof Connection) {
            throw new MissingShardConnectionException("Shard '$shardId' has malformed connection configuration.");
        }

        return ['primary' => $entry, 'replicas' => []];
    }

    #[\Override]
    public function getConnectionForShard(string $shardId): Connection
    {
        $entry = $this->connections[$shardId] ?? throw new MissingShardConnectionException("Connection for shard '$shardId' not found.");

        if ($entry instanceof Connection) {
            return $entry;
        }

        if (\is_array($entry) && isset($entry['primary'])) {
            return $entry['primary'];
        }

        throw new MissingShardConnectionException("Shard '$shardId' has malformed connection configuration.");
    }

    #[\Override]
    public function switchToShard(string $shardId): void
    {
        $start = hrtime(true);
        $this->currentConnection = $this->getConnectionForShard($shardId);
        $durationUs = (int) ((hrtime(true) - $start) / 1000);

        $this->logger->debug('ShardConnectionManager acquired connection', [
            'shard_id' => $shardId,
            'duration_us' => $durationUs,
        ]);

        $this->eventDispatcher?->dispatch(new ConnectionAcquiredEvent($shardId, $durationUs));
    }

    #[\Override]
    public function getCurrentConnection(): Connection
    {
        if (!$this->currentConnection) {
            throw new MissingShardConnectionException('No shard is currently selected.');
        }

        return $this->currentConnection;
    }
}
