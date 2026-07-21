<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class ReplicaSelectedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.replica_selected';

    public function __construct(
        private string $shardId,
        private string $role,
        private string $host,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_id' => $this->shardId,
            'role' => $this->role,
            'host' => $this->host,
        ]);
    }
}
