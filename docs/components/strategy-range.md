# Component: `RangeShardStrategy`

## Purpose

Range-table shard selector. Maps a numeric or datetime sharding key to a shard id by binary-searching
the configured range table. Suitable for time-series partitioning or numeric bucketing.

## Inputs / Outputs

| Direction | Member | Description |
|---|---|---|
| Input (ctor) | `RangeShardConfig $config` | Range table, prefix, offset, TTL |
| Input (ctor) | `?CacheItemPoolInterface $cache` | PSR-6 cache; optional |
| Input (ctor) | `?LoggerInterface $logger` | PSR-3 logger; optional |
| Output | `resolveShardId(mixed $key, array $options): ?string` | shard id (e.g. `logs_2025_h1`) |

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy:
    tags: ['app.shard_strategy']
    arguments:
        $config: '@Elrise\Bundle\DoctrineShardManager\Config\Dto\RangeShardConfig'
```

YAML schema (`doctrine_shard.shard.range`):

```yaml
range:
  shard_prefix: 'shard_'
  shard_index_offset: 0
  cache_ttl: 86400
  range_table:
    - { min: 0,         max: 1704067200,  shard: 'shard_2023' }
    - { min: 1704067201, max: 1735689600,  shard: 'shard_2024' }
    - { min: 1735689601, max: null,        shard: 'shard_current' }
```

`min` and `max` accept integers or ISO-8601 strings; `null` means `-INF` / `+INF`.

## Algorithm

1. Validate key (numeric / `DateTimeInterface` / parsable string) → integer timestamp.
2. Cache lookup via `range_shard_<md5(key)>`.
3. Cache miss → binary-search the sorted, non-overlapping range table.
4. Return matching shard id.

## Invariants

- `I-R1` — Ranges MUST NOT overlap; constructor / `initializeRanges` validates this.
- `I-R2` — Each range MUST have `min <= max`; constructor validates.
- `I-R3` — Each shard id MUST be a non-empty string; constructor validates.
- `I-R4` — Keys are coerced to integer timestamps via `validateKey`.
- `I-R5` — Cache failures are non-fatal — fallback to binary search.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Overlapping ranges | `\InvalidArgumentException` from `checkRangeOverlaps` at construction |
| `min > max` | `\InvalidArgumentException` from `initializeRanges` |
| Non-numeric, non-datetime key | `\InvalidArgumentException("Key must be numeric, datetime, or parsable date string")` |
| Key falls outside all ranges | `\RuntimeException("No shard for key <key>")` from `findShard` |
| Cache pool throws | Caught, logged, fallback to direct compute |

## Related Contracts

- `docs/contracts/shard-strategy.md` — interface implemented.
- `docs/components/strategy-base.md` — base helpers.

## Source

- `src/Strategy/RangeShardStrategy.php`
- `tests/Strategy/RangeShardStrategyTest.php`
