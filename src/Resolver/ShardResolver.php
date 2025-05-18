<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Resolver;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use ReflectionClass;
use RuntimeException;

class ShardResolver implements ShardResolverInterface
{
    public function __construct(
        private array $strategies, // ['hash' => ..., 'range' => ...]
        private array $shardingConfigs = [],
        private string $defaultStrategy = 'hash',
    ) {
    }

    public function resolveShardId(object $entity): string
    {
        $entityClass = get_class($entity);

        // 1. Конфиг есть?
        if (isset($this->shardingConfigs[$entityClass])) {
            $conf = $this->shardingConfigs[$entityClass];
            $strategyName = $conf['strategy'] ?? $this->defaultStrategy;
            $key = $conf['key'];
            $shardCount = $conf['shardCount'] ?? 1;
            $ranges = $conf['ranges'] ?? [];
        } else {
            // 2. Парсим твой аттрибут
            $reflection = new ReflectionClass($entityClass);
            $attributes = $reflection->getAttributes(Sharding::class);

            if (!$attributes) {
                throw new RuntimeException("No sharding info found for $entityClass");
            }

            /** @var Sharding $sharding */
            $sharding = $attributes[0]->newInstance();
            $strategyName = $sharding->strategy;
            $key = $sharding->key;
            $shardCount = $sharding->shardCount;
            $ranges = $sharding->ranges;
        }

        $shardKey = $this->extractShardingKey($entity, $key);

        // Собираем опции для стратегии (можно расширять по мере необходимости)
        $options = [
            'shardCount' => $shardCount,
            'ranges' => $ranges,
        ];

        $strategy = $this->strategies[$strategyName] ?? null;

        if (!$strategy) {
            throw new RuntimeException("Unknown sharding strategy: $strategyName");
        }

        // Прокидываем key и options в стратегию (лучше всего resolveShardId($key, $options))
        return $strategy->resolveShardId($shardKey, $options);
    }

    private function extractShardingKey(object $entity, string|array $key)
    {

        if (is_array($key)) {
            // Если у тебя составной ключ (например, ['clientId', 'userId'])
            $values = [];

            foreach ($key as $k) {
                $values[$k] = $this->extractSingleKey($entity, $k);
            }

            return $values;
        }

        return $this->extractSingleKey($entity, $key);
    }

    private function extractSingleKey(object $entity, string $key)
    {
        $getter = 'get' . ucfirst($key);

        if (method_exists($entity, $getter)) {
            return $entity->$getter();
        }

        if (property_exists($entity, $key)) {
            return $entity->$key;
        }
        dump();
        throw new RuntimeException("Can't extract sharding key '$key'");
    }
}
