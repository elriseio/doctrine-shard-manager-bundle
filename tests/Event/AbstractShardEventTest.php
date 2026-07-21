<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Event;

use Elrise\Bundle\DoctrineShardManager\Event\AbstractShardEvent;
use Elrise\Bundle\DoctrineShardManager\Event\ShardResolvedEvent;
use PHPUnit\Framework\TestCase;

final class AbstractShardEventTest extends TestCase
{
    public function testGetLogContextContainsEventAndClass(): void
    {
        $event = new ShardResolvedEvent('App\\Entity\\User', 'hash', 'shard_0', true, 1500);

        $context = $event->getLogContext();

        self::assertSame(ShardResolvedEvent::NAME, $context['event']);
        self::assertSame(ShardResolvedEvent::class, $context['class']);
        self::assertSame('App\\Entity\\User', $context['fqn']);
        self::assertSame('hash', $context['strategy']);
        self::assertSame('shard_0', $context['shard_id']);
        self::assertTrue($context['cache_hit']);
        self::assertSame(1500, $context['duration_us']);
    }

    public function testNamedEventConstantIsStable(): void
    {
        self::assertSame('shard.resolved', ShardResolvedEvent::NAME);

        $event = new ShardResolvedEvent('App\\Entity\\User', 'hash', 'shard_0', false, 0);

        self::assertInstanceOf(AbstractShardEvent::class, $event);
        self::assertSame(ShardResolvedEvent::NAME, $event::NAME);
    }
}
