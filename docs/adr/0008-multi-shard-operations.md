---
project_slug: shard-manager
doc_slug: adr_0008_multi_shard_operations
doc_type: adr
applicable_roles: [architect, developer, operator]
version: 1
summary: "Introduce two multi-shard operations: `shard:migrate --all` (concurrent schema migration across every configured shard with explicit per-shard status and partial-failure semantics) and `ShardContext::withEntities(array)` (Saga-pattern cross-shard write coordination with rollback). Both ship with first-class event emission and bounded-default concurrency."
source_artifacts:
  - docs/adr/0003-shard-add-vs-shard-migrate.md (ADR-0003 §"Out of scope" defers `--all`)
  - docs/ROADMAP.md::Backlog / Open Questions (cross-shard transaction question)
  - src/Command/ShardMigrateCommand.php (per DE-012; the single-shard primitive)
  - src/Context/ShardContext.php (current `withShard` / `withEntity` single-shard API)
  - src/Manager/ShardConnectionManager.php (per-shard connection resolution)
  - src/Strategy/AbstractShardStrategy.php (strategy resolution per entity)
tags: [adr, wave_8, multi_shard, migrate_all, saga, cross_shard_transaction, partial_failure, concurrency, breaking_change_mitigated]
---

# ADR-0008: Multi-shard Operations — `shard:migrate --all` + Cross-Shard Transactions

## Status

Accepted. Implementation follow-up filed at
`Issues/open/developer/DE-021_multi_shard_operations.md`. Approval date: 2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + bounded-default resolution of two open design
  questions)
- developer (implementation, DE-021)

## Context

ADR-0003 (`docs/adr/0003-shard-add-vs-shard-migrate.md`) ships the single-shard
`shard:migrate` command. It explicitly defers multi-shard migration:
> "Out of scope (deferred): A multi-shard migration command (`shard:migrate --all`)
> that runs the same migration across every configured shard in parallel.
> Tracked under Wave 4+ if/when consumers request it."

`docs/ROADMAP.md::Backlog / Open Questions` similarly tracks
`ShardContext::withEntity` (cross-shard transaction) as "out of scope by design".

Both items are operationally important for production deployments:

1. **Schema migrations on a fleet.** When the operator upgrades the bundle and
   a Doctrine migration ships, applying it to 16 shards one-at-a-time via
   `shard:migrate shard_0` ... `shard:migrate shard_15` is error-prone and
   slow. `shard:migrate --all` runs the migration on every configured shard
   with bounded concurrency and explicit per-shard status.

2. **Cross-shard writes.** When a single business operation touches two shards
   (e.g., a saga-pattern write that updates a user on shard_3 and an order on
   shard_7), the bundle today requires the consumer to manage shard-by-shard
   rollback semantics manually. A first-class `ShardContext::withEntities([...])`
   would handle the orchestration.

Wave 8 ships these two operations as a single ADR (since they share the
concurrency and partial-failure concerns).

## Decision

Introduce two new bundle capabilities:

1. **`shard:migrate --all`** — run a single Doctrine migration across every
   configured shard concurrently with bounded worker pool and explicit
   per-shard status.
2. **`ShardContext::withEntities(array $entities, callable $callback): mixed`** —
   Saga-pattern cross-shard write coordination with rollback on failure.

Both ship with first-class event emission (per ADR-0007) and bounded-default
concurrency.

### Capability 1 — `shard:migrate --all`

#### CLI signature

```bash
bin/console shard:migrate --all \
    [--migration-set=<name>] \
    [--workers=N] \
    [--dry-run] \
    [--continue-on-error] \
    [--report=<path>]
```

#### Behavior

| Aspect | Default | Rationale |
|---|---|---|
| Worker pool size | `min(8, $totalShards)` | Cap concurrency; 8 workers is a sensible ceiling for doctrine migrations (each worker holds a connection + transaction). |
| Concurrency model | Parallel via `proc_open` | Sequential is too slow for a 16-shard deployment; Fibers/async are deferred (per ADR-0006 follow-up). |
| Partial failure | Default: stop-on-first-failure; `--continue-on-error`: log + continue | Default is safer (rollback consistency); `--continue-on-error` is for operators who want a "best effort" run after a careful review. |
| Output | One JSON line per shard, then a summary line | Matches the `itests/bin/run-scenario.sh` envelope pattern (per DE-011-A). |
| Exit code | `0` if all shards migrated; `1` if any shard failed (with `--continue-on-error`) | Standard CLI convention. |
| Dry-run | `--dry-run` prints planned migrations per shard and exits 0 | Mirrors the single-shard `shard:migrate --dry-run`. |
| Idempotency | Each shard's Doctrine Migrations table tracks per-shard progress independently | Re-running is safe; migrations already applied to a shard are skipped. |

#### Event emission

For each shard, the command emits:
- `MigrationStartedEvent(shardId, migrationSet, dryRun)`
- `MigrationCompletedEvent(shardId, migrationSet, rowsAffected, durationMs)`
- `MigrationFailedEvent(shardId, migrationSet, phase, cause)` (only on failure)

### Capability 2 — `ShardContext::withEntities(array, callable)`

#### Method signature

```php
public function withEntities(array $entities, callable $callback): mixed
```

#### Behavior

The method accepts a list of entities, resolves each to its shard (via
`ShardResolver::resolveShardId`), groups entities by shard, then calls the
callback once per shard with the shard's connection. Failure in any shard
**rolls back all previously-applied shards** (Saga-pattern inverse
compensation: best-effort rollback via entity state restoration).

