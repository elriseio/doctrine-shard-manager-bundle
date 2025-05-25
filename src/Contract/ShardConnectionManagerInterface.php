<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\DBAL\Connection;

interface ShardConnectionManagerInterface
{
    /**
     * Get the Doctrine DBAL connection for a specific shard by its ID.
     *
     * @param string $shardId the identifier of the shard
     *
     * @return Connection the Doctrine DBAL connection for the shard
     */
    public function getConnectionForShard(string $shardId): Connection;

    /**
     * Switch the current connection context to the specified shard.
     *
     * @param string $shardId the identifier of the shard to switch to
     */
    public function switchToShard(string $shardId): void;

    /**
     * Get the currently active Doctrine DBAL connection.
     *
     * @return Connection the current Doctrine DBAL connection
     */
    public function getCurrentConnection(): Connection;
}
