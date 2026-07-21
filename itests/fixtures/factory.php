<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Itests\Fixtures;

/**
 * Deterministic row factory for the itests bench_itests_* tables.
 *
 * Library mode: call Factory::userRow($i), Factory::orderRow($userId, $i),
 * Factory::eventRow($orderId, $i) and receive associative arrays keyed to the
 * migration column names defined in itests/migrations/{mysql,postgres}.sql.
 *
 * CLI mode: when invoked via `php factory.php <table> <count>` from a shell,
 * emits one NDJSON row per line on stdout so the seed loop can stream the rows
 * without loading them all into memory.
 */
final class Factory
{
    public static function userRow(int $index): array
    {
        $now = self::now();

        return [
            'tenant_id' => ($index % 16) + 1,
            'email' => sprintf('user-%08d@itests.local', $index),
            'display_name' => sprintf('User %08d', $index),
            'status' => $index % 3,
            'payload' => json_encode([
                'index' => $index,
                'tag' => 'itests',
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    public static function orderRow(int $userId, int $index): array
    {
        return [
            'user_id' => $userId,
            'sku' => sprintf('SKU-%06d', $index % 1000000),
            'quantity' => ($index % 9) + 1,
            'amount_cents' => ($index * 137) % 1000000,
            'status' => $index % 4,
            'placed_at' => self::now(),
        ];
    }

    public static function eventRow(int $orderId, int $index): array
    {
        return [
            'order_id' => $orderId,
            'event_type' => ['created', 'paid', 'shipped', 'closed'][$index % 4],
            'event_data' => json_encode([
                'order_id' => $orderId,
                'seq' => $index,
            ], JSON_THROW_ON_ERROR),
            'occurred_at' => self::now(),
        ];
    }

    private static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

if (PHP_SAPI === 'cli' && isset($argv[1]) && in_array($argv[1], ['users', 'orders', 'events'], true)) {
    fwrite(STDERR, "##CHUNK_BOUNDARY## " . hrtime(true) . "\n");

    $table = $argv[1];
    $count = isset($argv[2]) ? max(0, (int) $argv[2]) : 1;
    $seed = $argv[3] ?? null;

    switch ($table) {
        case 'users':
            for ($i = 0; $i < $count; ++$i) {
                echo json_encode(Factory::userRow($i), JSON_THROW_ON_ERROR), "\n";
            }
            break;

        case 'orders':
            $baseUserId = $seed !== null ? (int) $seed : 1;
            for ($i = 0; $i < $count; ++$i) {
                echo json_encode(Factory::orderRow($baseUserId + $i, $i), JSON_THROW_ON_ERROR), "\n";
            }
            break;

        case 'events':
            $baseOrderId = $seed !== null ? (int) $seed : 1;
            for ($i = 0; $i < $count; ++$i) {
                echo json_encode(Factory::eventRow($baseOrderId + $i, $i), JSON_THROW_ON_ERROR), "\n";
            }
            break;
    }

    fwrite(STDERR, "##CHUNK_BOUNDARY## " . hrtime(true) . "\n");
    exit(0);
}