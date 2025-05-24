<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;

final class ShardedRepository extends EntityRepository
{
    public function __construct(
        EntityManagerInterface $em,
        ClassMetadata $class,
        private ShardResolverInterface $shardResolver,
        private ShardConnectionManagerInterface $connectionManager,
    ) {
        parent::__construct($em, $class);
    }
}
