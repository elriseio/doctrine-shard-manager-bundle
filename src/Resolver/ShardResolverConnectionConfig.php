<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Resolver;

use Doctrine\DBAL\Connection;

/**
 * Encapsulates the per-shard connection shape introduced by DE-022 /
 * ADR-0009. Backward-compatible: an existing single-string entry
 * 'shard_0' => 'mysql://...' is interpreted as
 * ['primary' => 'mysql://...', 'replicas' => []].
 */
final class ShardResolverConnectionConfig
{
    /**
     * @param array<int, Connection> $replicas
     */
    public function __construct(
        private readonly Connection $primary,
        private readonly array $replicas,
    ) {
    }

    public function getPrimary(): Connection
    {
        return $this->primary;
    }

    /**
     * @return array<int, Connection>
     */
    public function getReplicas(): array
    {
        return $this->replicas;
    }
}
