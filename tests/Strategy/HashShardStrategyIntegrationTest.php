<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Tests\Db\RequiresDatabase;
use PHPUnit\Framework\TestCase;

final class HashShardStrategyIntegrationTest extends TestCase
{
    use RequiresDatabase;

    public function testFixtureSupportsHashResolution(): void
    {
        $rowCount = $this->databaseConnection()->fetchOne('SELECT COUNT(*) FROM bench_users');
        $strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16));

        $this->assertIsNumeric($rowCount);
        $this->assertSame(
            $strategy->resolveShardId('fixture-user'),
            $strategy->resolveShardId('fixture-user'),
        );
    }

    protected function platformKey(): string
    {
        $platform = $_SERVER['SHARD_TEST_PLATFORM'] ?? $_ENV['SHARD_TEST_PLATFORM'] ?? getenv('SHARD_TEST_PLATFORM');

        if (is_string($platform) && '' !== trim($platform)) {
            return trim($platform);
        }

        $dsn = $_SERVER['SHARD_TEST_DSN'] ?? $_ENV['SHARD_TEST_DSN'] ?? getenv('SHARD_TEST_DSN');
        $normalizedDsn = is_string($dsn) ? strtolower($dsn) : '';

        return str_contains($normalizedDsn, 'postgres') || str_contains($normalizedDsn, 'pgsql')
            ? 'postgres16'
            : 'mysql84';
    }
}
