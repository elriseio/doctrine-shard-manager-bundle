<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Resolver;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Tests\Db\RequiresDatabase;
use PHPUnit\Framework\TestCase;

final class ShardResolverIntegrationTest extends TestCase
{
    use RequiresDatabase;

    public function testResolverUsesStrategyDeclaredByAttribute(): void
    {
        $strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16));
        $resolver = new ShardResolver(['hash' => $strategy]);
        $entity = new ResolverIntegrationEntity('tenant-42', 7);

        $this->assertSame(
            $strategy->resolveShardId(['tenantId' => 'tenant-42', 'userId' => 7]),
            $resolver->resolveShardId($entity),
        );
    }

    public function testResolverExtractsCompositeKeyFromCriteria(): void
    {
        $strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16));
        $resolver = new ShardResolver(['hash' => $strategy]);
        $criteria = ['tenantId' => 'tenant-42', 'userId' => 7, 'ignored' => true];

        $this->assertSame(
            $strategy->resolveShardId(['tenantId' => 'tenant-42', 'userId' => 7]),
            $resolver->resolveShardIdFromCriteria($criteria, ResolverIntegrationEntity::class),
        );
    }

    protected function platformKey(): string
    {
        $platform = $_SERVER['SHARD_TEST_PLATFORM'] ?? $_ENV['SHARD_TEST_PLATFORM'] ?? getenv('SHARD_TEST_PLATFORM');

        if (is_string($platform) && '' !== trim($platform)) {
            return trim($platform);
        }

        $dsn = $_SERVER['SHARD_TEST_DSN'] ?? $_ENV['SHARD_TEST_DSN'] ?? getenv('SHARD_TEST_DSN');
        $normalizedDsn = is_string($dsn) ? strtolower($dsn) : '';

        return str_contains($normalizedDsn, 'postgres') || str_contains($normalizedDsn, 'pgsql')
            ? 'postgres16'
            : 'mysql84';
    }
}

#[Sharding(strategy: 'hash', key: ['tenantId', 'userId'], shardCount: 16)]
final class ResolverIntegrationEntity
{
    public function __construct(
        private string $tenantId,
        private int $userId,
    ) {
    }

    public function getTenantId(): string
    {
        return $this->tenantId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }
}
