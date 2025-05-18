<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\DBAL\Connection;

interface ShardConnectionManagerInterface
{
    public function getConnectionForShard(string $shardId): Connection;

    public function switchToShard(string $shardId): void;

    public function getCurrentConnection(): Connection;
}
