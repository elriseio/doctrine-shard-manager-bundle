# Contract: `ShardResolverInterface`

## Purpose

Stable entry point that consumers call to map an entity / id / criteria to a shard id. Hides
the attribute-vs-YAML-vs-strategy resolution behind a single API.

## Signature

```php
namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardResolverInterface
{
    public function resolveShardId(object $entity): string;
    public function resolveShardIdFromId(mixed $id, string $entityClass): string;
    public function resolveShardIdFromCriteria(array $criteria, string $entityClass): string;
}
```

## Semantics

| Method | When to call | Failure mode |
|---|---|---|
| `resolveShardId(object $entity)` | Entity is loaded and you have an instance. | Throws on missing config, missing key, or unknown strategy. |
| `resolveShardIdFromId(mixed $id, string $entityClass)` | Looking up by primary key without loading the entity first. | Same as above. |
| `resolveShardIdFromCriteria(array $criteria, string $entityClass)` | Looking up by arbitrary criteria; resolver extracts the configured key field. | Throws if the criteria do not contain the configured key. |

## Implementations

| Class | Notes |
|---|---|
| `ShardResolver` | Default DI-shipped implementation. Final, readonly, accepts `$strategies` and `$shardingConfigs`. |
| `CachedShardResolver` | PSR-6 memoising decorator (Wave 3 / DE-015). Opt-in via `doctrine_shard.resolver.cache.enabled`. Final. Wraps an inner `ShardResolverInterface` and routes every call through `CacheItemPoolInterface::get()` so repeated calls for the same key hit the cache without re-invoking the wrapped resolver. The bundle's `DoctrineShardExtension` wires it as a decorated service behind the `ShardResolverInterface` alias. |

## Test Obligations

- All three methods MUST be exercised in tests with at least one strategy.
- The composite-key path MUST be tested separately (single-key path does not cover it).
- The "DI config wins over attribute" precedence MUST be tested.

## Breaking-Change Rules

- Adding a new method: requires a default-body implementation to avoid breaking implementers.
- Removing a method: forbidden without a major version bump.

## Consumers

- `ShardedRepository` — uses all three methods.
- `ShardContext::withEntity()` — uses `resolveShardId()`.
- `ShardResolverListener` (deprecated) — uses `resolveShardId()`.

## Source

- `src/Contract/ShardResolverInterface.php`
- `src/Resolver/ShardResolver.php`
