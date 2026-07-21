# Component: `ShardContext`

## Purpose

Callback-scoping facade. Wraps `ShardResolver`, `ShardConnectionManager`, and `EntityManagerProxy`
into two ergonomic entry points:

- `withEntity($entity, $cb)` — resolve shard from entity, switch connection/EM, run callback.
- `withShard($shardId, $cb)` — switch to a known shard, run callback.

The `currentShardId` field is updated during the callback and cleared in the `finally` block,
so callers see a clean state after the call returns.

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `withEntity(object $entity, callable $cb): mixed` | entity + callback | callback's return value |
| `withShard(string $shardId, callable $cb): mixed` | shard id + callback | callback's return value |
| `getCurrentShardId(): ?string` | — | shard id during callback or `null` outside |
| `getAvailableShards(): array` | — | list of registered shard ids |

The callback signature is:

```php
function (EntityManagerInterface $em, string $shardId): mixed
```

`$em` is the `EntityManagerInterface` for the resolved shard; `$shardId` is the shard id.

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Context\ShardContext:
    arguments:
        $resolver: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface'
        $connectionManager: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface'
        $entityManagerProxy: '@Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface'
```

## Invariants

- `I-CTX1` — `currentShardId` is `null` outside a callback. Inside a callback it is the resolved id.
- `I-CTX2` — Connection and EM are switched to the resolved shard BEFORE the callback runs, and the
  state is left as-is after the callback returns (`finally` only resets `currentShardId`).
- `I-CTX3` — `withShard` does NOT consult the resolver; it assumes the caller already knows the
  correct shard id. Using `withShard` for an entity that should be resolved is a bug.
- `I-CTX4` — The class is `final`; no subclassing.
- `I-CTX5` — Process-local state; see `docs/architecture.md::I6` for concurrency caveat.

## Failure Modes

Failures from the resolver, connection manager, or EM proxy propagate unchanged. The `finally` block
MUST reset `currentShardId`; verify by inspection if adding new exception paths.

## Related Contracts

- `docs/contracts/shard-context.md` — interface implemented.
- `docs/components/resolver.md`, `manager-connection.md`, `manager-em-proxy.md` — partners.

## Source

- `src/Context/ShardContext.php`
