# Component: `HashShardStrategy`

## Purpose

Hash-based shard selector. Maps a sharding key to a shard id using SHA-256 + modulo.
Suitable when the key has no natural ordering and even distribution matters.

## Inputs / Outputs

| Direction | Member | Description |
|---|---|---|
| Input (ctor) | `HashShardConfig $config` | Total shards, prefix, offset, TTL |
| Input (ctor) | `?CacheItemPoolInterface $cache` | PSR-6 cache; optional |
| Input (ctor) | `?LoggerInterface $logger` | PSR-3 logger; optional |
| Output | `resolveShardId(mixed $key, array $options): ?string` | shard id (`shard_<n>`) |

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy:
    tags: ['app.shard_strategy']
    arguments:
        $config: '@Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig'
```

YAML schema (`doctrine_shard.shard.hash`):

```yaml
hash:
  total_shards: 4
  shard_prefix: 'shard_'
  shard_index_offset: 0
  cache_ttl: 86400
```

## Algorithm

1. Normalize key (`AbstractShardStrategy::normalizeKey`).
2. Build cache key `shard_mapping_<md5(key)>`.
3. Cache hit → return cached shard.
4. Cache miss → compute:
   - `hash = unpack('P', substr(sha256(key), 0, 8))[1]`
   - `shardIndex = (abs(hash) % totalShards) + shardIndexOffset`
   - Return `shardPrefix.shardIndex`.
5. Cache the result with TTL.

## Invariants

- `I-H1` — Deterministic: same key always maps to the same shard id.
- `I-H2` — Cache failures are non-fatal — see `docs/architecture.md::I5`.
- `I-H3` — Empty / null keys raise `\InvalidArgumentException` (no shard for "nothing").
- `I-H4` — Resource keys raise `\InvalidArgumentException` via `normalizeKey`.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Cache pool throws on `getItem` | Caught, logged warning, fallback to direct compute |
| `null` / `''` / `'   '` key | `\InvalidArgumentException("Sharding key cannot be null or empty")` |
| Resource key | `\InvalidArgumentException` via `normalizeKey` |
| `totalShards < 1` | `\InvalidArgumentException` from `HashShardConfig::__construct` |

## Related Contracts

- `docs/contracts/shard-strategy.md` — interface implemented.
- `docs/components/strategy-base.md` — base helpers.

## Source

- `src/Strategy/HashShardStrategy.php`
- `tests/Strategy/HashShardStrategyTest.php`
