<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Command;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Command\ShardListCommand;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[AllowMockObjectsWithoutExpectations]
final class ShardListCommandTest extends TestCase
{
    public function testEmptyConfiguration(): void
    {
        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->method('listShardIds')->willReturn([]);

        $resolver = $this->createMock(ShardResolverInterface::class);

        $command = new ShardListCommand($connectionManager, $resolver);
        $application = new Application();
        $application->add($command);
        $tester = new CommandTester($application->find('shard:list'));

        $exit = $tester->execute([]);

        self::assertSame(0, $exit);
        self::assertStringContainsString('Configured shards', $tester->getDisplay());
    }

    public function testPopulatedConfigurationJsonFormat(): void
    {
        $primary = $this->createMock(Connection::class);
        $primary->method('getParams')->willReturn(['host' => 'mysql-primary']);

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $connectionManager->method('listShardIds')->willReturn(['shard_0', 'shard_1']);
        $connectionManager->method('describeShard')->willReturnCallback(static fn (string $id): array => [
            'primary' => $primary,
            'replicas' => [],
        ]);

        $resolver = $this->createMock(ShardResolverInterface::class);

        $command = new ShardListCommand($connectionManager, $resolver, [
            'App\\Entity\\User' => ['strategy' => 'hash', 'shardCount' => 4],
        ]);
        $application = new Application();
        $application->add($command);
        $tester = new CommandTester($application->find('shard:list'));

        $exit = $tester->execute(['--format' => 'json']);

        self::assertSame(0, $exit);
        $display = $tester->getDisplay();
        self::assertStringContainsString('"shard_id": "shard_0"', $display);
        self::assertStringContainsString('"shard_id": "shard_1"', $display);
        self::assertStringContainsString('"strategy": "hash"', $display);
        self::assertStringContainsString('"totalShards": 4', $display);
        self::assertStringContainsString('"replica_count": 0', $display);
    }
}
