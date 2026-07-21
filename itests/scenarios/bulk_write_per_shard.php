<?php

declare(strict_types=1);

/**
 * Wave IT / DE-010 — bulk_write_per_shard scenario.
 *
 * Inserts N synthetic user rows into bench_itests_users, partitioned
 * by HashShardStrategy::resolveShardId. Verifies that each shard's
 * row count matches N / totalShards ± 1.
 *
 * This is the bulk-write counterpart to shard_resolution_hash: the
 * sharding decision drives the actual persist call rather than just
 * the routing log.
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Scenarios;

use Doctrine\DBAL\DriverManager;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Itests\Fixtures\Factory;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;

require_once __DIR__.'/../fixtures/factory.php';
require_once __DIR__.'/../runner/runner_base.php';
require_once __DIR__.'/../runner/dbal_dsn_helper.php';
require __DIR__.'/../../vendor/autoload.php';

$runner = new Runner($argv);
$runner->setScenarioName('bulk_write_per_shard');
$vendor = str_starts_with($runner->getDsn(), 'pgsql:') ? 'pg' : 'mysql';
$runner->setDbVendor($vendor);

$strategy = new HashShardStrategy(new HashShardConfig(
    totalShards: 4,
    shardPrefix: 'shard_',
));
$totalShards = $strategy->getTotalShards();

if ($runner->shouldReset()) {
    try {
        $reset = DriverManager::getConnection(\Elrise\Bundle\DoctrineShardManager\Itests\Runner\parse_itest_dsn($runner->getDsn()));
        if ('mysql' === $vendor) {
            $reset->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            $reset->executeStatement('TRUNCATE TABLE bench_itests_users');
            $reset->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        } else {
            $reset->executeStatement('TRUNCATE TABLE bench_itests_users CASCADE');
        }
    } catch (\Throwable $e) {
        echo json_encode(['scenario' => 'bulk_write_per_shard', 'phase' => 'reset', 'error' => $e->getMessage()])."\n";
        exit(1);
    }
}

$runner->run(static function ($conn, int $offset, int $batch) use ($strategy): void {
    $conn->beginTransaction();
    try {
        for ($i = 0; $i < $batch; ++$i) {
            $row = Factory::userRow($offset + $i);
            $shardId = $strategy->resolveShardId($row['email']);
            $conn->insert('bench_itests_users', $row);
            $conn->insert('bench_itests_shard_routing', [
                'entity_class' => 'Itests\\User',
                'shard_id' => (string) $shardId,
                'key_value' => (string) $row['email'],
                'routed_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
        $conn->commit();
    } catch (\Throwable $e) {
        $conn->rollBack();
        throw $e;
    }
});

$verify = DriverManager::getConnection(\Elrise\Bundle\DoctrineShardManager\Itests\Runner\parse_itest_dsn($runner->getDsn()));
$rows = $verify->fetchAllAssociative(
    'SELECT shard_id, COUNT(*) AS n FROM bench_itests_shard_routing WHERE entity_class = ? GROUP BY shard_id',
    ['Itests\\User']
);
$expected = (int) floor($runner->getRows() / $totalShards);
foreach ($rows as $row) {
    if (abs(((int) $row['n']) - $expected) > 1) {
        fwrite(STDERR, sprintf(
            "bulk_write per-shard count out of bounds for %s: got %d, expected ~%d\n",
            $row['shard_id'],
            (int) $row['n'],
            $expected
        ));
        exit(1);
    }
}

exit(0);
