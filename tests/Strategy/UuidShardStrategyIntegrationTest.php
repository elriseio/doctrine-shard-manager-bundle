<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\UuidShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Tests\Db\RequiresDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UuidShardStrategyIntegrationTest extends TestCase
{
    use RequiresDatabase;

    public function testGeneratedUuidRoundTripsToTheSameShard(): void
    {
        $strategy = new UuidShardStrategy(new UuidShardConfig(totalShards: 16));
        $uuid = $strategy->generateUuidWithShard(7);

        $this->assertSame('shard_7', $strategy->resolveShardId($uuid));
    }

    public function testResolveShardIdThrowsForMalformedUuid(): void
    {
        $strategy = new UuidShardStrategy(new UuidShardConfig(totalShards: 16));

        $this->expectException(InvalidArgumentException::class);
        $strategy->resolveShardId('not-a-uuid');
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
