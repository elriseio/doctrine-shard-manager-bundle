<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Itests\Fixtures\Strategies;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Elrise\Bundle\DoctrineShardManager\Strategy\AbstractShardStrategy;

/**
 * Worked-example custom strategy from ADR-0002
 * (`docs/adr/0002-shard-strategy-extensibility.md::Worked example`).
 *
 * Resolves `tenant_<id>` keys to `shard_<n>` ids via modulo distribution
 * across 16 shards. Ships with the itests pipeline so that the third-party
 * extension contract from ADR-0002 has a verified, runnable reference
 * implementation.
 *
 * The class extends `AbstractShardStrategy` (recommended path per ADR-0002)
 * and implements all four `ShardStrategyInterface` methods. `resolveShardId`
 * and `getTotalShards` mirror the ADR-0002 example byte-for-byte;
 * `resolveShardIndex` and `getCacheKey` use the `protected` helpers from
 * `AbstractShardStrategy` so the contract is fully implemented.
 */
final class TenantPrefixedStrategy extends AbstractShardStrategy implements ShardStrategyInterface
{
    public function resolveShardId(mixed $key, array $options = []): ?string
    {
        if (!is_string($key) || !str_starts_with($key, 'tenant_')) {
            throw new \InvalidArgumentException(
                "TenantPrefixedStrategy requires a 'tenant_<id>' key, got: " . var_export($key, true),
            );
        }

        $tenantId = (int) substr($key, 7);
        $totalShards = $this->getTotalShards();

        return sprintf('shard_%d', ($tenantId % $totalShards) + ($options['shardIndexOffset'] ?? 0));
    }

    public function getTotalShards(): int
    {
        return 16;
    }

    public function resolveShardIndex(mixed $key): int
    {
        if (!is_string($key) || !str_starts_with($key, 'tenant_')) {
            throw new \InvalidArgumentException(
                "TenantPrefixedStrategy requires a 'tenant_<id>' key, got: " . var_export($key, true),
            );
        }

        $tenantId = (int) substr($key, 7);

        return $tenantId % $this->getTotalShards();
    }

    public function getCacheKey(mixed $key): string
    {
        return $this->defaultCacheKey($key, 'tenant_shard_');
    }
}
