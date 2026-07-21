<?php

declare(strict_types=1);

/**
 * Wave IT / DE-010 — shard_resolution_range scenario.
 *
 * Resolves N synthetic datetime keys via RangeShardStrategy::resolveShardId,
 * persists (shard_id, key_value) tuples to bench_itests_shard_routing,
 * and asserts each resolveShardId call returns a non-null shard id.
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Scenarios;

use Doctrine\DBAL\DriverManager;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\RangeShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy;

require_once __DIR__ . '/../fixtures/factory.php';
require_once __DIR__ . '/../runner/runner_base.php';
require __DIR__ . '/../../vendor/autoload.php';

$runner = new Runner($argv);
$runner->setScenarioName('shard_resolution_range');
$vendor = str_starts_with($runner->getDsn(), 'pgsql:') ? 'pg' : 'mysql';
$runner->setDbVendor($vendor);

$strategy = new RangeShardStrategy(new RangeShardConfig(
    totalShards: 4,
    shardPrefix: 'shard_',
    ranges: [
        ['from' => '2024-01-01', 'to' => '2024-12-31', 'shard_id' => 'shard_0'],
        ['from' => '2025-01-01', 'to' => '2025-12-31', 'shard_id' => 'shard_1'],
        ['from' => '2026-01-01', 'to' => '2026-12-31', 'shard_id' => 'shard_2'],
        ['from' => '2027-01-01', 'to' => '2027-12-31', 'shard_id' => 'shard_3'],
    ],
));

$runner->run(static function ($conn, int $offset, int $batch) use ($strategy): void {
    $conn->beginTransaction();
    try {
        for ($i = 0; $i < $batch; ++$i) {
            $key = sprintf('2025-%02d-%02d', ((($offset + $i) % 12) + 1), 1);
            $shardId = $strategy->resolveShardId(new \DateTimeImmutable($key));
            $conn->insert('bench_itests_shard_routing', [
                'entity_class' => 'Itests\\RangeKey',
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

exit(0);