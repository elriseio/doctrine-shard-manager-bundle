<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Itests\Runner;

/**
 * Wave IT / DE-011 — percentile metrics collector.
 *
 * Pure functions over a flat samples array. No I/O, no state.
 * Consumed by itests/bin/run-scenario.sh after it parses the
 * ##CHUNK_BOUNDARY## stderr stream emitted by Runner::emitBoundary().
 */
final class MetricsCollector
{
    /**
     * @param list<int|float> $samples Latency samples in milliseconds.
     *
     * @return array{p50: float, p95: float, p99: float, samples: int}
     */
    public static function computePercentiles(array $samples): array
    {
        if ($samples === []) {
            return ['p50' => 0.0, 'p95' => 0.0, 'p99' => 0.0, 'samples' => 0];
        }

        $sorted = $samples;
        sort($sorted, SORT_NUMERIC);

        return [
            'p50' => self::percentile($sorted, 50.0),
            'p95' => self::percentile($sorted, 95.0),
            'p99' => self::percentile($sorted, 99.0),
            'samples' => count($sorted),
        ];
    }

    /**
     * @param list<int|float> $sortedSamples ascending-sorted samples
     */
    private static function percentile(array $sortedSamples, float $p): float
    {
        $count = count($sortedSamples);
        if ($count === 1) {
            return (float) $sortedSamples[0];
        }

        $rank = ($p / 100.0) * ($count - 1);
        $lowIndex = (int) floor($rank);
        $highIndex = (int) ceil($rank);

        if ($lowIndex === $highIndex) {
            return (float) $sortedSamples[$lowIndex];
        }

        $low = (float) $sortedSamples[$lowIndex];
        $high = (float) $sortedSamples[$highIndex];
        $weight = $rank - $lowIndex;

        return $low + ($high - $low) * $weight;
    }
}