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
use Throwable;

#[AsCommand(
    name: 'shard:add',
    description: 'Добавляет новый шард и инициализирует его схему',
)]
class AddShardCommand extends Command
{
    public function __construct(
        private readonly array $entityManagers = [], // id => EM
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('shard', InputArgument::REQUIRED, 'ID шарда (например, shard_3)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $shardId = $input->getArgument('shard');

        // 🛡 Защита: нет ни одного шарда
        if (empty($this->entityManagers)) {
            $output->writeln('<comment>Список entity manager-ов пуст. Невозможно добавить шард.</comment>');

            return Command::SUCCESS; // или Command::FAILURE — по ситуации
        }

        // 🛡 Проверка: шард есть?
        if (!isset($this->entityManagers[$shardId])) {
            $available = implode(', ', array_keys($this->entityManagers));
            $output->writeln("<error>Шард '$shardId' не найден. Доступные: [$available]</error>");

            return Command::FAILURE;
        }

        /** @var EntityManagerInterface $em */
        $em = $this->entityManagers[$shardId];
        $connection = $em->getConnection();

        if (!$connection instanceof Connection) {
            $output->writeln("<error>Подключение для '$shardId' не является Doctrine\DBAL\Connection.</error>");

            return Command::FAILURE;
        }

        try {
            $output->writeln("⏳ Подключение к '$shardId'...");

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
                $output->writeln("<comment>Нет шардируемых сущностей для '$shardId'.</comment>");

                return Command::SUCCESS;
            }

            $output->writeln('📐 Применяем схему для шардируемых сущностей...');
            $tool->updateSchema($filteredMetadata, true);
            $output->writeln("✅ Шард '$shardId' инициализирован с нужными таблицами.");

            return Command::SUCCESS;
        } catch (Throwable $e) {
            $output->writeln("<error>Ошибка: {$e->getMessage()}</error>");

            return Command::FAILURE;
        }
    }
}
