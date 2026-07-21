# Component: `ShardedRepository`

## Purpose

High-level facade that combines `ShardContext` and `ShardResolver` to provide read/write
operations that automatically select the correct shard. Designed for application code that does not
want to manage `withShard()`/`withEntity()` callbacks explicitly.

## Inputs / Outputs

| Method | Use case |
|---|---|
| `findOneById(mixed $id, string $entityClass, ?int $lockMode, ?int $lockVersion): ?object` | Find by primary key. |
| `findBy(array $criteria, string $entityClass, ?string $shardId): array` | Find by criteria; shard optional. |
| `findOneBy(array $criteria, string $entityClass, ?string $shardId): ?object` | Find one by criteria. |
| `persistToShard(object $entity): object` | Persist to the entity's shard. |
| `removeFromShard(object $entity): void` | Remove from the entity's shard. |
| `flushShard(object $entity): object` | Flush the entity's shard's EM. |

When `$shardId` is provided to `findBy` / `findOneBy`, the resolver is skipped — the caller is
asserting the shard id.

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Repository\ShardedRepository:
    arguments:
        $resolver: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface'
        $context: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface'
```

## Invariants

- `I-SR1` — `findOneById` always resolves via `ShardResolver::resolveShardIdFromId`.
- `I-SR2` — `findBy` / `findOneBy` resolve via `ShardResolver::resolveShardIdFromCriteria` when
  `$shardId` is null.
- `I-SR3` — `persistToShard`, `removeFromShard`, `flushShard` use `withEntity`, which extracts
  the key from the entity itself.
- `I-SR4` — Repository is `readonly class`; the contract is fixed at construction.

## Failure Modes

Same as the underlying resolver / context components. No new failure modes are introduced.

## Related Contracts

- `docs/contracts/sharded-repository.md` — interface implemented.

## Source

- `src/Repository/ShardedRepository.php`
- `tests/Repository/ShardedRepositoryTest.php`
