<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class FanOutStartedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.fanout_started';

    /**
     * @param list<string> $shardIds
     */
    public function __construct(
        private int $shardCount,
        private array $shardIds,
    ) {
    }

    public function getShardCount(): int
    {
        return $this->shardCount;
    }

    /**
     * @return list<string>
     */
    public function getShardIds(): array
    {
        return $this->shardIds;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_count' => $this->shardCount,
            'shard_ids' => $this->shardIds,
        ]);
    }
}
