<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Db;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

trait RequiresDatabase
{
    /**
     * Default isolated namespace for PHPUnit fixtures.
     *
     * The integration suite and the itests/ scenarios historically shared the
     * same database/schema, which caused vendor-specific DDL collisions on
     * index, unique, and foreign-key names (uq_users_email, fk_orders_user,
     * idx_events_order, etc.). Pinning fixtures to a dedicated 'phpunit'
     * namespace keeps both suites runnable against the same compose stack
     * without touching the itests/ tables.
     */
    private const DEFAULT_FIXTURE_NAMESPACE = 'phpunit';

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
            throw new \RuntimeException(sprintf('Unable to read database fixture: %s', $fixturePath));
        }

        $baseParams = (new DsnParser([
            'mysql' => 'pdo_mysql',
            'mariadb' => 'pdo_mysql',
            'postgres' => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql',
            'pgsql' => 'pdo_pgsql',
        ]))->parse($dsn);

        $namespace = $this->resolveFixtureNamespace();
        $isolatedParams = $this->applyFixtureNamespace($baseParams);
        $this->databaseConnection = DriverManager::getConnection($isolatedParams);

        if ('pdo_pgsql' === ($isolatedParams['driver'] ?? '')) {
            $this->databaseConnection->executeStatement(sprintf('SET search_path TO "%s", public', str_replace('"', '""', $namespace)));
        }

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
            .'DROP TABLE IF EXISTS bench_orders;'
            .'DROP TABLE IF EXISTS bench_shard_routing;'
            .'DROP TABLE IF EXISTS bench_users;',
        );
        $connection->close();
        $this->databaseConnection = null;
    }

    protected function databaseConnection(): Connection
    {
        if (null === $this->databaseConnection) {
            throw new \RuntimeException('Database fixture is not loaded');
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
            throw new \RuntimeException(sprintf('Invalid database platform key: %s', $platformKey));
        }

        $fixturePath = __DIR__.'/../_db/'.$platformKey.'_test_data_types.sql';

        if (!is_file($fixturePath)) {
            throw new \RuntimeException(sprintf('Database fixture does not exist: %s', $fixturePath));
        }

        return $fixturePath;
    }

    /**
     * Vendor-aware namespace isolation.
     *
     * MySQL namespaces live at the database level: connect without dbname,
     * CREATE DATABASE IF NOT EXISTS phpunit, reconnect with dbname=phpunit.
     * PostgreSQL namespaces live at the schema level: CREATE SCHEMA IF NOT
     * EXISTS phpunit inside the existing database, then set search_path so
     * unqualified table references resolve inside the schema.
     *
     * Override with SHARD_FIXTURE_NAMESPACE env var (lowercase identifier,
     * up to 63 chars); the override must be explicit and validated.
     */
    /**
     * @param array<string, mixed> $baseParams DSN-derived DBAL parameters (output of DsnParser::parse()).
     *                                         Expected keys: 'driver' ('pdo_mysql' | 'pdo_pgsql'),
     *                                         'host', 'port', 'user', 'password', optional 'dbname'.
     * @return array<string, mixed> Same shape as input, with vendor-specific namespace keys
     *                              rewritten: 'dbname' for MySQL/MariaDB, 'search_path' for PostgreSQL.
     */
    private function applyFixtureNamespace(array $baseParams): array
    {
        $namespace = $this->resolveFixtureNamespace();
        $driver = (string) ($baseParams['driver'] ?? '');

        if ('pdo_mysql' === $driver) {
            $bootstrapParams = $baseParams;
            unset($bootstrapParams['dbname']);

            $bootstrap = DriverManager::getConnection($bootstrapParams);
            $bootstrap->executeStatement(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s`',
                str_replace('`', '``', $namespace),
            ));
            $bootstrap->close();

            $baseParams['dbname'] = $namespace;

            return $baseParams;
        }

        if ('pdo_pgsql' === $driver) {
            $bootstrap = DriverManager::getConnection($baseParams);
            $bootstrap->executeStatement(sprintf(
                'CREATE SCHEMA IF NOT EXISTS "%s"',
                str_replace('"', '""', $namespace),
            ));
            $bootstrap->close();

            $baseParams['search_path'] = $namespace.',public';

            return $baseParams;
        }

        throw new \RuntimeException(sprintf(
            'Unsupported driver for fixture namespace isolation: %s',
            $driver,
        ));
    }

    private function resolveFixtureNamespace(): string
    {
        $override = $_SERVER['SHARD_FIXTURE_NAMESPACE'] ?? $_ENV['SHARD_FIXTURE_NAMESPACE'] ?? getenv('SHARD_FIXTURE_NAMESPACE');

        if (is_string($override) && '' !== trim($override)) {
            $candidate = trim($override);

            if (1 !== preg_match('/^[a-z][a-z0-9_]{0,62}$/', $candidate)) {
                throw new \RuntimeException(sprintf(
                    'SHARD_FIXTURE_NAMESPACE must match /^[a-z][a-z0-9_]{0,62}$/, got: %s',
                    $candidate,
                ));
            }

            return $candidate;
        }

        return self::DEFAULT_FIXTURE_NAMESPACE;
    }

    private function executeStatements(string $sql): void
    {
        $statements = preg_split('/;\s*/', trim($sql));

        if (false === $statements) {
            throw new \RuntimeException('Unable to parse database fixture');
        }

        foreach ($statements as $statement) {
            if ('' !== trim($statement)) {
                $this->databaseConnection()->executeStatement($statement);
            }
        }
    }
}
