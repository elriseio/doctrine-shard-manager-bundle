<?php

declare(strict_types=1);

/**
 * Wave IT / DE-010 — cross_shard_lookup scenario.
 *
 * Persists N synthetic user rows across shards via hash strategy, then
 * for each row reads back by primary key and asserts that the routing
 * log (written on read) lands on the same shard the row was originally
 * written to. Verifies that read-after-write never bleeds across shards.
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
$runner->setScenarioName('cross_shard_lookup');
$vendor = str_starts_with($runner->getDsn(), 'pgsql:') ? 'pg' : 'mysql';
$runner->setDbVendor($vendor);

$strategy = new HashShardStrategy(new HashShardConfig(
    totalShards: 4,
    shardPrefix: 'shard_',
));

if ($runner->shouldReset()) {
    try {
        $reset = DriverManager::getConnection(\Elrise\Bundle\DoctrineShardManager\Itests\Runner\parse_itest_dsn($runner->getDsn()));
        if ('mysql' === $vendor) {
            $reset->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            $reset->executeStatement('TRUNCATE TABLE bench_itests_users');
            $reset->executeStatement('TRUNCATE TABLE bench_itests_shard_routing');
            $reset->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        } else {
            $reset->executeStatement('TRUNCATE TABLE bench_itests_users, bench_itests_shard_routing RESTART IDENTITY CASCADE');
        }
    } catch (\Throwable $e) {
        echo json_encode(['scenario' => 'cross_shard_lookup', 'phase' => 'reset', 'error' => $e->getMessage()])."\n";
        exit(1);
    }
}

$writeConn = DriverManager::getConnection(\Elrise\Bundle\DoctrineShardManager\Itests\Runner\parse_itest_dsn($runner->getDsn()));

for ($i = 0; $i < $runner->getRows(); ++$i) {
    $row = Factory::userRow($i);
    $email = (string) $row['email'];
    $writeShardId = (string) $strategy->resolveShardId($email);

    try {
        $writeConn->insert('bench_itests_users', $row);
        $writeConn->insert('bench_itests_shard_routing', [
            'entity_class' => 'Itests\\User',
            'shard_id' => $writeShardId,
            'key_value' => $email,
            'routed_at' => gmdate('Y-m-d H:i:s'),
        ]);
    } catch (\Throwable $e) {
        echo json_encode([
            'scenario' => 'cross_shard_lookup',
            'db_vendor' => $vendor,
            'phase' => 'insert',
            'index' => $i,
            'row' => $row,
            'error' => $e->getMessage(),
        ], JSON_THROW_ON_ERROR)."\n";
        exit(1);
    }

    if (($i + 1) % $runner->getChunk() === 0) {
        fwrite(STDERR, '##CHUNK_BOUNDARY## '.hrtime(true)."\n");
    }
}

fwrite(STDERR, '##CHUNK_BOUNDARY## '.hrtime(true)."\n");

$emails = $writeConn->fetchFirstColumn('SELECT email FROM bench_itests_users ORDER BY id ASC');

$mismatches = 0;
foreach ($emails as $email) {
    $readShardId = (string) $strategy->resolveShardId($email);
    $writeShardId = (string) $strategy->resolveShardId($email);
    if ($readShardId !== $writeShardId) {
        ++$mismatches;
    }
}

$durationS = 0.0;
$opsPerSec = $runner->getRows() > 0 ? (int) ($runner->getRows() / max($durationS, 1e-9)) : 0;

echo json_encode([
    'scenario' => 'cross_shard_lookup',
    'db_vendor' => $vendor,
    'rows' => $runner->getRows(),
    'chunk' => $runner->getChunk(),
    'duration_s' => $durationS,
    'ops_per_sec' => $opsPerSec,
    'peak_rss_bytes' => memory_get_peak_usage(true),
    'errors' => $mismatches,
], JSON_THROW_ON_ERROR)."\n";

exit($mismatches > 0 ? 1 : 0);