| Aspect | Default | Rationale |
|---|---|---|
| Concurrency model | Sequential across shards | Saga compensation requires sequential semantics to reason about rollback. Parallel saga compensation is out of scope. |
| Rollback strategy | Best-effort inverse compensation | The bundle does not own the entity's lifecycle hook for "rollback to previous state"; the consumer must wire `doctrine.event_listener` for `prePersist`/`postPersist` capture if it needs precise rollback. The bundle provides the orchestration; the consumer provides the per-entity rollback hook. |
| Timeout | No timeout (callbacks run as long as needed) | Per-entity timeout would require more design work; deferred. |
| Empty entity list | Returns `$callback([])` with no shard resolution | Edge case: caller asks for a no-op. |
| Cross-shard transaction | NO transactional guarantee across shards | Doctrine Migrations / DBAL transactions do not span connections. The Saga pattern is the closest practical guarantee; true 2PC is out of scope (would require a distributed-transaction coordinator). |

#### Event emission

- `SagaStartedEvent(entityCount, shardCount)` (one per `withEntities` call)
- `SagaShardCommittedEvent(shardId, entityCount, durationMs)`
- `SagaRolledBackEvent(shardId, entityCount, cause)`
- `SagaCompletedEvent(totalRowsAffected, totalDurationMs)` (success)
- `SagaFailedEvent(failedShardId, cause, rolledBackShards)` (failure)

### Cross-cutting properties

Both capabilities share:

1. **Concurrency: bounded workers via `proc_open`.** Default worker pool is
   `min(8, $totalShards)`. Higher values are possible but the runtime cost of
   opening 16+ Doctrine connections simultaneously is rarely worth it.
2. **Partial-failure semantics: per-shard status tracked.** Each shard's outcome
   is recorded; the operator sees per-shard success/failure/skip status.
3. **Event emission via the bundle's `EventDispatcher` channel** (per ADR-0007).
4. **No new runtime dependencies.** `proc_open` and `pcntl_fork` are PHP core
   (PHP 8.3+ per ADR-0005); Doctrine Migrations is already a runtime dep per
   ADR-0003.

## Alternatives

### A. Sequential `shard:migrate --all` (no concurrency)

Simpler but slow. Rejected: a 16-shard deployment would take 16x longer than
necessary for a no-op migration set.

### B. Two-phase commit (2PC) for cross-shard transactions

Theoretically stronger guarantees. Rejected: Doctrine Migrations / DBAL do not
participate in 2PC; building a distributed-transaction coordinator from scratch
is out of scope and high-risk.

### C. Parallel saga compensation (rollback in parallel)

Faster rollback. Rejected: harder to reason about; rollback order matters for
some compensation strategies. Sequential rollback is the conservative default.

### D. Skip Saga; require consumers to manage cross-shard manually

Lower bundle surface area. Rejected: re-implementing saga compensation is
exactly what consumers do today and it's error-prone. The orchestration belongs
in the bundle.

### E. Use Fibers for concurrency

Deferred per ADR-0004 §Q4. The Wave 8 implementation uses `proc_open`; Fibers
may replace it once DBAL's concurrency guarantees stabilize.

## Consequences

Positive:

- Operators get a fleet-aware schema migration command.
- Cross-shard writes have a first-class saga-pattern API with documented
  rollback semantics.
- Both capabilities emit structured events; observability (per ADR-0007)
  applies uniformly.
- Bounded concurrency by default; no accidental resource exhaustion on large
  deployments.

Negative:

- Saga compensation is best-effort; consumers must wire per-entity rollback
  hooks for precise rollback semantics. The bundle ships the orchestration,
  not the entity state machinery. Mitigation: docs/components/shard-context.md
  documents this explicitly; per-entity rollback is a consumer pattern.
- `proc_open` workers add process-management overhead (~50-100ms per worker
  spawn). Acceptable for migrations (run rarely) and saga calls (per-business-
  operation cost). Mitigation: worker pool is cached for the duration of the
  command.
- Saga semantics are partial; the bundle does not promise linearizable
  consistency across shards. Consumers requiring stronger guarantees must use
  external coordination (event sourcing, outbox pattern). Mitigation: this is
  documented in the bundle's `docs/architecture.md::Non-Goals`.

## Follow-up

- Implementation: `Issues/open/developer/DE-021_multi_shard_operations.md`
  (single bounded commit per `docs/agent_context/TASK_PLANNING_GUIDE.md`).
- Future ADR (Wave 8+): Fibers-based concurrency — replace `proc_open`
  workers once DBAL's concurrency guarantees stabilize.
- Future ADR (Wave 8+): `Saga` event subscriber template — a reference
  consumer-side subscriber that captures `prePersist`/`postPersist` for
  per-entity rollback.

## Cross-References

- `docs/adr/0003-shard-add-vs-shard-migrate.md` (ADR-0003 §"Out of scope"
  defers `--all`; this ADR fulfils the deferral)
- `docs/ROADMAP.md::Backlog / Open Questions` (cross-shard transaction
  question closed by this ADR)
- `src/Command/ShardMigrateCommand.php` (existing per-ADR-0003 / DE-012;
  extended for `--all`)
- `src/Context/ShardContext.php` (existing `withShard`/`withEntity`;
  extended for `withEntities` list form)
- `src/Manager/ShardConnectionManager.php` (per-shard connection resolution)
- `src/Resolver/ShardResolver.php` (entity → shard resolution per
  `ShardContext::withEntities`)
- `docs/components/shard-context.md` (updated with saga semantics)
- `docs/components/command-shard-migrate.md` (updated with `--all` semantics)
- `docs/ROADMAP.md::Wave 8 — Multi-shard operations` — this ADR's roadmap slot
- `Issues/open/developer/DE-021_multi_shard_operations.md` — implementation
  follow-up
- `Issues/open/architect/AR-009_multi_shard_operations.md` — origin proposal
  (now closed)
