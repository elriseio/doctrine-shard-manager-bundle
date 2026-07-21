<?php

declare(strict_types=1);

/**
 * Wave IT / DE-010 — scenario runner base.
 *
 * Provides the common flag parsing, chunk boundary emission, peak-RSS
 * tracking, and one-line JSON output contract used by every
 * `itests/scenarios/*.php` script. Each scenario is a standalone PHP CLI
 * that speaks DBAL directly (no Symfony kernel).
 *
 * Output contract (one line on stdout):
 *
 *   {"scenario":"...","db_vendor":"...","rows":N,"chunk":N,"duration_s":..,"ops_per_sec":..,"peak_rss_bytes":..,"errors":N}
 *
 * Side channel (stderr):
 *
 *   ##CHUNK_BOUNDARY## <hrtime_ns>
 *
 * Emitted at the start, before each chunk, and at the end. The runner
 * (AR-016) uses these markers to compute per-chunk latency percentiles.
 *
 * Each scenario must define:
 *   - scenario name via setScenarioName()
 *   - DBAL bootstrap via openConnection()
 *   - the per-iteration work via runIteration() (called once per row)
 *   - the per-chunk flush via flushChunk()
 *
 * The runner exposes:
 *   - runWith($callback, $argv): parse flags, iterate, emit metrics.
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Scenarios;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

final class Runner
{
    private string $scenarioName = 'unknown';
    private string $dbVendor = 'mysql';
    private int $rows = 0;
    private int $chunk = 0;
    private bool $reset = false;
    private bool $warmup = false;
    private string $dsn = '';

    public function __construct(array $argv)
    {
        $opts = getopt('', ['dsn::', 'rows::', 'chunk::', 'reset', 'warmup', 'vendor::']);
        $this->dsn = (string) ($opts['dsn'] ?? '');
        $this->rows = (int) ($opts['rows'] ?? 0);
        $this->chunk = (int) ($opts['chunk'] ?? 100);
        $this->reset = isset($opts['reset']);
        $this->warmup = isset($opts['warmup']);
        $vendorOpt = (string) ($opts['vendor'] ?? '');
        if ('pg' === $vendorOpt || 'pgsql' === $vendorOpt || 'postgres' === $vendorOpt || str_starts_with($this->dsn, 'pgsql:')) {
            $this->dbVendor = 'pg';
        }
    }

    public function getDsn(): string
    {
        return $this->dsn;
    }

    public function getRows(): int
    {
        return $this->rows;
    }

    public function getChunk(): int
    {
        return $this->chunk;
    }

    public function shouldReset(): bool
    {
        return $this->reset;
    }

    public function shouldWarmup(): bool
    {
        return $this->warmup;
    }

    public function setScenarioName(string $name): void
    {
        $this->scenarioName = $name;
    }

    public function setDbVendor(string $vendor): void
    {
        $this->dbVendor = $vendor;
    }

    public function openConnection(): Connection
    {
        try {
            $params = (new DsnParser([
                'mysql' => 'pdo_mysql',
                'mariadb' => 'pdo_mysql',
                'postgres' => 'pdo_pgsql',
                'postgresql' => 'pdo_pgsql',
                'pgsql' => 'pdo_pgsql',
            ]))->parse($this->dsn);

            return DriverManager::getConnection($params);
        } catch (\Throwable $e) {
            $this->emitError('open_connection', $e);
        }
    }

    public function emitBoundary(): void
    {
        fwrite(STDERR, '##CHUNK_BOUNDARY## '.hrtime(true)."\n");
    }

    public function emitError(string $phase, \Throwable $e): never
    {
        echo json_encode([
            'scenario' => $this->scenarioName,
            'db_vendor' => $this->dbVendor,
            'phase' => $phase,
            'error' => $e->getMessage(),
        ], JSON_THROW_ON_ERROR)."\n";

        exit(1);
    }

    /**
     * @param callable(Connection, int $offset, int $batch, int $chunkIndex): void $perChunk
     */
    public function run(callable $perChunk): void
    {
        if ('' === $this->dsn) {
            fwrite(STDERR, '--dsn is required'."\n");
            exit(2);
        }

        if ($this->rows <= 0) {
            fwrite(STDERR, '--rows must be > 0'."\n");
            exit(2);
        }

        $this->chunk = max(1, $this->chunk);

        try {
            $conn = $this->openConnection();
        } catch (\Throwable $e) {
            $this->emitError('open_connection', $e);
        }

        $startedAt = hrtime(true);
        $peakRss = memory_get_peak_usage(true);
        $this->emitBoundary();

        if ($this->reset) {
            try {
                $this->truncateRouting($conn);
            } catch (\Throwable $e) {
                $this->emitError('reset', $e);
            }
        }

        $offset = 0;
        $chunkIndex = 0;
        while ($offset < $this->rows) {
            $batch = min($this->chunk, $this->rows - $offset);

            try {
                $perChunk($conn, $offset, $batch, $chunkIndex);
            } catch (\Throwable $e) {
                $this->emitError('chunk_'.$chunkIndex, $e);
            }

            $offset += $batch;
            ++$chunkIndex;
            $peakRss = max($peakRss, memory_get_peak_usage(true));
            $this->emitBoundary();
        }

        $durationS = (hrtime(true) - $startedAt) / 1e9;
        $opsPerSec = $durationS > 0 ? (int) ($this->rows / $durationS) : 0;

        echo json_encode([
            'scenario' => $this->scenarioName,
            'db_vendor' => $this->dbVendor,
            'rows' => $this->rows,
            'chunk' => $this->chunk,
            'duration_s' => round($durationS, 4),
            'ops_per_sec' => $opsPerSec,
            'peak_rss_bytes' => $peakRss,
            'errors' => 0,
        ], JSON_THROW_ON_ERROR)."\n";

        exit(0);
    }

    private function truncateRouting(Connection $conn): void
    {
        $conn->executeStatement('TRUNCATE TABLE bench_itests_shard_routing');
    }
}
