<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Resolver;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Wave 3 / DE-015 — PSR-6 memoising decorator for {@see ShardResolverInterface}.
 *
 * Every delegated call is routed through {@see CacheItemPoolInterface::get()},
 * so the second call for the same key returns the cached value without
 * re-invoking the wrapped resolver. The cache pool owns its own eviction
 * (no unbounded string-keyed map inside this class), which keeps the
 * decorator honest under long-running process lifetimes.
 *
 * Opt-in only: the bundle wires this decorator behind
 * `doctrine_shard.resolver.cache.enabled: true`. The default behaviour
 * (the wrapped resolver alone) is preserved.
 */
class CachedShardResolver implements ShardResolverInterface
{
    private const string CACHE_KEY_PREFIX = 'shard_resolver::';

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ShardResolverInterface $inner,
        private readonly CacheItemPoolInterface $cache,
        ?LoggerInterface $logger = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    #[\Override]
    public function resolveShardId(object $entity): string
    {
        return $this->remember($this->cacheKeyForEntity($entity), fn (): string => $this->inner->resolveShardId($entity));
    }

    #[\Override]
    public function resolveShardIdFromId(mixed $id, string $entityClass): string
    {
        return $this->remember(
            $this->cacheKeyForEntityClass($entityClass, 'id', $id),
            fn (): string => $this->inner->resolveShardIdFromId($id, $entityClass),
        );
    }

    #[\Override]
    public function resolveShardIdFromCriteria(array $criteria, string $entityClass): string
    {
        return $this->remember(
            $this->cacheKeyForEntityClass($entityClass, 'criteria', $criteria),
            fn (): string => $this->inner->resolveShardIdFromCriteria($criteria, $entityClass),
        );
    }

    private function remember(string $key, callable $producer): string
    {
        $cacheHit = true;

        return $this->cache->get(
            $key,
            function () use ($producer, &$cacheHit): string {
                $cacheHit = false;

                return $producer();
            },
        );
    }

    private function cacheKeyForEntity(object $entity): string
    {
        return self::CACHE_KEY_PREFIX.sha1('entity::'.get_class($entity));
    }

    /**
     * @param array<string, mixed>|int|string|null $discriminator
     */
    private function cacheKeyForEntityClass(string $entityClass, string $variant, mixed $discriminator): string
    {
        return self::CACHE_KEY_PREFIX
            .sha1($entityClass.'::'.$variant.'::'.@serialize($discriminator));
    }
}
