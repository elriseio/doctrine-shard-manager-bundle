<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class SagaShardCommittedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.saga_shard_committed';

    public function __construct(
        private string $shardId,
        private int $entityCount,
        private int $durationMs,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getEntityCount(): int
    {
        return $this->entityCount;
    }

    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_id' => $this->shardId,
            'entity_count' => $this->entityCount,
            'duration_ms' => $this->durationMs,
        ]);
    }
}
