# Component: `ShardResolver`

## Purpose

Maps an entity (or its identifier / criteria) to a shard id by:

1. Resolving the entity's sharding config (`#[Sharding]` attribute first, then DI-supplied `sharding_configs`).
2. Extracting the sharding key from the entity / id / criteria.
3. Dispatching to the appropriate strategy service.

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `resolveShardId(object $entity): string` | entity instance | shard id |
| `resolveShardIdFromId(mixed $id, string $entityClass): string` | id + FQCN | shard id |
| `resolveShardIdFromCriteria(array $criteria, string $entityClass): string` | criteria + FQCN | shard id |

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver:
    arguments:
        $strategies:
            hash: '@Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy'
            range: '@Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy'
            uuid: '@Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy'
        $shardingConfigs: '%doctrine_shard.sharding_configs%'
```

`$strategies` is a map keyed by strategy name; the key MUST match
`sharding_configs.<FQCN>.strategy` and `#[Sharding(strategy: ...)]`.

## Algorithm — key extraction

- Scalar key: try `get<UcFirst>()` first, then `property_exists()`.
- Composite key: extract each member field; pass as a `key => value` array to the strategy.

## Invariants

- `I-RES1` — DI-supplied `sharding_configs` win over `#[Sharding]` attribute when both are present.
- `I-RES2` — Strategy name MUST exist in the `$strategies` map; otherwise
  `RuntimeException("Unknown sharding strategy: <name>")`.
- `I-RES3` — When neither DI config nor attribute is found, raise
  `RuntimeException("No sharding config or attribute found for <FQCN>")`.
- `I-RES4` — Resolver is `final readonly class`; consumers MUST NOT mutate the strategies map after construction.
- `I-RES5` — Composite keys with missing criteria raise `RuntimeException("Missing key '<key>' in criteria")`.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Entity class lacks attribute AND DI config | `RuntimeException` (no config found) |
| Unknown strategy name | `RuntimeException("Unknown sharding strategy: <name>")` |
| Cannot extract scalar key | `RuntimeException("Cannot extract sharding key '<key>' from <FQCN>")` |
| Missing composite-key field in criteria | `RuntimeException("Missing key '<key>' in criteria")` |
| Cache pool throws (when `resolver.cache.enabled: true`) | The underlying PSR-6 exception propagates (matches `HashShardStrategy::getCachedShard()` pattern). Cache failures are loud, not silently swallowed. |

## Performance

The bundle ships an opt-in PSR-6 memoising decorator
(`Elrise\Bundle\DoctrineShardManager\Resolver\CachedShardResolver`) that wraps the default
resolver. When wired, the second `resolveShardId($entity)` call for the same class no longer
pays the `#[Sharding]` reflection cost; subsequent `resolveShardIdFromId($id, $fqcn)` and
`resolveShardIdFromCriteria($criteria, $fqcn)` calls also hit the cache pool. The decorator is
**off by default**. Enable it via the bundle config:

```yaml
doctrine_shard:
    resolver:
        cache:
            enabled: true
            pool_service_id: cache.app   # optional; required for actual cache lookups
```

When the configured cache pool throws (network partition, pool eviction, etc.) the decorator
re-raises — this matches the existing `HashShardStrategy::getCachedShard()` pattern. Disable
the decorator in environments where the upstream cache pool cannot be made reliably available
(rare; the project's default is no cache).

The decorator does NOT short-circuit the resolver's exception surface: every method routes
through `CacheItemPoolInterface::get($key, $defaultCallback)`, so the wrapped resolver's
behaviour (including `RuntimeException` for missing config, unknown strategy, missing key,
etc.) is preserved bit-for-bit on cache miss. On cache hit, the resolver is not invoked at
all and no reflection cost is paid.

## Related Contracts

- `docs/contracts/shard-resolver.md` — interface implemented.
- `docs/components/attribute-sharding.md` — config source.
- `docs/contracts/shard-strategy.md` — strategy dispatch.

## Source

- `src/Resolver/ShardResolver.php`
- `tests/Resolver/ShardResolverTest.php`
