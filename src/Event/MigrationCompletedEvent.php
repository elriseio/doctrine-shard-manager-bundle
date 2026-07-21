<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class MigrationCompletedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.migration_completed';

    public function __construct(
        private string $shardId,
        private ?string $migrationSet,
        private int $rowsAffected,
        private int $durationMs,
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

    public function getRowsAffected(): int
    {
        return $this->rowsAffected;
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
            'migration_set' => $this->migrationSet,
            'rows_affected' => $this->rowsAffected,
            'duration_ms' => $this->durationMs,
        ]);
    }
}
