# Contract: `ShardStrategyInterface`

## Purpose

Pluggable strategy contract. Lets the bundle ship `hash`, `range`, and `uuid` out of the box and
lets consumers register custom strategies via the `app.shard_strategy` service tag.

## Signature

```php
namespace Elrise\Bundle\DoctrineShardManager\Contract;

interface ShardStrategyInterface
{
    public function resolveShardId(mixed $key, array $options = []): ?string;
    public function getTotalShards(): int;
    public function resolveShardIndex(mixed $key): int;
    public function getCacheKey(mixed $key): string;
}
```

## Semantics

| Method | Contract |
|---|---|
| `resolveShardId(mixed $key, array $options): ?string` | Deterministic mapping from key to shard id. `null` means "not found" (e.g., cache fallback failure). MUST throw `\InvalidArgumentException` on invalid key type. |
| `getTotalShards(): int` | Total shards known to the strategy. Used by introspection tooling; not consulted by the resolver. |
| `resolveShardIndex(mixed $key): int` | Numeric index, post-offset. Useful for diagnostics; not used by the resolver path. |
| `getCacheKey(mixed $key): string` | Deterministic, opaque cache key. Used by `AbstractShardStrategy::defaultCacheKey` for consistency. |

## Implementations

| Class | Tag | Notes |
|---|---|---|
| `HashShardStrategy` | `app.shard_strategy` | Default key for `strategy: 'hash'`. |
| `RangeShardStrategy` | `app.shard_strategy` | Default key for `strategy: 'range'`. |
| `UuidShardStrategy` | `app.shard_strategy` | Default key for `strategy: 'uuid'`. |
| Custom strategies | `app.shard_strategy` | Must implement `ShardStrategyInterface`; service id MUST match the strategy name referenced in `sharding_configs`. |

## Test Obligations

- `resolveShardId` MUST be deterministic for the same key.
- `resolveShardId` MUST raise `\InvalidArgumentException` for unsupported key types.
- `getCacheKey` MUST be deterministic.
- Cache-failure path MUST be covered with a throwing cache pool mock.

## Breaking-Change Rules

- Adding a new method: requires a default-body implementation in PHP 8.4+.
- Removing a method: forbidden without a major version bump.
- Adding optional parameters: non-breaking; existing implementers keep working.

## Service Wiring

```yaml
App\Shard\CustomStrategy:
    tags: ['app.shard_strategy']
```

`services.yaml` then binds the name in `ShardResolver::strategies`:

```yaml
Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver:
    arguments:
        $strategies:
            hash:    '@Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy'
            range:   '@Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy'
            uuid:    '@Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy'
            custom:  '@App\Shard\CustomStrategy'
```

Consumers add their strategy entry to `$strategies` alongside the bundle defaults.

## Source

- `src/Contract/ShardStrategyInterface.php`
- `src/Strategy/AbstractShardStrategy.php` (base helpers)
- `src/Strategy/HashShardStrategy.php`
- `src/Strategy/RangeShardStrategy.php`
- `src/Strategy/UuidShardStrategy.php`
