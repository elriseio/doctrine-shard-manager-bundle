<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Event;

use Symfony\Contracts\EventDispatcher\Event;

abstract class AbstractShardEvent extends Event
{
    public function getLogContext(): array
    {
        return [
            'event' => static::NAME,
            'class' => static::class,
        ];
    }
}
