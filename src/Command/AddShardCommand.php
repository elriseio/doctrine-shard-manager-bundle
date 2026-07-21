<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Command;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'shard:add',
    description: 'Adds a new shard and initializes its schema',
)]
class AddShardCommand extends Command
{
    public function __construct(
        private readonly array $entityManagers = [],
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('shard', InputArgument::REQUIRED, 'Shard ID (e.g., shard_3)');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $shardId = $input->getArgument('shard');

        if (empty($this->entityManagers)) {
            $output->writeln('<comment>The list of entity managers is empty. Unable to add shard.</comment>');

            return Command::SUCCESS;
        }

        if (!isset($this->entityManagers[$shardId])) {
            $available = implode(', ', array_keys($this->entityManagers));
            $output->writeln("<error>Shard '$shardId' not found. Available: [$available]</error>");

            return Command::FAILURE;
        }

        /** @var EntityManagerInterface $em */
        $em = $this->entityManagers[$shardId];
        $connection = $em->getConnection();

        if (!$connection instanceof Connection) {
            $output->writeln("<error>Connection for '$shardId' is not a Doctrine\\DBAL\\Connection.</error>");

            return Command::FAILURE;
        }

        try {
            $output->writeln("⏳ Connecting to '$shardId'...");

            $tool = new SchemaTool($em);
            $allMetadata = $em->getMetadataFactory()->getAllMetadata();

            $filteredMetadata = [];

            foreach ($allMetadata as $meta) {
                $refl = $meta->getReflectionClass();
                $attributes = $refl->getAttributes(Sharding::class);

                if (!empty($attributes)) {
                    $filteredMetadata[] = $meta;
                }
            }

            if (empty($filteredMetadata)) {
                $output->writeln("<comment>No sharded entities for '$shardId'.</comment>");

                return Command::SUCCESS;
            }

            $output->writeln('📐 Applying schema for sharded entities...');
            $tool->updateSchema($filteredMetadata, true);
            $output->writeln("✅ Shard '$shardId' initialized with required tables.");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln("<error>Error: {$e->getMessage()}</error>");

            return Command::FAILURE;
        }
    }
}
