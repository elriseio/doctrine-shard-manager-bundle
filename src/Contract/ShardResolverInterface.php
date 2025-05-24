<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardResolverInterface
{
    /**
     * Resolve the shard ID for the given entity.
     *
     * @param object $entity The entity for which to resolve the shard ID
     * @return string The resolved shard ID
     */
    public function resolveShardId(object $entity): string;
}
