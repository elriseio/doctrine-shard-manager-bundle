<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Db;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use RuntimeException;

trait RequiresDatabase
{
    private ?Connection $databaseConnection = null;

    abstract protected function platformKey(): string;

    #[Before]
    protected function loadFixture(): void
    {
        $dsn = $this->fixtureDsn();

        if ('' === $dsn) {
            $this->markTestSkipped('SHARD_TEST_DSN is not set');
        }

        $fixturePath = $this->fixturePath();
        $sql = file_get_contents($fixturePath);

        if (false === $sql) {
            throw new RuntimeException(sprintf('Unable to read database fixture: %s', $fixturePath));
        }

        $connectionParams = (new DsnParser([
            'mysql' => 'pdo_mysql',
            'mariadb' => 'pdo_mysql',
            'postgres' => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql',
            'pgsql' => 'pdo_pgsql',
        ]))->parse($dsn);
        $this->databaseConnection = DriverManager::getConnection($connectionParams);
        $this->executeStatements($sql);
    }

    #[After]
    protected function unloadFixture(): void
    {
        $connection = $this->databaseConnection;

        if (null === $connection) {
            return;
        }

        $this->executeStatements(
            'DROP TABLE IF EXISTS bench_events;'
            . 'DROP TABLE IF EXISTS bench_orders;'
            . 'DROP TABLE IF EXISTS bench_shard_routing;'
            . 'DROP TABLE IF EXISTS bench_users;',
        );
        $connection->close();
        $this->databaseConnection = null;
    }

    protected function databaseConnection(): Connection
    {
        if (null === $this->databaseConnection) {
            throw new RuntimeException('Database fixture is not loaded');
        }

        return $this->databaseConnection;
    }

    private function fixtureDsn(): string
    {
        $dsn = $_SERVER['SHARD_TEST_DSN'] ?? $_ENV['SHARD_TEST_DSN'] ?? getenv('SHARD_TEST_DSN');

        return is_string($dsn) ? trim($dsn) : '';
    }

    private function fixturePath(): string
    {
        $platformKey = $this->platformKey();

        if (1 !== preg_match('/^[a-z0-9]+$/', $platformKey)) {
            throw new RuntimeException(sprintf('Invalid database platform key: %s', $platformKey));
        }

        $fixturePath = __DIR__ . '/../_db/' . $platformKey . '_test_data_types.sql';

        if (!is_file($fixturePath)) {
            throw new RuntimeException(sprintf('Database fixture does not exist: %s', $fixturePath));
        }

        return $fixturePath;
    }

    private function executeStatements(string $sql): void
    {
        $statements = preg_split('/;\s*/', trim($sql));

        if (false === $statements) {
            throw new RuntimeException('Unable to parse database fixture');
        }

        foreach ($statements as $statement) {
            if ('' !== trim($statement)) {
                $this->databaseConnection()->executeStatement($statement);
            }
        }
    }
}
