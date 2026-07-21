<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use DateTimeImmutable;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\RangeShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Tests\Db\RequiresDatabase;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RangeShardStrategyIntegrationTest extends TestCase
{
    use RequiresDatabase;

    public function testResolveShardIdReturnsExpectedRangeForDatetime(): void
    {
        $strategy = $this->createStrategy();

        $this->assertSame('shard_1', $strategy->resolveShardId(new DateTimeImmutable('2025-06-15T12:00:00+00:00')));
    }

    public function testResolveShardIdThrowsWhenDatetimeIsOutsideRanges(): void
    {
        $strategy = $this->createStrategy();

        $this->expectException(RuntimeException::class);
        $strategy->resolveShardId(new DateTimeImmutable('2026-01-01T00:00:00+00:00'));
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

    private function createStrategy(): RangeShardStrategy
    {
        return new RangeShardStrategy(new RangeShardConfig([
            [
                'min' => '2024-01-01T00:00:00+00:00',
                'max' => '2024-12-31T23:59:59+00:00',
                'shard' => 'shard_0',
            ],
            [
                'min' => '2025-01-01T00:00:00+00:00',
                'max' => '2025-12-31T23:59:59+00:00',
                'shard' => 'shard_1',
            ],
        ]));
    }
}
