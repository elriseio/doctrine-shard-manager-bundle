<?php

declare(strict_types=1);

/**
 * Wave IT / DE-009 — vendor-aware seed driver.
 *
 * Usage:
 *   php itests/bin/seed.php --vendor=mysql --table=users --dsn='mysql://root:itests@127.0.0.1:33061/itests' --rows=1000 [--chunk=1000] [--user-id-start=1]
 *   php itests/bin/seed.php --vendor=pg --table=orders --dsn='pgsql://itests:itests@127.0.0.1:54321/itests' --rows=500 --user-id-start=1
 *
 * Streams NDJSON from itests/fixtures/factory.php and bulk-inserts via Doctrine
 * DBAL with the same column shape on both vendors. Postgres uses BIGSERIAL
 * primary keys, so the driver reads back the inserted ids to thread them into
 * the next round of children when needed.
 *
 * The seed.sh wrapper invokes this driver per (vendor, table) tuple.
 */

require_once __DIR__.'/../fixtures/factory.php';
require_once __DIR__.'/../runner/dbal_dsn_helper.php';
require_once __DIR__.'/../../vendor/autoload.php';

use Doctrine\DBAL\DriverManager;
use Elrise\Bundle\DoctrineShardManager\Itests\Fixtures\Factory;

$opts = getopt('', ['vendor::', 'table::', 'dsn::', 'rows::', 'chunk::', 'user-id-start::', 'order-id-start::']);
$vendor = (string) ($opts['vendor'] ?? '');
$table = (string) ($opts['table'] ?? '');
$dsn = (string) ($opts['dsn'] ?? '');
$rows = (int) ($opts['rows'] ?? 0);
$chunk = (int) ($opts['chunk'] ?? 1000);
$userIdStart = (int) ($opts['user-id-start'] ?? 1);
$orderIdStart = (int) ($opts['order-id-start'] ?? 1);

if (!in_array($vendor, ['mysql', 'pg'], true)) {
    fwrite(STDERR, "invalid --vendor; expected 'mysql' or 'pg'\n");
    exit(2);
}

if (!in_array($table, ['users', 'orders', 'events'], true)) {
    fwrite(STDERR, "invalid --table; expected 'users', 'orders' or 'events'\n");
    exit(2);
}

if ('' === $dsn) {
    fwrite(STDERR, "--dsn is required\n");
    exit(2);
}

if ($rows <= 0) {
    fwrite(STDERR, "--rows must be > 0\n");
    exit(2);
}

$chunk = max(1, $chunk);

try {
    $conn = DriverManager::getConnection(\Elrise\Bundle\DoctrineShardManager\Itests\Runner\parse_itest_dsn($dsn));
} catch (Throwable $e) {
    fwrite(STDERR, json_encode([
        'scenario' => 'seed',
        'vendor' => $vendor,
        'table' => $table,
        'error' => $e->getMessage(),
    ])."\n");
    exit(1);
}

$startedAt = hrtime(true);

fwrite(STDERR, '##CHUNK_BOUNDARY## '.hrtime(true)."\n");

$offset = 0;
$inserted = 0;
while ($offset < $rows) {
    $batch = min($chunk, $rows - $offset);

    $rowsBuffer = match ($table) {
        'users' => array_map(static fn (int $i) => Factory::userRow($offset + $i), range(0, $batch - 1)),
        'orders' => array_map(static fn (int $i) => Factory::orderRow($userIdStart + $offset + $i, $offset + $i), range(0, $batch - 1)),
        'events' => array_map(static fn (int $i) => Factory::eventRow($orderIdStart + $offset + $i, $offset + $i), range(0, $batch - 1)),
    };

    $conn->transactional(static function ($conn) use ($table, $rowsBuffer): void {
        foreach ($rowsBuffer as $row) {
            $conn->insert('bench_itests_'.$table, $row);
        }
    });

    $inserted += $batch;
    $offset += $batch;

    fwrite(STDERR, '##CHUNK_BOUNDARY## '.hrtime(true)."\n");
}

$durationS = (hrtime(true) - $startedAt) / 1e9;
$opsPerSec = $durationS > 0 ? (int) ($inserted / $durationS) : 0;

echo json_encode([
    'scenario' => 'seed',
    'vendor' => $vendor,
    'table' => $table,
    'rows' => $inserted,
    'duration_s' => round($durationS, 4),
    'ops_per_sec' => $opsPerSec,
    'errors' => 0,
], JSON_THROW_ON_ERROR)."\n";

exit(0);
