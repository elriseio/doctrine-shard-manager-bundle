<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class ShardResolvedEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.resolved';

    public function __construct(
        private string $fqn,
        private string $strategy,
        private string $shardId,
        private bool $cacheHit,
        private int $durationUs,
    ) {
    }

    public function getFqn(): string
    {
        return $this->fqn;
    }

    public function getStrategy(): string
    {
        return $this->strategy;
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function isCacheHit(): bool
    {
        return $this->cacheHit;
    }

    public function getDurationUs(): int
    {
        return $this->durationUs;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'fqn' => $this->fqn,
            'strategy' => $this->strategy,
            'shard_id' => $this->shardId,
            'cache_hit' => $this->cacheHit,
            'duration_us' => $this->durationUs,
        ]);
    }
}
