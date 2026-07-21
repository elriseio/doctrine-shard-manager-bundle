<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

final class ContextEnteredEvent extends AbstractShardEvent
{
    public const string NAME = 'shard.context_entered';

    public function __construct(
        private string $shardId,
        private string $callbackType,
        private int $durationUs,
    ) {
    }

    public function getShardId(): string
    {
        return $this->shardId;
    }

    public function getCallbackType(): string
    {
        return $this->callbackType;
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
            'callback_type' => $this->callbackType,
            'duration_us' => $this->durationUs,
        ]);
    }
}
