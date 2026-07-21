# Component: `#[Sharding]` Attribute

## Purpose

Declarative sharding metadata embedded directly on an entity class. Provides a single source of
truth for `strategy`, `key`, `shardCount`, and `ranges` without requiring YAML entries.

## Inputs / Outputs

| Direction | Member | Description |
|---|---|---|
| Input (constructor) | `strategy` (string) | One of `hash`, `range`, `uuid`. |
| Input (constructor) | `key` (string\|array) | Entity property/getter name to extract the sharding key from. Arrays enable composite keys. |
| Input (constructor) | `shardCount` (int) | Total number of shards (default `1`). |
| Input (constructor) | `ranges` (array) | Optional `[{min, max, shard}]` table for `range` strategy. |
| Output | n/a — pure data holder. |

## Configuration

Apply at the class level:

```php
use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;

#[Sharding(strategy: 'hash', key: 'userId', shardCount: 4)]
class User { /* ... */ }
```

## Invariants

- `I-A1` — Applied only at the class level (`Attribute::TARGET_CLASS`).
- `I-A2` — When `sharding_configs.<FQCN>` is also set in YAML, the YAML entry wins. The attribute
  is only consulted as a fallback.
- `I-A3` — `key` MUST be readable on the entity. The resolver tries `get<UcFirst>()` then
  `property_exists()`. Composite keys are extracted field-by-field.
- `I-A4` — `shardCount` and `ranges` are passed to the strategy as `options`. They are not
  validated at attribute instantiation — the strategy validates them at resolve time.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Cannot extract key (no getter, no property) | `RuntimeException("Cannot extract sharding key '<key>' from <FQCN>")` from `ShardResolver::extractSingleKey` |
| Missing both attribute and sharding_configs | `RuntimeException("No sharding config or attribute found for <FQCN>")` from `ShardResolver::getShardingConfig` |
| Unknown strategy name | `RuntimeException("Unknown sharding strategy: <name>")` from `ShardResolver::getStrategy` |

## Related Contracts

- `docs/contracts/shard-resolver.md` — primary consumer (`ShardResolver::resolveShardId`).
- `docs/contracts/shard-strategy.md` — strategy interface that consumes the config.

## Source

- `src/Attribute/Sharding.php`
