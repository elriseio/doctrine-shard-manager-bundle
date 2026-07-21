# Contract: `ShardContextInterface`

## Purpose

Scoped callback API. Wraps resolver + connection manager + EM proxy into a single ergonomic
entry point for callers that want imperative, in-line shard selection.

## Signature

```php
namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\ORM\EntityManagerInterface;

interface ShardContextInterface
{
    public function withEntity(object $entity, callable $callback): mixed;
    public function withShard(string $shardId, callable $callback): mixed;
    public function getCurrentShardId(): ?string;
    public function getAvailableShards(): array;
}
```

## Callback Shape

```php
$context->withEntity($user, function (EntityManagerInterface $em, string $shardId): void {
    // $em is the EntityManager for the resolved shard
    // $shardId is the resolved shard id
});

$context->withShard('shard_3', function (EntityManagerInterface $em): void {
    // $em is the EntityManager for shard_3
});
```

Note: `withShard` callback receives only `$em`, while `withEntity` receives `$em, $shardId`.
This asymmetry is intentional — `withShard` already knows the id.

## Semantics

- The `currentShardId` field is set during the callback and reset to `null` in `finally`.
- Connection and EntityManager are switched BEFORE the callback runs.
- State is left as-is after the callback returns (the `finally` only clears `currentShardId`).

## Implementations

| Class | Notes |
|---|---|
| `ShardContext` | Default DI-shipped implementation. Final. |

## Test Obligations

- Callback receives correct EM and shard id.
- `getCurrentShardId` is `null` outside a callback.
- `finally` resets `currentShardId` even when the callback throws.

## Breaking-Change Rules

- Adding a new method: requires a default-body implementation.
- Changing callback signature (adding/removing arguments): breaking.

## Source

- `src/Contract/ShardContextInterface.php`
- `src/Context/ShardContext.php`
