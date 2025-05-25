<?php

namespace Elrise\Bundle\DoctrineShardManager\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Repository\ShardedRepository;
use PHPUnit\Framework\TestCase;

class ShardedRepositoryTest extends TestCase
{
    public function testFindByShardId(): void
    {
        $entity = new \stdClass();
        $repo = $this->createMock(EntityRepository::class);
        $repo->expects($this->once())->method('find')->with(123)->willReturn($entity);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardIdFromId')->willReturn('shard_0');

        $proxy = $this->createMock(EntityManagerProxyInterface::class);
        $proxy->method('forShard')->willReturn($em);

        $shardedRepo = new ShardedRepository($resolver, $proxy);
        $result = $shardedRepo->findByShardId(123, \stdClass::class);

        $this->assertSame($entity, $result);
    }

    public function testPersistToShard(): void
    {
        $entity = new \stdClass();

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($entity);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardId')->willReturn('shard_0');

        $proxy = $this->createMock(EntityManagerProxyInterface::class);
        $proxy->method('forShard')->willReturn($em);

        $shardedRepo = new ShardedRepository($resolver, $proxy);
        $result = $shardedRepo->persistToShard($entity);

        $this->assertSame($entity, $result);
    }

    public function testRemoveFromShard(): void
    {
        $entity = new \stdClass();

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('remove')->with($entity);

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardId')->willReturn('shard_0');

        $proxy = $this->createMock(EntityManagerProxyInterface::class);
        $proxy->method('forShard')->willReturn($em);

        $shardedRepo = new ShardedRepository($resolver, $proxy);
        $shardedRepo->removeFromShard($entity);
    }

    public function testFlushShard(): void
    {
        $entity = new \stdClass();

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');

        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->method('resolveShardId')->willReturn('shard_0');

        $proxy = $this->createMock(EntityManagerProxyInterface::class);
        $proxy->method('forShard')->willReturn($em);

        $shardedRepo = new ShardedRepository($resolver, $proxy);
        $result = $shardedRepo->flushShard($entity);

        $this->assertSame($entity, $result);
    }
}
