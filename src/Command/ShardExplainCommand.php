<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Command;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'shard:explain',
    description: 'Explains the shard routing for a given key (and optional entity FQCN).',
)]
class ShardExplainCommand extends Command
{
    public function __construct(
        private readonly ShardResolverInterface $resolver,
        private readonly array $shardingConfigs = [],
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('key', InputArgument::REQUIRED, 'Sharding key value (or composite key identifier)')
            ->addOption('entity', null, InputOption::VALUE_REQUIRED, 'FQCN of the sharded entity', null);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $key = $input->getArgument('key');
        $entityClass = $input->getOption('entity');

        if (null === $entityClass) {
            $output->writeln('<error>--entity=<FQCN> is required to explain a shard route.</error>');

            return Command::FAILURE;
        }

        if (!isset($this->shardingConfigs[$entityClass])) {
            if (!class_exists($entityClass)) {
                $output->writeln(sprintf("<error>Unknown entity class '%s'.</error>", $entityClass));

                return Command::FAILURE;
            }

            $reflection = new \ReflectionClass($entityClass);
            $attrs = $reflection->getAttributes(Sharding::class);
            if ([] === $attrs) {
                $output->writeln(sprintf("<error>Entity '%s' has no #[Sharding] attribute.</error>", $entityClass));

                return Command::FAILURE;
            }
        }

        $strategy = $this->shardingConfigs[$entityClass]['strategy'] ?? 'hash';
        $shardId = $this->resolver->resolveShardIdFromId($key, $entityClass);
        $cacheHitEstimate = 'n/a';

        $output->writeln(json_encode([
            'shard_id' => $shardId,
            'strategy' => $strategy,
            'cache_hit_estimate' => $cacheHitEstimate,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return Command::SUCCESS;
    }
}
