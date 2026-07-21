# Contract: `ShardedFinder` (Proposed v1)

## Purpose

This contract doc captures the **proposed v1 surface** of the read-only
`ShardedFinder` helper introduced by ADR-0004
(`docs/adr/0004-cross-shard-read-coordinator.md`, accepted 2026-07-21).

In v1, `ShardedFinder` is shipped as a `final` class with one public method
(`find()`). No interface is introduced in v1 because there is no second
implementation candidate; if a follow-up ADR introduces an interface (e.g., for
mocking or alternate fan-out strategies), this doc will be revised.

The contract below is the **canonical reference** for consumers and for the
implementation follow-up (`DE-017`).

## Signature (v1)

```php
namespace Elrise\Bundle\DoctrineShardManager\Finder;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager;

final class ShardedFinder
{
    public function __construct(
        private ShardConnectionManager $connectionManager,
    ) {}

    /**
     * Fan a query out to multiple shards and yield results lazily.
     *
     * @template T
     * @param callable(Connection): iterable<T> $query
     *        Per-shard query. Receives the shard's Connection; returns any
     *        iterable (Generator, array, etc.). MUST be read-only.
     * @param list<string> $shardIds
     *        Shard ids to fan out to, in iteration order. Caller resolves
     *        these via ShardStrategyInterface (or any other means);
     *        ShardedFinder does not consult a strategy itself.
     * @return \Generator<int, T, mixed, void>
     *         Lazy generator; yields one row at a time across the fan-out.
     *         Empty $shardIds returns an empty generator without yielding.
     */
    public function find(callable $query, array $shardIds): \Generator
    {
        // ...
    }
}
```

## Semantics

| Property | Contract |
|---|---|
| Read-only | `find()` MUST NOT execute write queries on any shard. The `$query` callable MUST be read-only. Violations are the caller's responsibility; `ShardedFinder` does not enforce. |
| Non-transactional | `find()` does NOT wrap the fan-out in a transaction. Each shard's query is executed independently. |
| Ordering | Rows are yielded in shard enumeration order (the order of `$shardIds`) with each shard's query result order preserved. NOT linearizable across shards. |
| Strategy | `ShardedFinder` is strategy-agnostic. The caller resolves shard ids via `ShardStrategyInterface` (or any other means). `ShardedFinder` does not depend on `ShardStrategyInterface`. |
| Concurrency | Sequential in v1 (each shard queried one after the other). Parallel fan-out via Fibers is deferred to a follow-up ADR. |
| Memory | Bounded by the largest single-shard result set. The generator holds one row at a time across the fan-out. Per-shard memory is the caller's responsibility (`$query` may itself return a generator). |
| Failure mode | `find()` throws on first shard failure. The thrown exception carries the shard id and the original cause as `$previous`. Empty `$shardIds` is a no-op (empty generator returned). |
| State | `find()` does NOT mutate `ShardContext::$currentShardId`. The bypass is intentional (write-path state machine is for write paths; `ShardedFinder` is read-only and stateless). |
| Caller short-circuit | `foreach { ... break; }` closes the generator cleanly; remaining shards' queries are NOT executed. |

## Error Semantics

| Failure | Surfaced as |
|---|---|
| Empty `$shardIds` | `\Generator` returned without yielding — no exception |
| Connection resolution failure | `\RuntimeException("ShardedFinder failed on shard '<id>' during connection resolution: <original-message>")`, `$previous` set |
| Query execution failure on any shard | `\RuntimeException("ShardedFinder failed on shard '<id>' during query: <original-message>")`, `$previous` set |
| Per-shard iterable throws mid-iteration | Same as query-execution failure |

This matches the bundle's throw-based error semantics table in
`docs/components/strategy-base.md::Error semantics` (per ADR-0002): the bundle does
NOT swallow, wrap, or log exceptions internally — `ShardedFinder` re-throws with
shard-context framing and the original cause.

## Usage

```php
$finder = $container->get(ShardedFinder::class);

$rows = $finder->find(
    query: static fn($conn) => $conn->iterateAssociative('SELECT id, email FROM users WHERE tenant_id = ?', [$tenantId]),
    shardIds: $shardIds, // list<string>, resolved by the caller
);

foreach ($rows as $row) {
    // ...
}
```

Full worked example in `docs/components/finder.md::Worked Example`.

## Breaking-Change Rules

- Adding new optional parameters to `find()`: non-breaking (existing callers keep
  working).
- Changing the return type from `\Generator` to anything else: BREAKING. Consumers
  rely on lazy evaluation.
- Adding a new public method to `ShardedFinder`: non-breaking.
- Removing `find()` or changing its semantics: forbidden without a major version
  bump.
- Replacing `ShardedFinder` with an interface + alternative implementations:
  non-breaking at the consumer level (consumers type-hint against the class), but
  requires a deprecation cycle on the concrete class if a future interface is
  introduced.

## Test Obligations

- `find()` with empty `$shardIds` returns empty generator without yielding.
- `find()` with N shards yields rows in shard enumeration order with per-shard
  query result order preserved.
- `find()` throws with `$previous` set when connection resolution fails.
- `find()` throws with `$previous` set when a per-shard query throws.
- Caller's `break` in `foreach` closes the generator cleanly; remaining shards'
  queries are NOT executed (verify via a counter on the per-shard query callable).
- `find()` does NOT mutate `ShardContext::$currentShardId` (verify via direct
  inspection of `ShardContext` state before / after `find()`).

## Source

- `docs/adr/0004-cross-shard-read-coordinator.md` — decision document
- `docs/components/finder.md` — component doc with worked example
- `src/Manager/ShardConnectionManager.php` — per-shard connection resolution
- `src/Context/ShardContext.php` — bypassed intentionally (write-path state machine)
