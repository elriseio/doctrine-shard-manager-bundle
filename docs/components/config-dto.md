# Component: Strategy Config DTOs

## Purpose

Strongly-typed, immutable configuration records for each shard strategy. Built by
`ShardConfigFactory` from the `doctrine_shard.shard.*` YAML subtree, then injected into the
strategy services.

## Inputs / Outputs

| DTO | Fields |
|---|---|
| `HashShardConfig` | `totalShards`, `shardPrefix`, `shardIndexOffset`, `cacheTtl` |
| `RangeShardConfig` | `rangeTable`, `shardIndexOffset`, `cacheTtl`, `shardPrefix` |
| `UuidShardConfig` | `totalShards`, `cacheTtl`, `shardIndexOffset`, `shardBits`, `shardPrefix` |

All DTOs are `final readonly class` — no mutation after construction.

## Configuration

Defaults (from `Configuration` node):

| Field | Default |
|---|---|
| `totalShards` (hash, uuid) | `1` |
| `shardIndexOffset` | `0` |
| `shardPrefix` | `shard_` |
| `shardBits` (uuid) | `4` |
| `cacheTtl` | `86400` (from top-level `cache_ttl`) |

## Invariants

- `I-D1` — `HashShardConfig::totalShards` and `UuidShardConfig::totalShards` MUST be `>= 1`; constructor throws `\InvalidArgumentException` otherwise.
- `I-D2` — `RangeShardConfig::rangeTable[*]['shard']` MUST be a non-empty string; constructor throws otherwise.
- `I-D3` — `UuidShardStrategy::totalShards <= (1 << shardBits)`; constructor throws otherwise.
- `I-D4` — DTOs are constructed exactly once at boot; downstream consumers MUST treat them as immutable.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| `totalShards < 1` | `\InvalidArgumentException` at DI compile time |
| Invalid range table | `\InvalidArgumentException` from `RangeShardConfig::__construct` |
| `totalShards` exceeds bit width (uuid) | `\InvalidArgumentException` from `UuidShardStrategy::__construct` |

## Related Contracts

- `docs/contracts/shard-strategy.md` — consumer.
- `docs/components/config-factory.md` — producer.

## Source

- `src/Config/Dto/HashShardConfig.php`
- `src/Config/Dto/RangeShardConfig.php`
- `src/Config/Dto/UuidShardConfig.php`
