# Contract: `ShardConnectionManagerInterface`

## Purpose

DBAL `Connection` registry keyed by shard id. Provides connection lookup plus a "current connection"
cursor for downstream code that needs to read the active shard.

## Signature

```php
namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\DBAL\Connection;

interface ShardConnectionManagerInterface
{
    public function getConnectionForShard(string $shardId): Connection;
    public function switchToShard(string $shardId): void;
    public function getCurrentConnection(): Connection;
}
```

## Semantics

| Method | Contract |
|---|---|
| `getConnectionForShard(string $shardId): Connection` | Lookup by id. Throws `MissingShardConnectionException` if unknown. |
| `switchToShard(string $shardId): void` | Switches the internal "current" cursor. Idempotent. Throws on unknown id. |
| `getCurrentConnection(): Connection` | Returns the active connection. Throws `MissingShardConnectionException` if no switch has happened. |

## Implementations

| Class | Notes |
|---|---|
| `ShardConnectionManager` | Default DI-shipped implementation. Final. Holds `$connections` map (immutable). |

## Coordination with `EntityManagerProxy`

`ShardConnectionManager::switchToShard($id)` and `EntityManagerProxy::forShard($id)` MUST agree
on the existence of `$id`. The bundle ships them as independent services; consumers must register
the same set of shard ids in both. See `docs/architecture.md::I4`.

## Test Obligations

- `getConnectionForShard` throws on unknown id.
- `getCurrentConnection` throws before any switch.
- `switchToShard` is idempotent.

## Breaking-Change Rules

- Adding a new method: requires a default-body implementation.
- Removing a method: forbidden without a major version bump.

## Source

- `src/Contract/ShardConnectionManagerInterface.php`
- `src/Manager/ShardConnectionManager.php`
