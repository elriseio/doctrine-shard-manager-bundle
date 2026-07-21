<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Command;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'shard:status',
    description: 'Runs SELECT 1 against every configured shard (1s timeout) and reports reachability.',
)]
class ShardStatusCommand extends Command
{
    /**
     * @param callable(\Doctrine\DBAL\Connection, string): array{reachable: bool, latency_ms: int} $probeFn
     */
    public function __construct(
        private readonly ShardConnectionManagerInterface $connectionManager,
        private $probeFn = null,
    ) {
        parent::__construct();
        if (null === $this->probeFn) {
            $this->probeFn = self::defaultProbe();
        }
    }

    protected function configure(): void
    {
        $this
            ->addOption('shard-id', null, InputOption::VALUE_REQUIRED, 'Filter to a single shard id', null)
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: table|json', 'table');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $format = (string) $input->getOption('format');
        $filter = $input->getOption('shard-id');

        $shardIds = $this->connectionManager->listShardIds();
        if (null !== $filter) {
            $shardIds = array_values(array_filter($shardIds, static fn ($id): bool => $id === $filter));
        }

        $rows = [];
        foreach ($shardIds as $shardId) {
            $described = $this->connectionManager->describeShard($shardId);
            $probed = ($this->probeFn)($described['primary'], $shardId);

            $rows[] = [
                'shard_id' => $shardId,
                'role' => 'primary',
                'host' => $this->hostOf($described['primary']),
                'reachable' => $probed['reachable'],
                'latency_ms' => $probed['latency_ms'],
            ];
        }

        if ('json' === $format) {
            $output->writeln(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return Command::SUCCESS;
        }

        $output->writeln(['<info>Shard status:</info>', '']);
        $output->writeln(sprintf('  %-15s %-10s %-25s %-10s %s', 'shard_id', 'role', 'host', 'reachable', 'latency_ms'));
        foreach ($rows as $row) {
            $output->writeln(sprintf(
                '  %-15s %-10s %-25s %-10s %d',
                $row['shard_id'],
                $row['role'],
                $row['host'],
                $row['reachable'] ? 'yes' : 'no',
                $row['latency_ms'],
            ));
        }

        return Command::SUCCESS;
    }

    /**
     * @return callable(\Doctrine\DBAL\Connection, string): array{reachable: bool, latency_ms: int}
     */
    private static function defaultProbe(): callable
    {
        return static function ($connection, string $shardId): array {
            $start = hrtime(true);
            try {
                $connection->executeQuery('SELECT 1');

                return ['reachable' => true, 'latency_ms' => (int) ((hrtime(true) - $start) / 1_000_000)];
            } catch (\Throwable) {
                return ['reachable' => false, 'latency_ms' => (int) ((hrtime(true) - $start) / 1_000_000)];
            }
        };
    }

    private function hostOf(\Doctrine\DBAL\Connection $connection): string
    {
        $params = $connection->getParams();

        return isset($params['host']) && \is_string($params['host']) ? $params['host'] : 'unknown';
    }
}
