<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardResolverInterface
{
    public function resolveShardId(object $entity): string;
}
