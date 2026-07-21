<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Context;

use Doctrine\ORM\EntityManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Context\ShardContext;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class ShardContextWithEntitiesTest extends TestCase
{
    public function testHappyPathInvokesCallbackOncePerShard(): void
    {
        $entityA = $this->createMock(\stdClass::class);
        $entityB = $this->createMock(\stdClass::class);
        $entityC = $this->createMock(\stdClass::class);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardId')->willReturnMap([
            [$entityA, 'shard_0'],
            [$entityB, 'shard_0'],
            [$entityC, 'shard_1'],
        ]);

        $emShard0 = $this->createMock(EntityManagerInterface::class);
        $emShard1 = $this->createMock(EntityManagerInterface::class);
        $emProxy = $this->createMock(EntityManagerProxyInterface::class);
        $emProxy->method('forShard')->willReturnMap([
            ['shard_0', $emShard0],
            ['shard_1', $emShard1],
        ]);

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);

        $context = new ShardContext($resolver, $connectionManager, $emProxy);

        $invocations = [];
        $callback = static function (EntityManagerInterface $em, array $entities, bool $rollback) use (&$invocations): int {
            $invocations[] = ['em_id' => spl_object_id($em), 'count' => \count($entities), 'rollback' => $rollback];

            return \count($entities);
        };

        $result = $context->withEntities([$entityA, $entityB, $entityC], $callback);

        self::assertSame(3, $result);
        self::assertCount(2, $invocations);
        self::assertSame(2, $invocations[0]['count']);
        self::assertFalse($invocations[0]['rollback']);
        self::assertSame(1, $invocations[1]['count']);
        self::assertFalse($invocations[1]['rollback']);
    }

    public function testRollbackPathOnShardFailure(): void
    {
        $entityA = $this->createMock(\stdClass::class);
        $entityB = $this->createMock(\stdClass::class);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardId')->willReturnMap([
            [$entityA, 'shard_0'],
            [$entityB, 'shard_1'],
        ]);

        $emShard0 = $this->createMock(EntityManagerInterface::class);
        $emShard1 = $this->createMock(EntityManagerInterface::class);
        $emProxy = $this->createMock(EntityManagerProxyInterface::class);
        $emProxy->method('forShard')->willReturnMap([
            ['shard_0', $emShard0],
            ['shard_1', $emShard1],
        ]);

        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);

        $context = new ShardContext($resolver, $connectionManager, $emProxy);

        $emShard1Id = spl_object_id($emShard1);

        $invocations = [];
        $callback = static function (EntityManagerInterface $em, array $entities, bool $rollback) use (&$invocations, $emShard1Id): int {
            $invocations[] = ['em_id' => spl_object_id($em), 'rollback' => $rollback];

            if (!$rollback && spl_object_id($em) === $emShard1Id) {
                throw new \RuntimeException('shard_1 boom');
            }

            return \count($entities);
        };

        $caught = null;
        try {
            $context->withEntities([$entityA, $entityB], $callback);
        } catch (\RuntimeException $e) {
            $caught = $e;
        }

        self::assertNotNull($caught);
        self::assertSame('shard_1 boom', $caught->getMessage());

        $rollbackFlags = array_column($invocations, 'rollback');
        self::assertContains(true, $rollbackFlags, 'rollback must be invoked for the previously committed shard');
    }

    public function testEmptyEntityListShortCircuits(): void
    {
        $resolver = $this->createMock(ShardResolverInterface::class);
        $connectionManager = $this->createMock(ShardConnectionManagerInterface::class);
        $emProxy = $this->createMock(EntityManagerProxyInterface::class);
        $emProxy->expects(self::never())->method('forShard');

        $context = new ShardContext($resolver, $connectionManager, $emProxy);

        $invoked = false;
        $callback = static function () use (&$invoked): void {
            $invoked = true;
        };

        $result = $context->withEntities([], $callback);

        self::assertNull($result);
        self::assertFalse($invoked);
    }
}
