<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Command;

use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\MigrationPlan;
use Doctrine\Migrations\Metadata\MigrationPlanList;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use Elrise\Bundle\DoctrineShardManager\Command\ShardMigrateCommand;
use Elrise\Bundle\DoctrineShardManager\Command\ShardMigrationFactoryBuilder;
use Elrise\Bundle\DoctrineShardManager\Exception\MissingShardConnectionException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[AllowMockObjectsWithoutExpectations]
class ShardMigrateCommandTest extends TestCase
{
    public function testHappyPathRunsMigrationsOnTheConfiguredShard(): void
    {
        $factory = $this->createMock(DependencyFactory::class);
        $builder = $this->createMock(ShardMigrationFactoryBuilder::class);
        $builder
            ->expects($this->once())
            ->method('buildForShard')
            ->with('shard_1')
            ->willReturn($factory);

        $plan = new MigrationPlanList(
            [new MigrationPlan(new Version('Version20240101000000'), $this->makeMigration(), 'up')],
            'up',
        );

        $calculator = $this->createMock(\Doctrine\Migrations\Version\MigrationPlanCalculator::class);
        $calculator
            ->expects($this->once())
            ->method('getPlanUntilVersion')
            ->with($this->isInstanceOf(Version::class))
            ->willReturn($plan);
        $factory->method('getMigrationPlanCalculator')->willReturn($calculator);

        $migrator = $this->createMock(\Doctrine\Migrations\Migrator::class);
        $migrator
            ->expects($this->once())
            ->method('migrate')
            ->with($plan, $this->isInstanceOf(MigratorConfiguration::class));
        $factory->method('getMigrator')->willReturn($migrator);

        $command = new ShardMigrateCommand($builder);

        $exit = $command->run(
            new ArrayInput(['shard-id' => 'shard_1']),
            new BufferedOutput(),
        );

        $this->assertSame(0, $exit);
    }

    public function testMissingShardIdExitsNonZeroWithClearMessage(): void
    {
        $builder = $this->createMock(ShardMigrationFactoryBuilder::class);
        $builder
            ->expects($this->once())
            ->method('buildForShard')
            ->with('nope')
            ->willThrowException(new MissingShardConnectionException("Connection for shard 'nope' not found."));

        $command = new ShardMigrateCommand($builder);

        $exit = $command->run(
            new ArrayInput(['shard-id' => 'nope']),
            $output = new BufferedOutput(),
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString("Shard 'nope' not found", $output->fetch());
    }

    public function testDryRunPrintsPlannedMigrationsAndDoesNotMigrate(): void
    {
        $factory = $this->createMock(DependencyFactory::class);
        $builder = $this->createMock(ShardMigrationFactoryBuilder::class);
        $builder->method('buildForShard')->willReturn($factory);

        $plan = new MigrationPlanList(
            [new MigrationPlan(new Version('Version20240201000000'), $this->makeMigration(), 'up')],
            'up',
        );

        $calculator = $this->createMock(\Doctrine\Migrations\Version\MigrationPlanCalculator::class);
        $calculator->method('getPlanUntilVersion')->willReturn($plan);
        $factory->method('getMigrationPlanCalculator')->willReturn($calculator);

        $migrator = $this->createMock(\Doctrine\Migrations\Migrator::class);
        $migrator->expects($this->never())->method('migrate');
        $factory->method('getMigrator')->willReturn($migrator);

        $command = new ShardMigrateCommand($builder);

        $exit = $command->run(
            new ArrayInput(['shard-id' => 'shard_1', '--dry-run' => true]),
            $output = new BufferedOutput(),
        );

        $this->assertSame(0, $exit);
        $rendered = $output->fetch();
        $this->assertStringContainsString('[dry-run]', $rendered);
        $this->assertStringContainsString('Version20240201000000', $rendered);
    }

    private function makeMigration(): AbstractMigration
    {
        $conn = $this->createMock(\Doctrine\DBAL\Connection::class);
        $sm = $this->createMock(\Doctrine\DBAL\Schema\AbstractSchemaManager::class);
        $platform = $this->createMock(\Doctrine\DBAL\Platforms\AbstractPlatform::class);
        $conn->method('createSchemaManager')->willReturn($sm);
        $conn->method('getDatabasePlatform')->willReturn($platform);

        return new class($conn, new \Psr\Log\NullLogger()) extends AbstractMigration {
            public function up(\Doctrine\DBAL\Schema\Schema $schema): void
            {
            }

            public function down(\Doctrine\DBAL\Schema\Schema $schema): void
            {
            }
        };
    }
}
