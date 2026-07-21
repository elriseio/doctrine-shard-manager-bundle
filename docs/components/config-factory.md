# Component: `ShardConfigFactory`

## Purpose

Builds the three strategy DTOs from the `doctrine_shard.shard` YAML parameter. Wired to DI with
the converted config injected.

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `createHashConfig(): HashShardConfig` | `config['hash']` (snake_case) | `HashShardConfig` |
| `createRangeConfig(): RangeShardConfig` | `config['range']` (snake_case) | `RangeShardConfig` |
| `createUuidConfig(): UuidShardConfig` | `config['uuid']` (snake_case) | `UuidShardConfig` |

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Config\ShardConfigFactory:
    arguments:
        $config: '%doctrine_shard.shard%'
```

## Invariants

- `I-CF1` — Factory is `final readonly class`; cannot be mutated post-construction.
- `I-CF2` — Each `create*Config` call is idempotent — calling twice produces equal DTOs.
- `I-CF3` — Three DTOs are produced exactly once per process boot. Re-construction is possible
  but consumers should treat the DI-provided instances as canonical.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Invalid value in YAML (e.g., `totalShards: 0`) | `\InvalidArgumentException` from the DTO constructor at DI compile time |

## Related Contracts

- `docs/components/config-dto.md` — output consumers.

## Source

- `src/Config/ShardConfigFactory.php`
