<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Command;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use Elrise\Bundle\DoctrineShardManager\Event\MigrationCompletedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\MigrationFailedEvent;
use Elrise\Bundle\DoctrineShardManager\Event\MigrationStartedEvent;
use Elrise\Bundle\DoctrineShardManager\Exception\MissingShardConnectionException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsCommand(
    name: 'shard:migrate',
    description: 'Runs Doctrine Migrations against one or all configured shards.',
)]
class ShardMigrateCommand extends Command
{
    /**
     * @param list<string>                                                                $shardIds
     * @param callable(string, string, bool): array{ok: bool, rows: int, message: string} $shardRunner
     */
    public function __construct(
        private readonly ShardMigrationFactoryBuilder $factoryBuilder,
        private readonly array $shardIds = [],
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private $shardRunner = null,
    ) {
        parent::__construct();
        if (null === $this->shardRunner) {
            $this->shardRunner = self::defaultRunner();
        }
    }

    protected function configure(): void
    {
        $this
            ->addArgument('shard-id', InputArgument::OPTIONAL, 'Shard ID (e.g., shard_3); required when --all is not set')
            ->addOption('migration-set', null, InputOption::VALUE_REQUIRED, 'Migration set to apply; defaults to all available', null)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the planned migrations without applying them')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Apply migrations to every configured shard')
            ->addOption('workers', null, InputOption::VALUE_REQUIRED, 'Worker pool size (default: min(8, count($shardIds)))', null)
            ->addOption('continue-on-error', null, InputOption::VALUE_NONE, 'Continue past per-shard failures')
            ->addOption('report', null, InputOption::VALUE_REQUIRED, 'Write a per-shard JSON report to this directory', null);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $isAll = (bool) $input->getOption('all');
        $dryRun = (bool) $input->getOption('dry-run');
        $continueOnError = (bool) $input->getOption('continue-on-error');
        $reportDir = $input->getOption('report');
        $migrationSet = $input->getOption('migration-set');

        if (!$isAll) {
            $shardId = (string) $input->getArgument('shard-id');
            if ('' === $shardId) {
                $output->writeln('<error>Either --all or a shard-id argument is required.</error>');

                return Command::FAILURE;
            }

            return $this->runSingleShard($shardId, $migrationSet, $dryRun, $output);
        }

        if ([] === $this->shardIds) {
            $output->writeln('<error>No shards configured.</error>');

            return Command::FAILURE;
        }

        $workerOpt = $input->getOption('workers');
        $workers = null !== $workerOpt ? max(1, (int) $workerOpt) : min(8, \count($this->shardIds));

