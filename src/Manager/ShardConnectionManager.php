<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Manager;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Exception\MissingShardConnectionException;

final class ShardConnectionManager implements ShardConnectionManagerInterface
{
    private ?Connection $currentConnection = null;

    public function __construct(
        private readonly array $connections = [],
    ) {
    }

    #[\Override]
    public function getConnectionForShard(string $shardId): Connection
    {
        if (!isset($this->connections[$shardId])) {
            throw new MissingShardConnectionException("Connection for shard '$shardId' not found.");
        }

        return $this->connections[$shardId];
    }

    #[\Override]
    public function switchToShard(string $shardId): void
    {
        $this->currentConnection = $this->getConnectionForShard($shardId);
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
