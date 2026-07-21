<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class SagaFailedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.saga_failed';

    /**
     * @param list<string> $rolledBackShards
     */
    public function __construct(
        private string $failedShardId,
        private \Throwable $cause,
        private array $rolledBackShards,
    ) {
    }

    public function getFailedShardId(): string
    {
        return $this->failedShardId;
    }

    public function getCause(): \Throwable
    {
        return $this->cause;
    }

    /**
     * @return list<string>
     */
    public function getRolledBackShards(): array
    {
        return $this->rolledBackShards;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'failed_shard_id' => $this->failedShardId,
            'cause' => $this->cause->getMessage(),
            'rolled_back_shards' => $this->rolledBackShards,
        ]);
    }
}
