<?php

declare(strict_types=1);

/**
 * Wave IT / DE-010 — shard_resolution_uuid scenario.
 *
 * Generates N UUIDv7 keys via UuidShardStrategy::generateUuidWithShard
 * (round-robin over totalShards), resolves each back via resolveShardId,
 * and persists (shard_id, key_value) tuples to bench_itests_shard_routing.
 * The round-trip is the contract: every generated UUID must resolve to
 * the shard it was generated for.
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Scenarios;

use Doctrine\DBAL\DriverManager;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\UuidShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy;

require_once __DIR__ . '/../fixtures/factory.php';
require_once __DIR__ . '/../runner/runner_base.php';
require __DIR__ . '/../../vendor/autoload.php';

$runner = new Runner($argv);
$runner->setScenarioName('shard_resolution_uuid');
$vendor = str_starts_with($runner->getDsn(), 'pgsql:') ? 'pg' : 'mysql';
$runner->setDbVendor($vendor);

$strategy = new UuidShardStrategy(new UuidShardConfig(
    totalShards: 4,
    shardBits: 4,
    shardPrefix: 'shard_',
));

$totalShards = $strategy->getTotalShards();

$runner->run(static function ($conn, int $offset, int $batch) use ($strategy, $totalShards): void {
    $conn->beginTransaction();
    try {
        for ($i = 0; $i < $batch; ++$i) {
            $idx = ($offset + $i) % $totalShards;
            $uuid = $strategy->generateUuidWithShard($idx);
            $shardId = $strategy->resolveShardId($uuid);

            if ((string) $shardId !== 'shard_' . $idx) {
                throw new \RuntimeException(sprintf(
                    'UUID round-trip mismatch: generated for shard_%d but resolveShardId returned %s',
                    $idx,
                    (string) $shardId
                ));
            }

            $conn->insert('bench_itests_shard_routing', [
                'entity_class' => 'Itests\\UuidEntity',
                'shard_id' => (string) $shardId,
                'key_value' => $uuid,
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