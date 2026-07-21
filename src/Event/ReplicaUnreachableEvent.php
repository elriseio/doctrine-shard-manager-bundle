<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class ReplicaUnreachableEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.replica_unreachable';

    public function __construct(
        private string $shardId,
        private string $host,
        private \Throwable $cause,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getCause(): \Throwable
    {
        return $this->cause;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_id' => $this->shardId,
            'host' => $this->host,
            'cause' => $this->cause->getMessage(),
        ]);
    }
}
