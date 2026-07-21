<?php

namespace Elrise\Bundle\DoctrineShardManager\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Repository\ShardedRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ShardedRepositoryTest extends TestCase
{
    public function testFindById(): void
    {
        $entity = new \stdClass();
        $entityClass = \stdClass::class;

        $em = $this->createMock(EntityManagerInterface::class);
        $repo = $this->createMock(EntityRepository::class);
        $repo->expects($this->once())
            ->method('find')
            ->with(123)
            ->willReturn($entity);

        $em->expects($this->once())
            ->method('getRepository')
            ->with($entityClass)
            ->willReturn($repo);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardIdFromId')
            ->with(123, $entityClass)
            ->willReturn('shard_0');

        $context = $this->createMock(ShardContextInterface::class);
        $context->expects($this->once())
            ->method('withShard')
            ->with('shard_0', $this->isCallable())
            ->willReturnCallback(fn ($shardId, $callback) => $callback($em));

        $repo = new ShardedRepository($context, $resolver);
        $result = $repo->findOneById(123, $entityClass);

        $this->assertSame($entity, $result);
    }

    public function testPersistToShard(): void
    {
        $entity = new \stdClass();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($entity);

        $context = $this->createMock(ShardContextInterface::class);
        $context->expects($this->once())
            ->method('withEntity')
            ->with($entity, $this->callback('is_callable'))
            ->willReturnCallback(fn ($entity, $callback) => $callback($em));

        $resolver = $this->createMock(ShardResolverInterface::class);

        $repo = new ShardedRepository($context, $resolver);
        $this->assertSame($entity, $repo->persistToShard($entity));
    }

    public function testRemoveFromShard(): void
    {
        $entity = new \stdClass();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('remove')->with($entity);

        $context = $this->createMock(ShardContextInterface::class);
        $context->expects($this->once())
            ->method('withEntity')
            ->with($entity, $this->callback('is_callable'))
            ->willReturnCallback(fn ($entity, $callback) => $callback($em));

        $resolver = $this->createMock(ShardResolverInterface::class);

        $repo = new ShardedRepository($context, $resolver);
        $repo->removeFromShard($entity);
    }

    public function testFlushShard(): void
    {
        $entity = new \stdClass();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');

        $context = $this->createMock(ShardContextInterface::class);
        $context->expects($this->once())
            ->method('withEntity')
            ->with($entity, $this->callback('is_callable'))
            ->willReturnCallback(fn ($entity, $callback) => $callback($em));

        $resolver = $this->createMock(ShardResolverInterface::class);

        $repo = new ShardedRepository($context, $resolver);
        $this->assertSame($entity, $repo->flushShard($entity));
    }

    public function testFindBy(): void
    {
        $entityClass = \stdClass::class;
        $criteria = ['foo' => 'bar'];
        $expected = [new \stdClass(), new \stdClass()];

        $repo = $this->createMock(EntityRepository::class);
        $repo->expects($this->once())
            ->method('findBy')
            ->with($criteria)
            ->willReturn($expected);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')
            ->with($entityClass)
            ->willReturn($repo);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardIdFromCriteria')
            ->with($criteria, $entityClass)
            ->willReturn('shard_0');

        $context = $this->createMock(ShardContextInterface::class);
        $context->expects($this->once())
            ->method('withShard')
            ->with('shard_0', $this->callback('is_callable'))
            ->willReturnCallback(fn ($shardId, $callback) => $callback($em));

        $shardedRepo = new ShardedRepository($context, $resolver);

        $result = $shardedRepo->findBy($criteria, $entityClass);
        $this->assertSame($expected, $result);
    }

    public function testFindOneBy(): void
    {
        $entityClass = \stdClass::class;
        $criteria = ['id' => 10];
        $expected = new \stdClass();

        $repo = $this->createMock(EntityRepository::class);
        $repo->expects($this->once())
            ->method('findOneBy')
            ->with($criteria)
            ->willReturn($expected);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')
            ->with($entityClass)
            ->willReturn($repo);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardIdFromCriteria')
            ->with($criteria, $entityClass)
            ->willReturn('shard_1');

        $context = $this->createMock(ShardContextInterface::class);
        $context->expects($this->once())
            ->method('withShard')
            ->with('shard_1', $this->callback('is_callable'))
            ->willReturnCallback(fn ($shardId, $callback) => $callback($em));

        $shardedRepo = new ShardedRepository($context, $resolver);

        $result = $shardedRepo->findOneBy($criteria, $entityClass);
        $this->assertSame($expected, $result);
    }
}
