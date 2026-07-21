<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class FanOutShardCompletedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.fanout_shard_completed';

    public function __construct(
        private string $shardId,
        private int $rowCount,
        private int $durationUs,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getRowCount(): int
    {
        return $this->rowCount;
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
            'row_count' => $this->rowCount,
            'duration_us' => $this->durationUs,
        ]);
    }
}
