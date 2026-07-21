<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Finder\ShardedFinder;
use Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;

/**
 * Wave 4 / DE-017 — ShardedFinder bench subject.
 *
 * Measures the generator's per-yield overhead when fanning out across 16
 * shards (1k synthetic rows per shard, 16k rows total). Runs the fan-out
 * and walks the full generator; per-yield time captures the cost of the
 * `find()` inner loop plus the foreach-yield handoff.
 */
#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class ShardedFinderBench
{
    private ShardedFinder $finder;

    /** @var list<string> */
    private array $shardIds;

    public function setUp(): void
    {
        $connections = [];
        $this->shardIds = [];
        for ($i = 0; $i < 16; ++$i) {
            $id = sprintf('shard_%d', $i);
            $connections[$id] = $this->createFakeConnection($i, 1000);
            $this->shardIds[] = $id;
        }
        $manager = new ShardConnectionManager($connections);
        $this->finder = new ShardedFinder($manager);
    }

    public function tearDown(): void
    {
    }

    public function benchFanOutOver16Shards1kRowsEach(): void
    {
        $count = 0;
        foreach ($this->finder->find(
            static fn(Connection $conn) => $conn->iterateAssociative('SELECT 1'),
            $this->shardIds,
        ) as $row) {
            ++$count;
        }

        if ($count !== 16 * 1000) {
            throw new \RuntimeException(sprintf(
                'expected %d rows, got %d',
                16 * 1000,
                $count,
            ));
        }
    }

    private function createFakeConnection(int $shardIndex, int $rowsPerShard): Connection
    {
        return new class($shardIndex, $rowsPerShard) extends Connection {
            public function __construct(
                private readonly int $shardIndex,
                private readonly int $rowsPerShard,
            ) {
            }

            public function iterateAssociative(string $sql, array $params = [], array $types = []): \Generator
            {
                for ($i = 0; $i < $this->rowsPerShard; ++$i) {
                    yield ['shard' => $this->shardIndex, 'i' => $i];
                }
            }
        };
    }
}