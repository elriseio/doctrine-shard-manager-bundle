<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class SagaStartedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.saga_started';

    public function __construct(
        private int $entityCount,
        private int $shardCount,
    ) {
    }

    public function getEntityCount(): int
    {
        return $this->entityCount;
    }

    public function getShardCount(): int
    {
        return $this->shardCount;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'entity_count' => $this->entityCount,
            'shard_count' => $this->shardCount,
        ]);
    }
}
