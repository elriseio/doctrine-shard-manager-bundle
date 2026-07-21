# Component: `ShardConnectionManager`

## Purpose

DBAL `Connection` registry keyed by shard id. Holds the current "active" connection so that
downstream code (or other components) can request the connection for the shard they are working with.

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `getConnectionForShard(string $shardId): Connection` | shard id | Doctrine `Connection` |
| `switchToShard(string $shardId): void` | shard id | mutates internal state |
| `getCurrentConnection(): Connection` | — | currently active connection |

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager:
```

`$connections` is injected as an `array<string, Connection>` map (typically the `connections` YAML
parameter under `doctrine_shard`). The map is provided by the consumer application, not by the bundle.

## Invariants

- `I-CM1` — `$connections` is immutable after construction (`readonly`).
- `I-CM2` — `getCurrentConnection` raises if no shard was ever switched to; the manager does NOT
  default to the first available shard.
- `I-CM3` — `switchToShard` is idempotent — switching to the same shard twice yields the same state.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Unknown shard id | `MissingShardConnectionException("Connection for shard '<id>' not found.")` |
| `getCurrentConnection` before any switch | `MissingShardConnectionException("No shard is currently selected.")` |

## Related Contracts

- `docs/contracts/shard-connection-manager.md` — interface implemented.

## Source

- `src/Manager/ShardConnectionManager.php`
