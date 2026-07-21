# Component: `UuidShardStrategy`

## Purpose

UUIDv7-embedded shard selector. The shard number is encoded directly into the UUIDv7 `clock_seq_low`
byte, so shard selection is O(1) and does not require a separate lookup table.

## Inputs / Outputs

| Direction | Member | Description |
|---|---|---|
| Input (ctor) | `UuidShardConfig $config` | Total shards, prefix, offset, bit width, TTL |
| Input (ctor) | `?CacheItemPoolInterface $cache` | PSR-6 cache; optional |
| Input (ctor) | `?LoggerInterface $logger` | PSR-3 logger; optional |
| Output | `resolveShardId(string $uuid): string` | shard id (`shard_<n>`) |
| Output | `generateUuidWithShard(int $shardIndex): string` | UUIDv7 with embedded shard |

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy:
    tags: ['app.shard_strategy']
    arguments:
        $config: '@Elrise\Bundle\DoctrineShardManager\Config\Dto\UuidShardConfig'
```

YAML schema (`doctrine_shard.shard.uuid`):

```yaml
uuid:
  total_shards: 16
  shard_prefix: 'shard_'
  shard_index_offset: 0
  shard_bits: 4     # 4 bits -> 16 max shards
  cache_ttl: 86400
```

## Algorithm

1. Validate UUIDv7 format: `/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i`.
2. Cache lookup via `uuid_shard_<md5(key)>`.
3. Cache miss → read byte 9 (`clock_seq_low`), apply mask `(1 << shardBits) - 1`, use as `shardIndex`.
4. Validate `shardIndex < totalShards`; raise if not.
5. Return `shardPrefix.shardIndex`.

`generateUuidWithShard($n)` constructs a fresh UUIDv7 with the shard index embedded in the low byte
of `clock_seq_low`, leaving the rest of the bits random.

## Invariants

- `I-U1` — `1 <= shardBits <= 8`. Constructor throws otherwise.
- `I-U2` — `totalShards <= (1 << shardBits)`. Constructor throws otherwise.
- `I-U3` — UUID MUST be a valid UUIDv7 string. Non-conforming inputs raise `\InvalidArgumentException`.
- `I-U4` — Extracted `shardIndex` MUST be `< totalShards`. Larger values raise `\RuntimeException`.
- `I-U5` — `generateUuidWithShard` MUST produce a UUIDv7 whose `clock_seq_low` low bits equal the input index.
- `I-U6` — Cache failures are non-fatal — fallback to direct compute.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| `shardBits` outside `[1, 8]` | `\InvalidArgumentException` from `UuidShardStrategy::__construct` |
| `totalShards > 2^shardBits` | `\InvalidArgumentException` from `UuidShardStrategy::__construct` |
| Invalid UUID format | `\InvalidArgumentException("Expected valid UUIDv7 string as key")` |
| Extracted index >= totalShards | `\RuntimeException("Shard index <n> exceeds configured shard count <m>")` |
| `generateUuidWithShard` invalid index | `\InvalidArgumentException` |
| Cache pool throws | Caught, logged, fallback to direct compute |

## Related Contracts

- `docs/contracts/shard-strategy.md` — interface implemented.
- `docs/components/strategy-base.md` — base helpers.

## Source

- `src/Strategy/UuidShardStrategy.php`
- `tests/Strategy/UuidShardStrategyTest.php`
