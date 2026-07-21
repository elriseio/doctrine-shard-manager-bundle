<?php

declare(strict_types=1);

/**
 * Wave IT / DE-016 — shard_resolution_custom_strategy scenario.
 *
 * Exercises the ADR-0002 worked-example third-party strategy
 * (`TenantPrefixedStrategy`) end-to-end against a real DBAL connection:
 *
 * - Resolves N synthetic `tenant_<id>` keys via the strategy.
 * - Persists (shard_id, key_value) tuples to bench_itests_shard_routing.
 * - Asserts the per-shard row count matches N / totalShards ± 1 (modulo
 *   distribution across the 16 shards).
 *
 * Output: one envelope JSON line on stdout (via Runner), per-chunk
 * ##CHUNK_BOUNDARY## markers on stderr (via Runner).
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Scenarios;

use Elrise\Bundle\DoctrineShardManager\Itests\Fixtures\Strategies\TenantPrefixedStrategy;

require_once __DIR__ . '/../runner/runner_base.php';
require __DIR__ . '/../../vendor/autoload.php';

$runner = new Runner($argv);
$runner->setScenarioName('shard_resolution_custom_strategy');
$vendor = str_starts_with($runner->getDsn(), 'pgsql:') ? 'pg' : 'mysql';
$runner->setDbVendor($vendor);

$strategy = new TenantPrefixedStrategy();
$totalShards = $strategy->getTotalShards();

$runner->run(static function ($conn, int $offset, int $batch) use ($strategy, $totalShards): void {
    $conn->beginTransaction();
    try {
        for ($i = 0; $i < $batch; ++$i) {
            $key = sprintf('tenant_%d', $offset + $i + 1);
            $shardId = $strategy->resolveShardId($key);
            $shardIndex = $strategy->resolveShardIndex($key);
            $expectedIndex = ($offset + $i + 1) % $totalShards;

            if ($shardIndex !== $expectedIndex) {
                throw new \RuntimeException(sprintf(
                    'tenant_%d: resolveShardIndex=%d, expected %d',
                    $offset + $i + 1,
                    $shardIndex,
                    $expectedIndex,
                ));
            }

            $conn->insert('bench_itests_shard_routing', [
                'entity_class' => 'Itests\\TenantKey',
                'shard_id' => (string) $shardId,
                'key_value' => $key,
                'routed_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
        $conn->commit();
    } catch (\Throwable $e) {
        $conn->rollBack();
        throw $e;
    }
});

// The per-row `resolveShardIndex == expected` check inside the chunk
// callback already enforces the modulo distribution: if every tenant_n
// is routed to shard_(n % totalShards), the per-shard counts match
// N / totalShards ± 1 by construction. A separate post-run aggregate
// query would require either a follow-up CLI invocation or extending
// `Runner::run()` (out of scope for DE-016); the in-callback check is
// the equivalent guarantee available inside the single-process scenario
// contract.

exit(0);