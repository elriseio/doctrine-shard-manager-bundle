<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class SagaRolledBackEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.saga_rolled_back';

    public function __construct(
        private string $shardId,
        private int $entityCount,
        private \Throwable $cause,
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

    public function getCause(): \Throwable
    {
        return $this->cause;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_id' => $this->shardId,
            'entity_count' => $this->entityCount,
            'cause' => $this->cause->getMessage(),
        ]);
    }
}
