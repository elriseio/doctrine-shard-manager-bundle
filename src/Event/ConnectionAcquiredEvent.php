<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class ConnectionAcquiredEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.connection_acquired';

    public function __construct(
        private string $shardId,
        private int $durationUs,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getDurationUs(): int
    {
        return $this->durationUs;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_id' => $this->shardId,
            'duration_us' => $this->durationUs,
        ]);
    }
}
