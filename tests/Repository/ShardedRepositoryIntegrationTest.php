<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Repository;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\ORMSetup;
use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Repository\ShardedRepository;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Tests\Db\RequiresDatabase;
use PHPUnit\Framework\TestCase;

final class ShardedRepositoryIntegrationTest extends TestCase
{
    use RequiresDatabase;

    public function testFindOneByIdReturnsEntityPersistedViaPersistToShard(): void
    {
        $entityManager = $this->createEntityManager();
        $repository = new ShardedRepository(
            $this->createContext($entityManager),
            $this->createResolver(),
        );
        $entity = new RepositoryIntegrationEntity(
            '42',
            'integration-' . bin2hex(random_bytes(6)) . '@example.test',
            ['source' => 'integration'],
        );

        $this->assertSame($entity, $repository->persistToShard($entity));
        $entityManager->flush();
        $entityManager->clear();

        $found = $repository->findOneById($entity->getId(), RepositoryIntegrationEntity::class);

        $this->assertInstanceOf(RepositoryIntegrationEntity::class, $found);
        $this->assertSame($entity->getEmail(), $found->getEmail());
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

    private function createEntityManager(): EntityManagerInterface
    {
        $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__], true);

        if (PHP_VERSION_ID >= 80400) {
            $configuration->enableNativeLazyObjects(true);
        }

        return new EntityManager($this->databaseConnection(), $configuration);
    }

    private function createResolver(): ShardResolverInterface
    {
        return new ShardResolver(
            ['hash' => new HashShardStrategy(new HashShardConfig(totalShards: 16))],
            [
                RepositoryIntegrationEntity::class => [
                    'strategy' => 'hash',
                    'key' => 'id',
                    'shardCount' => 16,
                ],
            ],
        );
    }

    private function createContext(EntityManagerInterface $entityManager): ShardContextInterface
    {
        return new class($entityManager) implements ShardContextInterface {
            public function __construct(private readonly EntityManagerInterface $entityManager)
            {
            }

            public function withEntity(object $entity, callable $callback): mixed
            {
                return $callback($this->entityManager, 'shard_0');
            }

            public function withShard(string $shardId, callable $callback): mixed
            {
                return $callback($this->entityManager);
            }

            public function getCurrentShardId(): ?string
            {
                return 'shard_0';
            }

            public function getAvailableShards(): array
            {
                return ['shard_0'];
            }
        };
    }
}

#[ORM\Entity]
#[ORM\Table(name: 'bench_users')]
#[Sharding(strategy: 'hash', key: 'id', shardCount: 16)]
final class RepositoryIntegrationEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'tenant_id', type: 'bigint')]
    private string $tenantId;

    #[ORM\Column(type: 'string', length: 255, unique: true)]
    private string $email;

    #[ORM\Column(type: 'json', nullable: true)]
    private mixed $profile;

    public function __construct(string $tenantId, string $email, mixed $profile = null)
    {
        $this->tenantId = $tenantId;
        $this->email = $email;
        $this->profile = $profile;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getTenantId(): string
    {
        return $this->tenantId;
    }

    public function getProfile(): mixed
    {
        return $this->profile;
    }
}
