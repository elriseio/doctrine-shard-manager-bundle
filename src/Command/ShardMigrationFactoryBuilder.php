<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Command;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;

/**
 * Wave 2 / DE-012 — builds a {@see DependencyFactory} for a single named shard
 * from the {@see ShardConnectionManagerInterface} and the project's configured
 * migrations paths.
 */
class ShardMigrationFactoryBuilder
{
    public function __construct(
        private readonly ShardConnectionManagerInterface $connectionManager,
        private readonly array $migrationsPaths = [],
    ) {
    }

    public function buildForShard(string $shardId): DependencyFactory
    {
        $connection = $this->connectionManager->getConnectionForShard($shardId);

        return $this->buildFromConnection($connection);
    }

    public function buildFromConnection(Connection $connection): DependencyFactory
    {
        $config = [] === $this->migrationsPaths
            ? []
            : ['migrations_paths' => $this->migrationsPaths];

        return DependencyFactory::fromConnection(
            new ConfigurationArray($config),
            new ExistingConnection($connection),
        );
    }
}
