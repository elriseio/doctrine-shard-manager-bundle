<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class MigrationFailedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.migration_failed';

    public function __construct(
        private string $shardId,
        private ?string $migrationSet,
        private string $phase,
        private \Throwable $cause,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getMigrationSet(): ?string
    {
        return $this->migrationSet;
    }

    public function getPhase(): string
    {
        return $this->phase;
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
            'migration_set' => $this->migrationSet,
            'phase' => $this->phase,
            'cause' => $this->cause->getMessage(),
        ]);
    }
}
