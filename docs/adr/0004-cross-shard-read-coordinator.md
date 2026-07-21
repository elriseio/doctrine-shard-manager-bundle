---
project_slug: shard-manager
doc_slug: adr_0004_cross_shard_read_coordinator
doc_type: adr
applicable_roles: [architect, developer, consumer]
version: 1
summary: "Introduce a read-only `ShardedFinder` helper that fans a query out to multiple shards and merges results via a generator. Read-only and non-transactional; does NOT promise linearizable ordering. Bypasses `ShardContext::withShard` (stateless read path). Throws on first shard failure (consistent with the rest of the bundle's throw-based error semantics per ADR-0002). Strategy-compatible with any deterministic strategy; does NOT require a specific shard count or strategy shape."
source_artifacts:
  - src/Context/ShardContext.php (write-path withShard state machine; bypassed here)
  - src/Manager/ShardConnectionManager.php (resolved via getConnectionForShard per shard)
  - src/Strategy/AbstractShardStrategy.php (strategy-agnostic fan-out)
  - src/Contract/ShardStrategyInterface.php (strategy contract)
  - docs/architecture.md::I6 (ShardContext re-entrant on thread/coroutine only)
  - docs/components/finder.md (component doc, added)
  - docs/contracts/sharded-finder.md (contract doc, added)
  - docs/ROADMAP.md::Wave 4 (this ADR is Wave 4's decision)
tags: [adr, wave_4, sharded_finder, read_only, fan_out, generator, bounded_defaults, stateless, throw_semantics]
---

# ADR-0004: Cross-Shard Read Coordinator (`ShardedFinder`)

## Status

Accepted. Implementation follow-up filed at
`Issues/open/developer/DE-017_wave4_sharded_finder_implementation.md`. Approval
date: 2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + bounded-default resolution of three blocking open
  questions)
- developer (implementation, DE-017)

## Context

The bundle ships per-shard read paths (`ShardedRepository::findOneById`) and write
paths (`ShardContext::withShard` callback). For consumers who need to **read across
multiple shards and merge results** — for example, "find all entities matching this
criterion regardless of which shard they live on" — there is no first-class API
today. Consumers currently have to:

1. Resolve the shard ids themselves (using a `ShardStrategy`).
2. Iterate shards in a loop, calling `ShardConnectionManager::getConnectionForShard`
   for each.
3. Run the query per shard, accumulating results in application code.

This works but is open-coded in every consumer and skips the bundle's documented
invariants. The bundle's `docs/architecture.md::I6` says `ShardContext` is
re-entrant on thread / coroutine only and assumes single-flight semantics per worker.
The fan-out use case is **read-only, stateless, and parallel-safe** — it does not
fit `withShard`'s write-path state machine.

Wave 4 of the roadmap plans a `ShardedFinder` helper to own this fan-out. The
architect must design the contract before the developer implements.

## Decision

Introduce a new read-only helper `ShardedFinder` that fans a query out to multiple
shards and yields results via a `Generator`. Three open questions block the ADR; the
architect resolves each with a bounded default and documents the rationale.

### Q1 — `ShardContext::withShard` or bypass?

**Decision: bypass.**

`ShardContext::withShard` is a write-path state machine. It sets
`ShardContext::$currentShardId` for the duration of a callback, then restores. The
fan-out use case is read-only and stateless — there is no current-shard concept for
a multi-shard read. Routing `ShardedFinder` through `withShard` would (a) require
serializing shard-by-shard inside a series of nested callbacks, defeating the
parallel-fan-out semantics, and (b) race against any concurrent write path in the
same worker (per `I6`).

`ShardedFinder` instead resolves each shard's `Connection` directly via
`ShardConnectionManager::getConnectionForShard($id)` and runs the query on that
connection without mutating any shared state. The implementation may parallelize
internally (Fibers, `proc_open` workers, or a future async pattern) without
contention on `ShardContext`.

### Q2 — generator or eager array?

**Decision: generator (lazy).**

`ShardedFinder::find()` returns `\Generator<mixed>` (the row shape is strategy-
specific — see `docs/components/finder.md`). Lazy evaluation:

