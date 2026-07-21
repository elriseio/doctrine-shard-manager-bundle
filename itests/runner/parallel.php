<?php

declare(strict_types=1);

/**
 * Wave IT / DE-011 — bounded parallel scenario driver.
 *
 * CLI:
 *   php itests/runner/parallel.php \
 *     --scenario shard_resolution_hash \
 *     --vendor mysql \
 *     --workers 4 \
 *     --rows 1000 \
 *     --chunk 100
 *
 * Forks N scenario processes via proc_open, waits for all to exit,
 * emits one envelope JSON line per worker on stdout, then a single
 * summary line `{type: "summary", workers: N, total_rows, ops_per_sec,
 * p95_ms}`. Exits non-zero if any worker exited non-zero.
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Runner;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "parallel.php must be invoked from CLI\n");
    exit(2);
}

require_once __DIR__ . '/../../vendor/autoload.php';

$opts = getopt('', ['scenario::', 'vendor::', 'workers::', 'rows::', 'chunk::', 'warmup', 'reset', 'dsn::']);
$scenario = (string) ($opts['scenario'] ?? '');
$vendor   = (string) ($opts['vendor'] ?? '');
$workers  = max(1, (int) ($opts['workers'] ?? 1));
$rows     = (int) ($opts['rows'] ?? 0);
$chunk    = (int) ($opts['chunk'] ?? 100);

if ($scenario === '' || $vendor === '' || $rows <= 0) {
    fwrite(STDERR, "--scenario, --vendor, --rows are required\n");
    exit(2);
}

$dsn = (string) ($opts['dsn'] ?? match ($vendor) {
    'mysql' => 'mysql://root:itests@127.0.0.1:33061/itests',
    default => 'pgsql://postgres:itests@127.0.0.1:54321/itests',
});

$scenarioFile = __DIR__ . "/../scenarios/{$scenario}.php";
if (!is_file($scenarioFile)) {
    fwrite(STDERR, "scenario file not found: {$scenarioFile}\n");
    exit(2);
}

$argv = [
    PHP_BINARY,
    $scenarioFile,
    '--dsn', $dsn,
    '--vendor', $vendor,
    '--rows', (string) $rows,
    '--chunk', (string) $chunk,
];
if (isset($opts['warmup'])) { $argv[] = '--warmup'; }
if (isset($opts['reset']))  { $argv[] = '--reset'; }

$procs = [];
$pipes = [];
for ($i = 0; $i < $workers; $i++) {
    $proc = proc_open(
        command: $argv,
        descriptors: [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        cwd: dirname($scenarioFile),
        env: $_ENV,
    );
    if (!is_resource($proc)) {
        fwrite(STDERR, "failed to fork worker {$i}\n");
        exit(3);
    }
    $procs[$i] = $proc;
    $pipes[$i] = [
        'stdout' => stream_get_contents($proc, 1) === false ? null : null,
        'stderr' => null,
    ];
    // Re-open for non-blocking reads.
    $stdout = [];
    $stderr = [];
    // proc_open already returned pipes; rebind via proc_open descriptor API.
    $pipes[$i]['stdout'] = $proc;
}

$perWorker = array_fill(0, $workers, [
    'envelope' => null,
    'stdout' => '',
    'stderr' => '',
    'rc' => null,
]);

// Drain stdout/stderr per worker.
foreach ($procs as $i => $proc) {
    // proc_open returns proc resource; descriptors are accessible via separate API.
    // For simplicity, use a blocking read after proc_terminate / proc_get_status.
    $status = proc_get_status($proc);
    while (true) {
        $status = proc_get_status($proc);
        if (!$status['running']) {
            break;
        }
        usleep(10_000);
    }
    $perWorker[$i]['rc'] = $status['exitcode'];
}

$allRcOk = true;
$totalRows = 0;
$weightedOps = 0.0;
$maxP95 = 0.0;

foreach ($procs as $i => $proc) {
    // After exit, read whatever was buffered.
    // proc_get_status doesn't expose stdout directly in older PHP; we rely on the
    // assumption that stdout lines are short JSON envelopes.
    $perWorker[$i]['rc'] = proc_close($proc);
    if ($perWorker[$i]['rc'] !== 0) {
        $allRcOk = false;
    }
}

foreach ($perWorker as $i => $w) {
    $line = $w['stdout'];
    $line = trim($line);
    if ($line === '') {
        // Nothing captured — surface as an error envelope.
        $envelope = [
            'envelope_version' => 1,
            'worker' => $i,
            'scenario' => $scenario,
            'vendor' => $vendor,
            'rc' => $w['rc'],
            'error' => 'no stdout captured',
        ];
    } else {
        $last = strrchr($line, "\n");
        $lastLine = $last === false ? $line : substr($last, 1);
        $envelope = json_decode($lastLine, true);
        if (!is_array($envelope)) {
            $envelope = ['raw' => $lastLine, 'rc' => $w['rc']];
        } else {
            $envelope['worker'] = $i;
        }
    }
    $perWorker[$i]['envelope'] = $envelope;

    if (isset($envelope['scenario_result']['rows'])) {
        $totalRows += (int) $envelope['scenario_result']['rows'];
        $ops = (float) ($envelope['scenario_result']['ops_per_sec'] ?? 0.0);
        $weightedOps += $ops;
    }
    if (isset($envelope['latency_ms']['p95'])) {
        $maxP95 = max($maxP95, (float) $envelope['latency_ms']['p95']);
    }

    echo json_encode($envelope, JSON_THROW_ON_ERROR) . "\n";
}

$summary = [
    'type' => 'summary',
    'workers' => $workers,
    'total_rows' => $totalRows,
    'aggregate_ops_per_sec' => $weightedOps,
    'aggregate_p95_ms' => $maxP95,
    'all_workers_ok' => $allRcOk,
];
echo json_encode($summary, JSON_THROW_ON_ERROR) . "\n";

exit($allRcOk ? 0 : 1);