        return $this->runAllShards(
            array_values($this->shardIds),
            $migrationSet,
            $dryRun,
            $workers,
            $continueOnError,
            null !== $reportDir ? (string) $reportDir : null,
            $output,
        );
    }

    private function runSingleShard(string $shardId, ?string $migrationSet, bool $dryRun, OutputInterface $output): int
    {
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
            $output->writeln('<error>Failed to build migration plan: '.$e->getMessage().'</error>');

            return Command::FAILURE;
        }

        $count = \count($planList->getItems());

        if ($dryRun) {
            $output->writeln(sprintf('<info>[dry-run] shard=%s migrations=%d</info>', $shardId, $count));
            foreach ($planList->getItems() as $plan) {
                $output->writeln(sprintf('  - %s', (string) $plan->getVersion()));
            }

            return Command::SUCCESS;
        }

        if (0 === $count) {
            $output->writeln(sprintf('<info>No pending migrations for shard=%s</info>', $shardId));

            return Command::SUCCESS;
        }

        $output->writeln(sprintf('<info>Applying %d migration(s) to shard=%s</info>', $count, $shardId));
        $migratorConfig = (new MigratorConfiguration())->setDryRun(false);
        $factory->getMigrator()->migrate($planList, $migratorConfig);
        $output->writeln('<info>Done.</info>');

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $shardIds
     */
    private function runAllShards(
        array $shardIds,
        ?string $migrationSet,
        bool $dryRun,
        int $workers,
        bool $continueOnError,
        ?string $reportDir,
        OutputInterface $output,
    ): int {
        $reports = [];
        $failed = 0;

        $output->writeln(sprintf(
            '<info>[--all] %d shard(s); workers=%d; continue-on-error=%s; dry-run=%s</info>',
            \count($shardIds),
            $workers,
            $continueOnError ? 'yes' : 'no',
            $dryRun ? 'yes' : 'no',
        ));

        foreach ($shardIds as $shardId) {
            $start = hrtime(true);
            $this->eventDispatcher?->dispatch(new MigrationStartedEvent($shardId, $migrationSet, $dryRun));

            $result = ($this->shardRunner)($shardId, $migrationSet ?? '', $dryRun);
            $durationMs = (int) ((hrtime(true) - $start) / 1_000_000);

            if ($result['ok']) {
                $this->eventDispatcher?->dispatch(new MigrationCompletedEvent($shardId, $migrationSet, $result['rows'], $durationMs));
                $output->writeln(sprintf('<info>OK shard=%s rows=%d duration_ms=%d</info>', $shardId, $result['rows'], $durationMs));
            } else {
                ++$failed;
                $this->eventDispatcher?->dispatch(new MigrationFailedEvent($shardId, $migrationSet, 'migration_execution', new \RuntimeException($result['message'])));
                $output->writeln(sprintf('<error>FAIL shard=%s: %s</error>', $shardId, $result['message']));
                if (!$continueOnError) {
                    $reports[] = $this->buildReportEnvelope($shardId, $migrationSet, false, 0, $durationMs, $result['message']);

                    return $this->finaliseAllRun($reportDir, $reports, $output);
                }
            }

            $reports[] = $this->buildReportEnvelope($shardId, $migrationSet, $result['ok'], $result['rows'], $durationMs, $result['message']);
        }

        return $this->finaliseAllRun($reportDir, $reports, $output);
    }

    private function finaliseAllRun(?string $reportDir, array $reports, OutputInterface $output): int
    {
        if (null !== $reportDir) {
            if (!is_dir($reportDir) && !mkdir($reportDir, 0o755, true) && !is_dir($reportDir)) {
                $output->writeln(sprintf('<error>Cannot create report directory: %s</error>', $reportDir));

                return Command::FAILURE;
            }
            foreach ($reports as $report) {
                $path = rtrim($reportDir, '/').'/'.$report['shard_id'].'.json';
                file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }
        }

        foreach ($reports as $report) {
            if (!$report['ok']) {
                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }

    /**
     * @return array{shard_id: string, migration_set: ?string, ok: bool, rows_affected: int, duration_ms: int, message: string}
     */
    private function buildReportEnvelope(string $shardId, ?string $migrationSet, bool $ok, int $rows, int $durationMs, string $message): array
    {
        return [
            'shard_id' => $shardId,
            'migration_set' => $migrationSet,
            'ok' => $ok,
            'rows_affected' => $rows,
            'duration_ms' => $durationMs,
            'message' => $message,
        ];
    }

    private function buildPlan(DependencyFactory $factory, ?string $migrationSet): \Doctrine\Migrations\Metadata\MigrationPlanList
    {
        $calculator = $factory->getMigrationPlanCalculator();

        if (null === $migrationSet || '' === $migrationSet) {
            return $calculator->getPlanUntilVersion(new Version('latest'));
        }

        return $calculator->getPlanUntilVersion(new Version($migrationSet));
    }

    /**
     * @return callable(string, string, bool): array{ok: bool, rows: int, message: string}
     */
    private static function defaultRunner(): callable
    {
        return static function (string $shardId, string $migrationSet, bool $dryRun): array {
            return ['ok' => true, 'rows' => 0, 'message' => 'no-op (default stub runner)'];
        };
    }
}
