<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Strategy;

use Elrise\Bundle\DoctrineShardManager\Itests\Fixtures\Strategies\TenantPrefixedStrategy;
use PHPUnit\Framework\TestCase;

/**
 * Mock-based contract tests for the ADR-0002 worked-example third-party strategy.
 *
 * Verifies the extension contract (`docs/adr/0002-shard-strategy-extensibility.md`)
 * through three obligations:
 *
 * - Non-`tenant_<id>` keys are rejected with `\InvalidArgumentException`.
 * - `tenant_1` through `tenant_16` cover every one of the 16 shards modulo.
 * - The same `tenant_<id>` resolves to the same shard id across repeated calls.
 */
class TenantPrefixedStrategyTest extends TestCase
{
    public function testTenantPrefixedStrategyRejectsNonTenantKey(): void
    {
        $strategy = new TenantPrefixedStrategy();

        $this->expectException(\InvalidArgumentException::class);
        $strategy->resolveShardId('user_42');
    }

    public function testTenantPrefixedStrategyRoutesByModulo(): void
    {
        $strategy = new TenantPrefixedStrategy();
        $covered = [];

        for ($tenantId = 1; $tenantId <= 16; ++$tenantId) {
            $key = sprintf('tenant_%d', $tenantId);
            $shardId = $strategy->resolveShardId($key);

            $this->assertMatchesRegularExpression(
                '/^shard_[0-9]+$/',
                (string) $shardId,
                sprintf('tenant_%d should resolve to a shard_<n> id', $tenantId),
            );

            $covered[(string) $shardId] = true;
        }

        $this->assertCount(
            16,
            $covered,
            'tenant_1..tenant_16 must cover all 16 shards (modulo distribution)',
        );

        for ($i = 0; $i < 16; ++$i) {
            $this->assertArrayHasKey(
                sprintf('shard_%d', $i),
                $covered,
                sprintf('shard_%d must appear among tenant_1..tenant_16 resolutions', $i),
            );
        }
    }

    public function testDeterminismAcrossCalls(): void
    {
        $strategy = new TenantPrefixedStrategy();

        $first = [];
        for ($tenantId = 1; $tenantId <= 100; ++$tenantId) {
            $key = sprintf('tenant_%d', $tenantId);
            $first[$key] = $strategy->resolveShardId($key);
        }

        for ($tenantId = 1; $tenantId <= 100; ++$tenantId) {
            $key = sprintf('tenant_%d', $tenantId);
            $this->assertSame(
                $first[$key],
                $strategy->resolveShardId($key),
                sprintf('tenant_%d must resolve to the same shard id across invocations', $tenantId),
            );
        }
    }
}
