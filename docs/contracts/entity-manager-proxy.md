# Contract: `EntityManagerProxyInterface`

## Purpose

ORM `EntityManagerInterface` registry keyed by shard id. Complements `ShardConnectionManagerInterface`
and is responsible for switching the active `EntityManager` to the resolved shard.

## Signature

```php
namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\ORM\EntityManagerInterface;

interface EntityManagerProxyInterface
{
    public function forShard(string $shardId): EntityManagerInterface;
    public function getCurrentEntityManager(): EntityManagerInterface;
    public function getEntityManagers(): array;
    public function getAvailableShards(): array;
}
```

## Semantics

| Method | Contract |
|---|---|
| `forShard(string $shardId): EntityManagerInterface` | Lookup + switch. Internally calls `ShardConnectionManager::switchToShard($id)` to keep connection and EM in sync. Throws `MissingEntityManagerException` on unknown id. |
| `getCurrentEntityManager(): EntityManagerInterface` | Returns the active EM. Throws if no `forShard` has happened. |
| `getEntityManagers(): array` | Returns the full map. Used by introspection tooling and the `shard:add` command. |
| `getAvailableShards(): array` | Returns registered shard ids (keys of `$entityManagers`). |

## Implementations

| Class | Notes |
|---|---|
| `EntityManagerProxy` | Default DI-shipped implementation. Final. Holds `$entityManagers` map (immutable). |

## Coordination with `ShardConnectionManager`

The proxy MUST be constructed with a `ShardConnectionManagerInterface` reference so that
`forShard` can call `switchToShard` for side-effect-free synchronization. Consumers MUST NOT
register the proxy without a connection manager.

## Test Obligations

- `forShard` throws on unknown id.
- `getCurrentEntityManager` throws before any `forShard`.
- `forShard` triggers `switchToShard` on the partner connection manager.

## Breaking-Change Rules

- Adding a new method: requires a default-body implementation.
- Removing a method: forbidden without a major version bump.

## Source

- `src/Contract/EntityManagerProxyInterface.php`
- `src/Manager/EntityManagerProxy.php`
