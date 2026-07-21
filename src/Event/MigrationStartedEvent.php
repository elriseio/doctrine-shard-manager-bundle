<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class MigrationStartedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.migration_started';

    public function __construct(
        private string $shardId,
        private ?string $migrationSet,
        private bool $dryRun,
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

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_id' => $this->shardId,
            'migration_set' => $this->migrationSet,
            'dry_run' => $this->dryRun,
        ]);
    }
}
