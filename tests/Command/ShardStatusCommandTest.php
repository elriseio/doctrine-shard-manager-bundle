<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Command;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Command\ShardStatusCommand;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[AllowMockObjectsWithoutExpectations]
final class ShardStatusCommandTest extends TestCase
{
    public function testAllReachable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getParams')->willReturn(['host' => 'mysql-primary']);

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->method('listShardIds')->willReturn(['shard_0', 'shard_1']);
        $connectionManager->method('describeShard')->willReturnCallback(static fn (): array => [
            'primary' => $connection,
            'replicas' => [],
        ]);

        $probe = static fn (Connection $c, string $id): array => ['reachable' => true, 'latency_ms' => 12];

        $command = new ShardStatusCommand($connectionManager, $probe);
        $application = new Application();
        $application->add($command);
        $tester = new CommandTester($application->find('shard:status'));

        $exit = $tester->execute([]);

        self::assertSame(0, $exit);
        $display = $tester->getDisplay();
        self::assertStringContainsString('shard_0', $display);
        self::assertStringContainsString('shard_1', $display);
        self::assertStringContainsString('yes', $display);
    }

    public function testOneUnreachable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getParams')->willReturn(['host' => 'mysql-primary']);

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->method('listShardIds')->willReturn(['shard_0', 'shard_1']);
        $connectionManager->method('describeShard')->willReturnCallback(static fn (): array => [
            'primary' => $connection,
            'replicas' => [],
        ]);

        $probe = static function (Connection $c, string $id): array {
            if ('shard_1' === $id) {
                return ['reachable' => false, 'latency_ms' => 1000];
            }

            return ['reachable' => true, 'latency_ms' => 8];
        };

        $command = new ShardStatusCommand($connectionManager, $probe);
        $application = new Application();
        $application->add($command);
        $tester = new CommandTester($application->find('shard:status'));

        $exit = $tester->execute([]);

        self::assertSame(0, $exit);
        $display = $tester->getDisplay();
        self::assertStringContainsString('no', $display);
    }

    public function testJsonOutputFormat(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getParams')->willReturn(['host' => 'mysql-primary']);

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->method('listShardIds')->willReturn(['shard_0']);
        $connectionManager->method('describeShard')->willReturnCallback(static fn (): array => [
            'primary' => $connection,
            'replicas' => [],
        ]);

        $probe = static fn (Connection $c, string $id): array => ['reachable' => true, 'latency_ms' => 5];

        $command = new ShardStatusCommand($connectionManager, $probe);
        $application = new Application();
        $application->add($command);
        $tester = new CommandTester($application->find('shard:status'));

        $exit = $tester->execute(['--format' => 'json']);

        self::assertSame(0, $exit);
        $display = $tester->getDisplay();
        self::assertStringContainsString('"shard_id": "shard_0"', $display);
        self::assertStringContainsString('"role": "primary"', $display);
        self::assertStringContainsString('"host": "mysql-primary"', $display);
        self::assertStringContainsString('"latency_ms": 5', $display);
    }
}
