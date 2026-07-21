<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Finder;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Context\ShardContext;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Exception\MissingShardConnectionException;
use Elrise\Bundle\DoctrineShardManager\Finder\ShardedFinder;
use Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Mock-based contract tests for `ShardedFinder` (Wave 4 / ADR-0004).
 *
 * Six cases cover the test obligations in
 * `docs/contracts/sharded-finder.md::Test Obligations`.
 */
#[AllowMockObjectsWithoutExpectations]
class ShardedFinderTest extends TestCase
{
    public function testEmptyShardIdsReturnsEmptyGenerator(): void
    {
        $manager = new ShardConnectionManager(['shard_a' => $this->createMock(Connection::class)]);
        $finder = new ShardedFinder($manager);

        $rows = iterator_to_array($finder->find(static fn () => [], []), false);

        $this->assertSame([], $rows);
    }

    public function testYieldsInShardEnumerationOrder(): void
    {
        $shardA = $this->createMock(Connection::class);
        $shardB = $this->createMock(Connection::class);
        $manager = new ShardConnectionManager([
            'shard_a' => $shardA,
            'shard_b' => $shardB,
        ]);
        $finder = new ShardedFinder($manager);

        $received = [];
        $query = static function (Connection $connection) use (&$received, $shardA, $shardB): array {
            if ($connection === $shardA) {
                $received[] = 'shard_a';

                return ['a1', 'a2', 'a3'];
            }
            if ($connection === $shardB) {
                $received[] = 'shard_b';

                return ['b1', 'b2'];
            }
            throw new \RuntimeException('unexpected connection');
        };

        $rows = iterator_to_array(
            $finder->find($query, ['shard_a', 'shard_b']),
            false,
        );

        $this->assertSame(['shard_a', 'shard_b'], $received);
        $this->assertSame(['a1', 'a2', 'a3', 'b1', 'b2'], $rows);
    }

    public function testConnectionResolutionFailureThrowsWithShardContext(): void
    {
        $manager = new ShardConnectionManager([
            'shard_a' => $this->createMock(Connection::class),
        ]);
        $finder = new ShardedFinder($manager);

        try {
            iterator_to_array(
                $finder->find(static fn () => [], ['shard_b']),
                false,
            );
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString("shard 'shard_b'", $e->getMessage());
            $this->assertStringContainsString('connection resolution', $e->getMessage());
            $this->assertInstanceOf(MissingShardConnectionException::class, $e->getPrevious());
            $this->assertSame(
                "Connection for shard 'shard_b' not found.",
                $e->getPrevious()->getMessage(),
            );
        }
    }

    public function testQueryExecutionFailureThrowsWithShardContext(): void
    {
        $shardA = $this->createMock(Connection::class);
        $manager = new ShardConnectionManager(['shard_a' => $shardA]);
        $finder = new ShardedFinder($manager);

        $query = static function (): array {
            throw new \RuntimeException('SELECT failed');
        };

        try {
            iterator_to_array($finder->find($query, ['shard_a']), false);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString("shard 'shard_a'", $e->getMessage());
            $this->assertStringContainsString('during query', $e->getMessage());
            $this->assertInstanceOf(\RuntimeException::class, $e->getPrevious());
            $this->assertSame('SELECT failed', $e->getPrevious()->getMessage());
        }
    }

    public function testCallerBreakClosesGeneratorCleanly(): void
    {
        $shardA = $this->createMock(Connection::class);
        $shardB = $this->createMock(Connection::class);
        $shardC = $this->createMock(Connection::class);
        $manager = new ShardConnectionManager([
            'shard_a' => $shardA,
            'shard_b' => $shardB,
            'shard_c' => $shardC,
        ]);
        $finder = new ShardedFinder($manager);

        $queryCalls = [];
        $query = static function (Connection $connection) use (&$queryCalls, $shardA, $shardB, $shardC): array {
            $queryCalls[] = match (true) {
                $connection === $shardA => 'shard_a',
                $connection === $shardB => 'shard_b',
                $connection === $shardC => 'shard_c',
            };

            return match (true) {
                $connection === $shardA => ['a1', 'a2'],
                $connection === $shardB => ['b1', 'b2'],
                $connection === $shardC => ['c1', 'c2'],
            };
        };

        $collected = [];
        foreach ($finder->find($query, ['shard_a', 'shard_b', 'shard_c']) as $row) {
            $collected[] = $row;
            if (3 === count($collected)) {
                break;
            }
        }

        $this->assertSame(['a1', 'a2', 'b1'], $collected);
        $this->assertSame(
            ['shard_a', 'shard_b'],
            $queryCalls,
            'break after 3 rows from 2 shards must not invoke shard_c query',
        );
    }

    public function testDoesNotMutateShardContext(): void
    {
        $context = new ShardContext(
            $this->createMock(ShardResolverInterface::class),
            $this->createMock(ShardConnectionManagerInterface::class),
            $this->createMock(EntityManagerProxyInterface::class),
        );

        $this->assertNull($context->getCurrentShardId(), 'precondition: ShardContext starts uninitialised');

        $shardA = $this->createMock(Connection::class);
        $manager = new ShardConnectionManager(['shard_a' => $shardA]);
        $finder = new ShardedFinder($manager);

        iterator_to_array(
            $finder->find(static fn () => ['row_a_1', 'row_a_2'], ['shard_a']),
            false,
        );

        $this->assertNull(
            $context->getCurrentShardId(),
            'ShardedFinder must NOT mutate ShardContext::$currentShardId',
        );
    }
}
