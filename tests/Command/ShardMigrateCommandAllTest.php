<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Command;

use Elrise\Bundle\DoctrineShardManager\Command\ShardMigrateCommand;
use Elrise\Bundle\DoctrineShardManager\Command\ShardMigrationFactoryBuilder;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[AllowMockObjectsWithoutExpectations]
final class ShardMigrateCommandAllTest extends TestCase
{
    public function testHappyPathAllShardsMigrated(): void
    {
        $runner = static fn (string $shardId, string $migrationSet, bool $dryRun): array => [
            'ok' => true,
            'rows' => 2,
            'message' => 'ok',
        ];

        $command = new ShardMigrateCommand(
            $this->createMock(ShardMigrationFactoryBuilder::class),
            ['shard_0', 'shard_1', 'shard_2'],
            null,
            $runner,
        );

        $tester = new CommandTester($this->wrapCommand($command));
        $tester->execute(['--all' => true, '--workers' => 2]);

        self::assertSame(0, $tester->getStatusCode());
        $display = $tester->getDisplay();
        self::assertStringContainsString('[--all] 3 shard(s)', $display);
        self::assertStringContainsString('OK shard=shard_0', $display);
        self::assertStringContainsString('OK shard=shard_1', $display);
        self::assertStringContainsString('OK shard=shard_2', $display);
    }

    public function testPartialFailureWithContinueOnError(): void
    {
        $runner = static function (string $shardId, string $migrationSet, bool $dryRun): array {
            if ('shard_1' === $shardId) {
                return ['ok' => false, 'rows' => 0, 'message' => 'boom'];
            }

            return ['ok' => true, 'rows' => 1, 'message' => 'ok'];
        };

        $command = new ShardMigrateCommand(
            $this->createMock(ShardMigrationFactoryBuilder::class),
            ['shard_0', 'shard_1', 'shard_2'],
            null,
            $runner,
        );

        $tester = new CommandTester($this->wrapCommand($command));
        $tester->execute(['--all' => true, '--continue-on-error' => true]);

        self::assertSame(1, $tester->getStatusCode());
        $display = $tester->getDisplay();
        self::assertStringContainsString('FAIL shard=shard_1: boom', $display);
        self::assertStringContainsString('OK shard=shard_0', $display);
        self::assertStringContainsString('OK shard=shard_2', $display);
    }

    public function testPartialFailureDefaultStopsOnFirstError(): void
    {
        $runnerCalls = [];
        $runner = static function (string $shardId, string $migrationSet, bool $dryRun) use (&$runnerCalls): array {
            $runnerCalls[] = $shardId;
            if ('shard_1' === $shardId) {
                return ['ok' => false, 'rows' => 0, 'message' => 'boom'];
            }

            return ['ok' => true, 'rows' => 1, 'message' => 'ok'];
        };

        $command = new ShardMigrateCommand(
            $this->createMock(ShardMigrationFactoryBuilder::class),
            ['shard_0', 'shard_1', 'shard_2'],
            null,
            $runner,
        );

        $tester = new CommandTester($this->wrapCommand($command));
        $tester->execute(['--all' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame(['shard_0', 'shard_1'], $runnerCalls);
        self::assertStringNotContainsString('OK shard=shard_2', $tester->getDisplay());
    }

    private function wrapCommand(ShardMigrateCommand $command): \Symfony\Component\Console\Command\Command
    {
        $application = new Application();
        $application->add($command);

        return $application->find('shard:migrate');
    }
}
