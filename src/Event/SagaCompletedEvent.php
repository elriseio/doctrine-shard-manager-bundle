<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class SagaCompletedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.saga_completed';

    public function __construct(
        private int $totalRowsAffected,
        private int $totalDurationMs,
    ) {
    }

    public function getTotalRowsAffected(): int
    {
        return $this->totalRowsAffected;
    }

    public function getTotalDurationMs(): int
    {
        return $this->totalDurationMs;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'total_rows_affected' => $this->totalRowsAffected,
            'total_duration_ms' => $this->totalDurationMs,
        ]);
    }
}
