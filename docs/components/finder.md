# Component: `ShardedFinder`

## Purpose

Read-only helper that fans a query out to multiple shards and yields results via a
`Generator`. Owned by the bundle; consumers do not open-code the fan-out loop.

`ShardedFinder` is **read-only and non-transactional**. It does NOT promise
linearizable ordering across shards. It bypasses `ShardContext::withShard` (write-path
state machine) and resolves each shard's `Connection` directly via
`ShardConnectionManager::getConnectionForShard($id)`.

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `__construct(ShardConnectionManagerInterface $connectionManager, ?EventDispatcherInterface $eventDispatcher = null, bool $defaultReplicaAware = false)` | connection manager + optional dispatcher + replica-aware default | n/a |
| `find(callable $query, array $shardIds, bool $replicaAware = false): \Generator` | per-shard query callable + shard id list + replica-aware flag | lazy `\Generator<mixed>` yielding one row at a time |

The `$query` callable signature is `function (Connection $conn): iterable<mixed>`.
It receives the shard's `Connection` and returns any iterable (typically a
`\Generator` from `Connection::iterateAssociative()`, an `array` for small
materialized results, or a custom DBAL wrapper).

The `$shardIds` argument is a `list<string>` — the shard ids to fan out to, in
iteration order. The caller is responsible for resolving these via
`ShardStrategyInterface::resolveShardId()` (or any strategy). `ShardedFinder` does
not consult the strategy itself.

The `$replicaAware` flag (Wave 9 / ADR-0009) enables read-replica routing when true.
Per-call override takes precedence over the constructor `$defaultReplicaAware`.
Emits `ReplicaSelectedEvent`, `ReplicaUnreachableEvent`, and `ReplicaFallbackEvent`
on the injected `EventDispatcherInterface`. When `false` (default), the
primary-only path is preserved unchanged.

## Configuration

```yaml
doctrine_shard:
    finder:
        replica_aware: false   # default; set true to enable replica routing globally

# The ShardedFinder service definition picks up the YAML key via the bundle's
# DI extension (applyFinderWiring -> $defaultReplicaAware).
```

`ShardedFinder` may also be wired manually:

```yaml
Elrise\Bundle\DoctrineShardManager\Finder\ShardedFinder:
    arguments:
        $connectionManager: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface'
        $eventDispatcher: '@event_dispatcher'
        $defaultReplicaAware: true
```

## Invariants

- `I-SF1` — `find()` is read-only: it MUST NOT execute write queries on any shard.
- `I-SF2` — `find()` does NOT mutate `ShardContext::$currentShardId`. The bypass is
  intentional (see ADR-0004 §Q1) — concurrent write paths in the same worker are
  unaffected by `ShardedFinder` calls.
- `I-SF3` — `find()` yields rows in **shard enumeration order** with each shard's
  query result order preserved. NOT linearizable across shards. Callers needing
  cross-shard ordering must sort after collection.
- `I-SF4` — `find()` throws on first shard failure (connection resolution OR query
  execution). The thrown exception carries the shard id and the original cause as
  `$previous`.
- `I-SF5` — `find()` is strategy-agnostic: any `ShardStrategyInterface`
  implementation can produce the `$shardIds` list. `ShardedFinder` itself does not
  depend on `ShardStrategyInterface`.
- `I-SF6` — `find()` memory usage is bounded by the largest single-shard result
  set (the generator holds one row at a time across the fan-out).

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Empty `$shardIds` | `\Generator` is returned without yielding — no exception, no rows. Empty input is a no-op. |
| Connection resolution failure (shard id not configured) | `\RuntimeException("ShardedFinder failed on shard '<id>' during connection resolution: <original-message>")`, `$previous` set |
| Query execution failure on any shard | `\RuntimeException("ShardedFinder failed on shard '<id>' during query: <original-message>")`, `$previous` set |
| Per-shard result iterable throws mid-iteration | Same exception path as query-execution failure (caller's iterator throwing is treated as a query failure) |
| Caller breaks out of `foreach` early | Generator is closed cleanly; remaining shards' queries are NOT executed (lazy) |

## Worked Example

```php
use Elrise\Bundle\DoctrineShardManager\Finder\ShardedFinder;
use Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;

// 1. Resolve shard ids via the strategy (caller's responsibility).
$strategy = $container->get(HashShardStrategy::class);
$shardIds = [];
foreach ($candidateKeys as $key) {
    $shardIds[] = $strategy->resolveShardId($key, ['shardCount' => 16]);
}
$shardIds = array_values(array_unique($shardIds));

// 2. Fan out a SELECT across the candidate shards.
$finder = $container->get(ShardedFinder::class);
$rows = $finder->find(
    query: static function ($conn) use ($tenantId) {
        return $conn->iterateAssociative(
            'SELECT id, email FROM users WHERE tenant_id = ?',
            [$tenantId],
        );
    },
    shardIds: $shardIds,
);

// 3. Consume lazily; caller may break early.
$collected = [];
foreach ($rows as $row) {
    if ($row['email'] === $targetEmail) {
        $collected[] = $row;
        break; // generator closes cleanly; remaining shards skipped
    }
}
```

## Out of Scope (deferred to follow-up ADRs)

- **Parallel fan-out via Fibers** — `ADR-0006` candidate. Depends on
  `ext-fiber` adoption and DBAL-3.3 / DBAL-4.x concurrency-safety guarantees.
- **Partial-results `Result<T>` value object** — deferred; consumers wrap `find()`
  in their own try/catch if they need best-effort semantics.
- **`findEager()` thin wrapper** — deferred; consumers use
  `iterator_to_array($finder->find(...))` if they need eager materialization.

## Related Contracts

- `docs/contracts/sharded-finder.md` — proposed interface (informational; the v1
  helper is a concrete `final` class, not an interface).
- `docs/adr/0004-cross-shard-read-coordinator.md` — decision document.

## Source

- `src/Finder/ShardedFinder.php` (added by DE-017, extended by DE-022)
- `src/Manager/ShardConnectionManager.php` (resolved per shard; replica-aware descriptor added by DE-022)
- `src/Resolver/ShardResolverConnectionConfig.php` (per-shard connection shape, DE-022)
- `src/Event/ReplicaSelectedEvent.php` (DE-022)
- `src/Event/ReplicaUnreachableEvent.php` (DE-022)
- `src/Event/ReplicaFallbackEvent.php` (DE-022)
- `src/Context/ShardContext.php` (bypassed intentionally — see ADR-0004 §Q1)
- `docs/architecture.md::I6` (re-entrancy invariant honored)
- `docs/adr/0004-cross-shard-read-coordinator.md`
- `docs/adr/0009-admin-cli-replica-routing.md`
