<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class ReplicaFallbackEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.replica_fallback';

    public function __construct(
        private string $shardId,
        private string $attemptedRole,
        private string $fallbackRole,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getAttemptedRole(): string
    {
        return $this->attemptedRole;
    }

    public function getFallbackRole(): string
    {
        return $this->fallbackRole;
    }

    #[\Override]
    public function getLogContext(): array
    {
        return array_merge(parent::getLogContext(), [
            'shard_id' => $this->shardId,
            'attempted_role' => $this->attemptedRole,
            'fallback_role' => $this->fallbackRole,
        ]);
    }
}
