<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\UuidShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class HashShardStrategyBench
{
    private HashShardStrategy $strategy;

    private HashShardStrategy $cachedStrategy;

    private CacheItemPoolInterface $cache;

    /** @var list<string> */
    private array $keys = [];

    /** @var list<int|string|array{tenant:int,user:int}|string> */
    private array $mixedKeys = [];

    public function setUp(): void
    {
        $this->strategy = new HashShardStrategy(new HashShardConfig(totalShards: 16));
        $this->cache = new ArrayAdapter();
        $this->cachedStrategy = new HashShardStrategy(new HashShardConfig(totalShards: 16), $this->cache);
        $uuidStrategy = new UuidShardStrategy(new UuidShardConfig(totalShards: 16));

        for ($index = 0; $index < 100000; ++$index) {
            $key = bin2hex(random_bytes(16));
            $this->keys[] = $key;
            $this->cachedStrategy->resolveShardId($key);

            $this->mixedKeys[] = match ($index % 4) {
                0 => $key,
                1 => $index,
                2 => ['tenant' => $index % 1000, 'user' => $index],
                default => $uuidStrategy->generateUuidWithShard($index % 16),
            };
        }
    }

    public function tearDown(): void
    {
        $this->keys = [];
        $this->mixedKeys = [];
    }

    public function benchResolveCacheMiss(): void
    {
        foreach ($this->keys as $key) {
            $this->strategy->resolveShardId($key);
        }
    }

    public function benchResolveCacheHit(): void
    {
        foreach ($this->keys as $key) {
            $this->cachedStrategy->resolveShardId($key);
        }
    }

    public function benchResolveKeyTypes(): void
    {
        foreach ($this->mixedKeys as $key) {
            $this->strategy->resolveShardId($key);
        }
    }
}
