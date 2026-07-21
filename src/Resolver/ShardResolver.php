<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Resolver;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use Elrise\Bundle\DoctrineShardManager\Event\ShardResolvedEvent;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class ShardResolver implements ShardResolverInterface
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly array $strategies,
        private readonly array $shardingConfigs = [],
        ?LoggerInterface $logger = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    #[\Override]
    public function resolveShardId(object $entity): string
    {
        $entityClass = get_class($entity);
        $conf = $this->getShardingConfig($entityClass);

        $shardKey = $this->extractShardingKey($entity, $conf['key']);
        $strategy = $this->getStrategy($conf['strategy']);

        return $this->observeResolve($entityClass, $conf['strategy'], fn (): string => $strategy->resolveShardId($shardKey, $this->buildOptions($conf)), false);
    }

    #[\Override]
    public function resolveShardIdFromId(mixed $id, string $entityClass): string
    {
        $conf = $this->getShardingConfig($entityClass);
        $strategy = $this->getStrategy($conf['strategy']);

        return $this->observeResolve($entityClass, $conf['strategy'], fn (): string => $strategy->resolveShardId($id, $this->buildOptions($conf)), false);
    }

    #[\Override]
    public function resolveShardIdFromCriteria(array $criteria, string $entityClass): string
    {
        $conf = $this->getShardingConfig($entityClass);
        $key = $conf['key'];
        $strategy = $this->getStrategy($conf['strategy']);

        $value = is_array($key)
            ? $this->buildCompositeCriteria($criteria, $key, $entityClass)
            : ($criteria[$key] ?? throw new \RuntimeException("Missing key '$key' in criteria"));

        return $this->observeResolve($entityClass, $conf['strategy'], fn (): string => $strategy->resolveShardId($value, $this->buildOptions($conf)), false);
    }

    private function observeResolve(string $fqn, string $strategy, callable $producer, bool $cacheHit): string
    {
        $start = hrtime(true);
        $shardId = $producer();
        $durationUs = (int) ((hrtime(true) - $start) / 1000);

        $this->logger->debug('ShardResolver resolved shard id', [
            'fqn' => $fqn,
            'strategy' => $strategy,
            'shard_id' => $shardId,
            'cache_hit' => $cacheHit,
            'duration_us' => $durationUs,
        ]);

        $this->eventDispatcher?->dispatch(new ShardResolvedEvent($fqn, $strategy, $shardId, $cacheHit, $durationUs));

        return $shardId;
    }

    /**
     * @param list<string> $requiredKeys
     */
    private function buildCompositeCriteria(array $criteria, array $requiredKeys, string $entityClass): array
    {
        $subset = [];
        foreach ($requiredKeys as $requiredKey) {
            if (!array_key_exists($requiredKey, $criteria)) {
                throw new \RuntimeException("Missing key '$requiredKey' in criteria for $entityClass");
            }
            $subset[$requiredKey] = $criteria[$requiredKey];
        }

        return $subset;
    }

    private function extractShardingKey(object $entity, string|array $key): mixed
    {
        if (is_array($key)) {
            return array_map(
                fn (string $k) => $this->extractSingleKey($entity, $k),
                array_combine($key, $key),
            );
        }

        return $this->extractSingleKey($entity, $key);
    }

    private function extractSingleKey(object $entity, string $key): mixed
    {
        $getter = 'get'.ucfirst($key);

        if (method_exists($entity, $getter)) {
            return $entity->$getter();
        }

        if (property_exists($entity, $key)) {
            return $entity->$key;
        }

        throw new \RuntimeException("Cannot extract sharding key '$key' from ".get_class($entity));
    }

    private function getShardingConfig(string $entityClass): array
    {
        if (isset($this->shardingConfigs[$entityClass])) {
            return $this->shardingConfigs[$entityClass];
        }

        $reflection = new \ReflectionClass($entityClass);
        $attributes = $reflection->getAttributes(Sharding::class);

        if (!$attributes) {
            throw new \RuntimeException("No sharding config or attribute found for $entityClass");
        }

        /** @var Sharding $attr */
        $attr = $attributes[0]->newInstance();

        return [
            'strategy' => $attr->strategy,
            'key' => $attr->key,
            'shardCount' => $attr->shardCount,
            'ranges' => $attr->ranges ?? [],
        ];
    }

    private function getStrategy(string $strategyName): object
    {
        return $this->strategies[$strategyName]
            ?? throw new \RuntimeException("Unknown sharding strategy: $strategyName");
    }

    private function buildOptions(array $conf): array
    {
        return [
            'shardCount' => $conf['shardCount'] ?? 1,
            'ranges' => $conf['ranges'] ?? [],
        ];
    }
}
