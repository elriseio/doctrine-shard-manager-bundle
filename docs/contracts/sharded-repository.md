# Contract: `ShardedRepositoryInterface`

## Purpose

High-level facade combining `ShardContext` and `ShardResolver`. Provides read/write operations
that automatically select the correct shard, sparing application code from managing
`withShard` / `withEntity` callbacks.

## Signature

```php
namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\DBAL\LockMode;

interface ShardedRepositoryInterface
{
    public function findOneById(
        mixed $id,
        string $entityClass,
        ?int $lockMode = null,
        ?int $lockVersion = null,
    ): ?object;

    public function persistToShard(object $entity): object;
    public function removeFromShard(object $entity): void;
    public function flushShard(object $entity): object;

    public function findBy(array $criteria, string $entityClass, ?string $shardId = null): array;
    public function findOneBy(array $criteria, string $entityClass, ?string $shardId = null): ?object;
}
```

## Semantics

| Method | Resolver entry point | Shard selection |
|---|---|---|
| `findOneById` | `resolveShardIdFromId` | Resolved; never caller-provided. |
| `findBy` / `findOneBy` | `resolveShardIdFromCriteria` (when `$shardId` is null) | Resolved or caller-provided. |
| `persistToShard` / `removeFromShard` / `flushShard` | `resolveShardId` (via `withEntity`) | Resolved from entity. |

When `$shardId` is provided to `findBy` / `findOneBy`, the caller asserts the shard and bypasses
the resolver. This is the escape hatch for cross-shard lookups when the caller knows the shard
ahead of time.

## Implementations

| Class | Notes |
|---|---|
| `ShardedRepository` | Default DI-shipped implementation. Readonly. Composes `ShardContext` + `ShardResolver`. |

## Test Obligations

- Each method MUST be tested with a mock `ShardContext` and `ShardResolver`.
- Caller-provided `$shardId` MUST bypass the resolver.

## Breaking-Change Rules

- Adding a new method: requires a default-body implementation.
- Removing a method: forbidden without a major version bump.
- Changing a parameter from required to optional is non-breaking.
- Changing return type: breaking.

## Source

- `src/Contract/ShardedRepositoryInterface.php`
- `src/Repository/ShardedRepository.php`
