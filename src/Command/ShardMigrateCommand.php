<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Command;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use Elrise\Bundle\DoctrineShardManager\Exception\MissingShardConnectionException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'shard:migrate',
    description: 'Runs Doctrine Migrations against a single named shard (additive).',
)]
class ShardMigrateCommand extends Command
{
    public function __construct(
        private readonly ShardMigrationFactoryBuilder $factoryBuilder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('shard-id', InputArgument::REQUIRED, 'Shard ID (e.g., shard_3)')
            ->addOption('migration-set', null, InputOption::VALUE_REQUIRED, 'Migration set to apply; defaults to all available', null)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the planned migrations without applying them');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $shardId = (string) $input->getArgument('shard-id');
        $migrationSet = $input->getOption('migration-set');
        $dryRun = (bool) $input->getOption('dry-run');

        try {
            $factory = $this->factoryBuilder->buildForShard($shardId);
        } catch (MissingShardConnectionException $e) {
            $output->writeln(sprintf(
                "<error>Shard '%s' not found: %s</error>",
                $shardId,
                $e->getMessage(),
            ));

            return Command::FAILURE;
        } catch (\Throwable $e) {
            $output->writeln(sprintf(
                "<error>Failed to resolve connection for shard '%s': %s</error>",
                $shardId,
                $e->getMessage(),
            ));

            return Command::FAILURE;
        }

        try {
            $planList = $this->buildPlan($factory, $migrationSet);
        } catch (\Throwable $e) {
            $output->writeln('<error>Failed to build migration plan: ' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $count = count($planList->getItems());

        if ($dryRun) {
            $output->writeln(sprintf('<info>[dry-run] shard=%s migrations=%d</info>', $shardId, $count));
            foreach ($planList->getItems() as $plan) {
                $output->writeln(sprintf('  - %s', (string) $plan->getVersion()));
            }

            return Command::SUCCESS;
        }

        if ($count === 0) {
            $output->writeln(sprintf('<info>No pending migrations for shard=%s</info>', $shardId));

            return Command::SUCCESS;
        }

        $output->writeln(sprintf('<info>Applying %d migration(s) to shard=%s</info>', $count, $shardId));
        $migratorConfig = (new MigratorConfiguration())->setDryRun(false);
        $factory->getMigrator()->migrate($planList, $migratorConfig);
        $output->writeln('<info>Done.</info>');

        return Command::SUCCESS;
    }

    private function buildPlan(DependencyFactory $factory, ?string $migrationSet): \Doctrine\Migrations\Metadata\MigrationPlanList
    {
        $calculator = $factory->getMigrationPlanCalculator();

        if ($migrationSet === null || $migrationSet === '') {
            return $calculator->getPlanUntilVersion(new Version('latest'));
        }

        return $calculator->getPlanUntilVersion(new Version($migrationSet));
    }
}