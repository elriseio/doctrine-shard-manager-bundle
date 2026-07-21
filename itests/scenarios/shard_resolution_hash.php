<?php

declare(strict_types=1);

/**
 * Wave IT / DE-010 — shard_resolution_hash scenario.
 *
 * Resolves N synthetic user keys via HashShardStrategy::resolveShardId,
 * persists (shard_id, key_value) tuples to bench_itests_shard_routing,
 * asserts the per-shard distribution matches the expected modulo split
 * within a one-row tolerance, and emits the canonical one-line JSON
 * result on stdout.
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Scenarios;

use Doctrine\DBAL\DriverManager;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;

require_once __DIR__.'/../fixtures/factory.php';
require_once __DIR__.'/../runner/runner_base.php';
require_once __DIR__.'/../runner/dbal_dsn_helper.php';
require __DIR__.'/../../vendor/autoload.php';

$runner = new Runner($argv);
$runner->setScenarioName('shard_resolution_hash');
$vendor = str_starts_with($runner->getDsn(), 'pgsql:') ? 'pg' : 'mysql';
$runner->setDbVendor($vendor);

$strategy = new HashShardStrategy(new HashShardConfig(
    totalShards: 4,
    shardPrefix: 'shard_',
));
$totalShards = $strategy->getTotalShards();

$runner->run(static function ($conn, int $offset, int $batch) use ($strategy): void {
    $conn->beginTransaction();
    try {
        for ($i = 0; $i < $batch; ++$i) {
            $key = sprintf('itests:hash:%010d', $offset + $i);
            $shardId = $strategy->resolveShardId($key);
            $conn->insert('bench_itests_shard_routing', [
                'entity_class' => 'Itests\\User',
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

if ($totalShards > 0) {
    $verify = DriverManager::getConnection(\Elrise\Bundle\DoctrineShardManager\Itests\Runner\parse_itest_dsn($runner->getDsn()));
    $expectedPerShard = (int) floor($runner->getRows() / $totalShards);
    $rows = $verify->fetchAllAssociative(
        'SELECT shard_id, COUNT(*) AS n FROM bench_itests_shard_routing GROUP BY shard_id'
    );
    foreach ($rows as $row) {
        if (abs(((int) $row['n']) - $expectedPerShard) > 1) {
            fwrite(STDERR, sprintf(
                "per-shard count out of bounds for %s: got %d, expected ~%d\n",
                $row['shard_id'],
                (int) $row['n'],
                $expectedPerShard
            ));
            exit(1);
        }
    }
}

exit(0);
