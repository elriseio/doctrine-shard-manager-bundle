# Component: `ShardResolverListener`

> **Status: deprecated** as of v1.0. Wired out of `services.yaml` (see commented block at the
> bottom of `Resources/config/services.yaml`). Kept for backward compatibility with consumers that
> reference the class directly.

## Purpose

Doctrine event-listener adapter that switches the active shard connection on `prePersist`,
`preUpdate`, `preRemove`. Originally the primary public surface; replaced by `ShardedRepository`
and `ShardContext`.

## Inputs / Outputs

| Event | Action |
|---|---|
| `prePersist` | Resolve shard id from entity, switch connection. |
| `preUpdate` | Same as `prePersist`. |
| `preRemove` | Same as `prePersist`. |

The listener does NOT persist or remove entities — it only switches the connection so that the
Doctrine UnitOfWork writes to the right shard.

## Why deprecated

The listener couples shard selection to Doctrine's event lifecycle, which makes it impossible to
query a different shard from the one currently bound. `ShardedRepository` and `ShardContext` give
callers explicit control over shard selection, which is the recommended path.

The class is kept for code that has already wired it; new code should use the higher-level facade.

## Configuration

```yaml
# services.yaml — keep commented unless legacy support is required
Elrise\Bundle\DoctrineShardManager\Listener\ShardResolverListener:
    arguments:
        $shardResolver: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface'
        $connectionManager: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface'
    tags:
        - { name: doctrine.event_listener, event: prePersist }
```

## Invariants

- `I-L1` — Listener is `final readonly class`.
- `I-L2` — Failures inside `switchToCorrectShard` are re-raised as `\RuntimeException` with the
  original exception as previous.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Resolver raises | `\RuntimeException("Failed to resolve shard")` with the original as previous |

## Migration

For new code, use `ShardedRepository::persistToShard()` / `removeFromShard()` / `flushShard()`,
or wrap imperative work in `ShardContext::withEntity()` / `withShard()`.

## Source

- `src/Listener/ShardResolverListener.php`
