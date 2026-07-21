# Component: `AbstractShardStrategy`

## Purpose

Shared base for every shard strategy. Provides two helpers that concrete strategies need:

1. `resolveShardIndexFromId` — parses a shard id like `shard_3` into the numeric index `3`,
   honoring `shardPrefix` and `shardIndexOffset`.
2. `defaultCacheKey` / `normalizeKey` — deterministic cache-key derivation from any
   scalar / array / stringifiable key.

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `resolveShardIndexFromId(string $shardId, string $shardPrefix, int $shardIndexOffset): int` | resolved shard id | numeric index |
| `defaultCacheKey(mixed $key, string $prefix): string` | sharding key | `prefix.md5(normalizeKey(key))` |
| `normalizeKey(mixed $key): string` | any key | canonical string form |

## Configuration

Abstract — not registered in DI. Concrete subclasses inherit these helpers.

## Invariants

- `I-AS1` — Cache keys are deterministic: `getCacheKey($k) === getCacheKey($k)` for any `$k`.
- `I-AS2` — `resolveShardIndexFromId` MUST throw `\RuntimeException` when the id does not
  start with `shardPrefix`, when the trailing segment is non-numeric, or when the resulting
  index is negative after offset subtraction.
- `I-AS3` — `normalizeKey` accepts scalars, arrays, and objects with `__toString`; everything
  else throws `\InvalidArgumentException`.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Empty prefix in `resolveShardIndexFromId` | Returns `-1` (sentinel for "no prefix") |
| Non-numeric shard id | `\RuntimeException("Shard ID '<id>' does not end with numeric index")` |
| Negative index after offset | `\RuntimeException("Shard index '<n>' is below offset <offset>")` |
| Resource as key | `\InvalidArgumentException("Unsupported sharding key type: resource")` |

## Related Contracts

- `docs/contracts/shard-strategy.md` — interface all concrete strategies implement.

## Public API

The Public API of this component is locked by ADR-0002
(`docs/adr/0002-shard-strategy-extensibility.md`). This section is the canonical
inventory; any change to a `@public-helper` member requires a deprecation cycle and an
ADR revision.

### Public (consumers may rely on)

| Member | Visibility | Stability | Notes |
|---|---|---|---|
| `AbstractShardStrategy` (the class itself) | `abstract` | Stable; new `protected` helpers are non-breaking | Consumers MAY extend this class (recommended). Adding new `protected` methods is non-breaking. |
| `AbstractShardStrategy::resolveShardIndexFromId(string $shardId, string $shardPrefix, int $shardIndexOffset): int` | `protected` | Stable | Helper for parsing `shard_<n>`-style ids. Throws `\RuntimeException` on parse failure; returns `-1` for empty prefix (sentinel). |
| `AbstractShardStrategy::defaultCacheKey(mixed $key, string $prefix): string` | `protected` | Stable | Builds `prefix.md5(normalizeKey(key))`. Deterministic per `I-AS1`. |
| `AbstractShardStrategy::normalizeKey(mixed $key): string` | `protected` | Stable | Stringifies scalars, `__toString`-able objects, and arrays (via JSON). Throws `\InvalidArgumentException` on unsupported types. |

### Internal (NOT public API)

| Member | Reason |
|---|---|
| Concrete strategies (`HashShardStrategy`, `RangeShardStrategy`, `UuidShardStrategy`) | Reference implementations. Consumers MUST NOT type-hint against them — use `ShardStrategyInterface`. May change between minor versions. |
| Private members of `AbstractShardStrategy` (none currently, but the rule applies if added) | Private is private; consumers cannot reach in. |
| `ShardResolver::strategies` map (direct mutation) | Consumers register via the `app.shard_strategy` service tag, not by mutating the resolver's internal map. |

### Extension contract

Consumers writing a custom strategy:

1. **Implement `ShardStrategyInterface`** — directly or by extending
   `AbstractShardStrategy` (recommended).
2. **Tag the service with `app.shard_strategy`** in `services.yaml`.
3. **Bind the strategy name** in `ShardResolver`'s `$strategies` constructor argument
   via the consumer's own `services.yaml` or a compiler pass.
4. **Implement deterministic `resolveShardId`** — same input must produce same output
   for the lifetime of the request (or process, if the strategy caches).

A worked example and the full error-semantics table live in
`docs/adr/0002-shard-strategy-extensibility.md`. The Service Wiring pattern is in
`docs/contracts/shard-strategy.md::Service Wiring`.

### Error semantics (summary; full table in ADR-0002)

| Method | On invalid input | On missing data | On infrastructure failure |
|---|---|---|---|
| `resolveShardId` | throws `\InvalidArgumentException` | throws `\RuntimeException` | throws `\RuntimeException` |
| `resolveShardIndex` | throws `\InvalidArgumentException` | throws `\RuntimeException` | throws `\RuntimeException` |
| `getCacheKey` | throws `\InvalidArgumentException` | n/a | throws `\RuntimeException` |
| `getTotalShards` | n/a | throws `\RuntimeException` if not configured | n/a |
| `resolveShardIndexFromId` (helper) | throws `\RuntimeException` on parse failure | returns `-1` for empty prefix | n/a |
| `normalizeKey` (helper) | throws `\InvalidArgumentException` for unsupported types | n/a | n/a |

`ShardResolver::resolve` propagates strategy exceptions verbatim — it does NOT
swallow, wrap, or log them. See `docs/RUNBOOK.md` for the existing failure modes
(`Unknown sharding strategy`, `No shard for key`, etc.).

## Source

- `src/Strategy/AbstractShardStrategy.php`
- `docs/adr/0002-shard-strategy-extensibility.md` (canonical Public API contract)
