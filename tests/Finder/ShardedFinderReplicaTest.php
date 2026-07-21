<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Finder;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Finder\ShardedFinder;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AllowMockObjectsWithoutExpectations]
final class ShardedFinderReplicaTest extends TestCase
{
    public function testReplicaAwareTrueWithReachableReplica(): void
    {
        $primary = $this->createMock(Connection::class);
        $replica = $this->createMock(Connection::class);
        $replica->method('getParams')->willReturn(['host' => 'replica-1']);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(self::atLeastOnce())->method('dispatch');

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->method('describeShard')->with('shard_0')->willReturn([
            'primary' => $primary,
            'replicas' => [$replica],
        ]);

        $finder = new ShardedFinder($connectionManager, $dispatcher);

        $rows = iterator_to_array($finder->find(static fn (Connection $c): array => [1, 2], ['shard_0'], true));

        self::assertSame([1, 2], $rows);
    }

    public function testReplicaAwareTrueWithAllReplicasUnreachableFallsBackToPrimary(): void
    {
        $primary = $this->createMock(Connection::class);
        $primary->method('getParams')->willReturn(['host' => 'primary']);

        $replica = $this->createMock(Connection::class);
        $replica->method('getParams')->willReturn(['host' => 'replica-down']);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(self::atLeastOnce())->method('dispatch');

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->method('describeShard')->with('shard_0')->willReturn([
            'primary' => $primary,
            'replicas' => [$replica],
        ]);

        $finder = new ShardedFinder($connectionManager, $dispatcher);

        $rows = iterator_to_array($finder->find(static fn (Connection $c): array => [7], ['shard_0'], true));

        self::assertSame([7], $rows);
    }

    public function testReplicaAwareFalseKeepsDefaultPrimaryOnlyPath(): void
    {
        $primary = $this->createMock(Connection::class);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(self::exactly(2))
            ->method('dispatch')
            ->willReturnCallback(static function (object $event) {
                return $event;
            });

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->expects(self::once())
            ->method('getConnectionForShard')
            ->with('shard_0')
            ->willReturn($primary);
        $connectionManager->expects(self::never())->method('describeShard');

        $finder = new ShardedFinder($connectionManager, $dispatcher);

        $rows = iterator_to_array($finder->find(static fn (Connection $c): array => [3], ['shard_0'], false));

        self::assertSame([3], $rows);
    }
}