- Lower peak memory for large result sets — caller pulls one row at a time.
- Caller can short-circuit: `foreach ($finder->find() as $row) { if (...) break; }`
  stops the underlying queries cleanly (the generator's `return` propagates).
- Consistent with PHP standard library patterns (`Generator` is the canonical lazy
  primitive).

A future `findEager()` method may be added as a thin wrapper around
`iterator_to_array($finder->find())` if consumers explicitly need eager
materialization. That is deferred.

### Q3 — throw on partial failures or accumulate?

**Decision: throw on first shard failure.**

`ShardedFinder::find()` propagates the first strategy / query exception verbatim
with shard-context framing (e.g.,
`\RuntimeException("ShardedFinder failed on shard '<id>': <original-message>")`).
This matches the bundle's throw-based error semantics table in
`docs/components/strategy-base.md::Error semantics` (per ADR-0002): the resolver
does NOT swallow, wrap, or log strategy exceptions.

Accumulating failures in a `Result<T>` value object would require introducing a new
value-object pattern across the bundle. That is scope creep for Wave 4. If a future
consumer needs partial results, the follow-up ADR is filed in the `Follow-up`
section below.

### Concrete contract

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
     * @template T
     * @param callable(Connection): iterable<T> $query
     * @param list<string> $shardIds
     * @return \Generator<int, T, mixed, void>
     */
    public function find(callable $query, array $shardIds): \Generator
    {
        if ([] === $shardIds) {
            return;
        }

        foreach ($shardIds as $shardId) {
            try {
                $connection = $this->connectionManager->getConnectionForShard($shardId);
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    "ShardedFinder failed on shard '$shardId' during connection resolution: " . $e->getMessage(),
                    0,
                    $e,
                );
            }

            try {
                $rows = $query($connection);
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    "ShardedFinder failed on shard '$shardId' during query: " . $e->getMessage(),
                    0,
                    $e,
                );
            }

            foreach ($rows as $row) {
                yield $row;
            }
        }
    }
}
```

Contract properties:

1. **Read-only and non-transactional.** No write operations; no transactional
   semantics; no rollback on partial failure.
2. **Order is strategy-specific.** Default ordering is **shard enumeration order**
   (the order of `$shardIds` in the input array), with rows yielded in each
   shard's query result order. NOT linearizable across shards. Callers that need
   linearizable ordering must sort after collection.
3. **Strategy-agnostic.** Any `ShardStrategyInterface` implementation works. The
   caller resolves shard ids via the strategy and passes the array to `find()`;
   `ShardedFinder` does not consult the strategy itself.
4. **Concurrency model: sequential per shard, parallel across shards deferred.**
   This decision ships the sequential implementation first. A future ADR
   (`ADR-0006` candidate) introduces parallel fan-out via Fibers or `proc_open`
   workers; that work is tracked under `Follow-up` below.
5. **Memory bounded by per-shard result set.** The generator holds one row at a
   time across the whole fan-out; per-shard query materialization is the caller's
   responsibility (`$query` may itself return a generator).

## Alternatives

### A. Route through `ShardContext::withShard`

Rejected: write-path state machine, race against concurrent writes per `I6`,
serializes fan-out.

### B. Eager `array<T>` return type

Rejected for Wave 4: defeats the lazy-evaluation benefit; breaks short-circuit
patterns. `findEager()` may be added later as a thin wrapper.

### C. Accumulate failures in a `Result<T>` value object

Rejected for Wave 4: scope creep; introduces a new value-object pattern across the
bundle. Deferred to a future ADR if a consumer requests it.

### D. Parallel fan-out via Fibers in v1

Rejected for Wave 4: Fibers (`ext-fiber`) are core in PHP 8.2 but the API is
relatively new; correctness of fiber-based parallel DBAL queries depends on
DBAL-3.3 / DBAL-4.x semantics that are not yet guaranteed by Doctrine. Ship the
sequential implementation first; add Fibers in a follow-up ADR with a measured
benefit and concrete concurrency-safety analysis.

### E. Reuse `ShardedRepository::findOneById` per shard

Rejected: that method is single-row-per-call and does not accept arbitrary queries;
forcing it into a fan-out would require API changes that conflict with the
single-row contract.

## Consequences

Positive:

- Consumers get a first-class read-across-shards helper without open-coding the
  fan-out loop.
- The bundle's documented invariants (`I6`, throw-based semantics from
  `docs/components/strategy-base.md::Error semantics`) are honored: `ShardedFinder`
  does not mutate shared state and propagates strategy / query exceptions.
- Generator semantics enable memory-bounded fan-out over large result sets and
  short-circuit patterns.
- Strategy-agnostic: any `ShardStrategyInterface` works.

Negative:

- Sequential implementation in v1 does not parallelize across shards. For
  latency-sensitive consumers with many shards, this matters. Mitigation: a
  follow-up ADR with concrete Fibers analysis is filed.
- No partial-results support. Consumers that need "best effort" must wrap the
  call in their own try/catch and accumulate per-shard results manually.
- The `find()` method's signature accepts `callable(Connection): iterable<T>`,
  which is less discoverable than a method per query type. Mitigation: docblock
  example in `docs/components/finder.md`.

## Follow-up

- Implementation: `Issues/open/developer/DE-017_wave4_sharded_finder_implementation.md`
  (component `src/Finder/ShardedFinder.php` + unit tests + bench subject).
- Future ADR (Wave 4+): parallel fan-out via Fibers — depends on DBAL-3.3 / DBAL-4
  parallelism guarantees and `ext-fiber` adoption. Filed as `ADR-0006` candidate.
- Future ADR (if requested): `Result<T>` value-object pattern for partial-results
  semantics. Tracked under `docs/ROADMAP.md::Backlog / Open Questions`.
- Future ADR (if requested): `findEager()` thin wrapper around `iterator_to_array`
  for consumers that explicitly need eager materialization. Deferred.

## Cross-References

- `src/Context/ShardContext.php` — write-path state machine (bypassed here)
- `src/Manager/ShardConnectionManager.php` — connection resolution per shard
- `src/Strategy/AbstractShardStrategy.php` — strategy-agnostic fan-out
- `docs/architecture.md::I6` — `ShardContext` re-entrant on thread/coroutine only
- `docs/components/finder.md` — component doc (added by this ADR)
- `docs/contracts/sharded-finder.md` — contract doc (added by this ADR)
- `docs/components/strategy-base.md::Error semantics` — throw-based semantics
  table from ADR-0002
- `docs/ROADMAP.md::Wave 4` — this ADR is Wave 4's decision
- `Issues/open/developer/DE-017_wave4_sharded_finder_implementation.md` —
  implementation follow-up
- `Issues/open/architect/AR-005_cross_shard_finder_design.md` — origin proposal
  (now closed)
