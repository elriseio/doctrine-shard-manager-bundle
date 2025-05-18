<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Manager;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use RuntimeException;

class ShardConnectionManager implements ShardConnectionManagerInterface
{
    private ?Connection $currentConnection;

    public function __construct(
        private array $connections = [],
    )
    {
        // Можно выбрать дефолтный connection, если хочешь
        $this->currentConnection = reset($connections) ?: null;
    }

    public function getConnectionForShard(string $shardId): Connection
    {
        if (!isset($this->connections[$shardId])) {
            if ($this->currentConnection) {
                // Если у нас есть текущий connection, то можно его использовать
                return $this->currentConnection;
            }

            throw new RuntimeException("Missing connection for shard '$shardId'");
        }

        return $this->connections[$shardId];
    }

    public function switchToShard(string $shardId): void
    {
        $this->currentConnection = $this->getConnectionForShard($shardId);
    }

    public function getCurrentConnection(): Connection
    {
        if (!$this->currentConnection) {
            throw new RuntimeException('Current connection is not set');
        }

        return $this->currentConnection;
    }
}
