<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Resolver;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ShardResolverTest extends TestCase
{
    public function testResolveShardIdByAttribute(): void
    {
        $strategy = new FakeHashStrategy();
        $resolver = new ShardResolver(['hash' => $strategy]);

        $user = new User(5); // 5 % 4 = 1 => shard_1
        $shardId = $resolver->resolveShardId($user);

        $this->assertEquals('shard_1', $shardId);
        // Проверим, что стратегия вызывалась с правильными опциями
        $this->assertEquals([5, ['shardCount' => 4, 'ranges' => []]], $strategy->calledWith[0]);
    }

    public function testResolveShardIdByConfigOverridesAttribute(): void
    {
        $strategy = new FakeHashStrategy();
        $resolver = new ShardResolver(
            ['hash' => $strategy],
            [
                User::class => [
                    'strategy' => 'hash',
                    'key' => 'userId',
                    'shardCount' => 5, // В конфиге другой count!
                ],
            ],
        );

        $user = new User(5); // 5 % 5 = 0 => shard_0
        $shardId = $resolver->resolveShardId($user);

        $this->assertEquals('shard_0', $shardId);
        // Проверим, что опции из конфига, а не из атрибута
        $this->assertEquals([5, ['shardCount' => 5, 'ranges' => []]], $strategy->calledWith[0]);
    }

    public function testResolveShardIdCompositeKey(): void
    {
        $strategy = new FakeHashStrategy();
        $resolver = new ShardResolver(['hash' => $strategy]);

        $user = new UserCompositeKey(2, 7); // (2 + 7) % 10 = 9 => shard_9
        $shardId = $resolver->resolveShardId($user);

        $this->assertEquals('shard_9', $shardId);
        // Проверим, что массив ключей был передан
        $this->assertEquals([['clientId' => 2, 'userId' => 7], ['shardCount' => 10, 'ranges' => []]], $strategy->calledWith[0]);
    }

    public function testThrowsIfNoAttributeOrConfig(): void
    {
        $this->expectException(RuntimeException::class);

        $strategy = new FakeHashStrategy();
        $resolver = new ShardResolver(['hash' => $strategy]);

        // Класс без атрибута и без конфига
        $anon = new class {
            public function getId()
            {
                return 1;
            }
        };

        $resolver->resolveShardId($anon);
    }

    public function testThrowsIfStrategyNotFound(): void
    {
        $this->expectException(RuntimeException::class);

        $resolver = new ShardResolver([], [
            User::class => [
                'strategy' => 'nonexistent',
                'key' => 'userId',
                'shardCount' => 4,
            ],
        ]);

        $user = new User(2);

        $resolver->resolveShardId($user);
    }
}

#[Sharding(strategy: 'hash', key: ['clientId', 'userId'], shardCount: 10)]
class UserCompositeKey
{
    public function __construct(
        private int $clientId,
        private int $userId,
    ) {
    }
    public function getClientId(): int
    {
        return $this->clientId;
    }
    public function getUserId(): int
    {
        return $this->userId;
    }
}

#[Sharding(strategy: 'hash', key: 'userId', shardCount: 4)]
class User
{
    public function __construct(private int $userId)
    {
    }
    public function getUserId(): int
    {
        return $this->userId;
    }
}

class FakeHashStrategy implements ShardStrategyInterface
{
    public array $calledWith = [];

    public function resolveShardId(mixed $key, array $options = []): string
    {
        $this->calledWith[] = [$key, $options];
        // Для теста — просто sharding key по модулю shardCount
        $count = $options['shardCount'] ?? 1;
        $value = is_array($key) ? array_sum($key) : (int) $key;

        return 'shard_' . ($value % $count);
    }
    public function getTotalShards(): int
    {
        return 1;
    }
    public function resolveShardIndex(mixed $key): int
    {
        return 0;
    }
    public function getCacheKey(mixed $key): string
    {
        return '';
    }
}
