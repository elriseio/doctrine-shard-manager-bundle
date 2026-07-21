<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Command;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'shard:list',
    description: 'Lists the configured shards and their replica counts.',
)]
class ShardListCommand extends Command
{
    public function __construct(
        private readonly ShardConnectionManagerInterface $connectionManager,
        private readonly ShardResolverInterface $resolver,
        private readonly array $shardingConfigs = [],
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: table|json', 'table');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $format = (string) $input->getOption('format');
        $rows = [];

        foreach ($this->connectionManager->listShardIds() as $shardId) {
            $described = $this->connectionManager->describeShard($shardId);
            $strategy = $this->detectStrategy($shardId);
            $totalShards = $this->detectTotalShards($strategy);

            $rows[] = [
                'shard_id' => $shardId,
                'strategy' => $strategy,
                'totalShards' => $totalShards,
                'replica_count' => \count($described['replicas']),
            ];
        }

        if ('json' === $format) {
            $output->writeln(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return Command::SUCCESS;
        }

        $output->writeln(['<info>Configured shards:</info>', '']);
        $output->writeln(sprintf('  %-20s %-15s %-12s %s', 'shard_id', 'strategy', 'totalShards', 'replica_count'));
        foreach ($rows as $row) {
            $output->writeln(sprintf(
                '  %-20s %-15s %-12d %d',
                $row['shard_id'],
                $row['strategy'],
                $row['totalShards'],
                $row['replica_count'],
            ));
        }

        return Command::SUCCESS;
    }

    private function detectStrategy(string $shardId): string
    {
        foreach ($this->shardingConfigs as $class => $conf) {
            $strategy = $conf['strategy'] ?? 'hash';
            if (\is_string($strategy) && '' !== $strategy) {
                return $strategy;
            }
        }

        return 'hash';
    }

    private function detectTotalShards(string $strategy): int
    {
        $config = $this->shardingConfigs[array_key_first($this->shardingConfigs) ?? ''] ?? [];

        return (int) ($config['shardCount'] ?? 1);
    }
}
