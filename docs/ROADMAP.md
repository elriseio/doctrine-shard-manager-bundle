# Roadmap

> Living roadmap for the `elriseio/doctrine-shard-manager-bundle`. Updated whenever an active wave
> closes or a new planning slice begins. The current state is the **truthful snapshot at the top
> of the file**; older entries are preserved as a historical ledger.

## Current State — Wave 0 (Initial Documentation)

**Active since:** 2026-07-21 (project on boarded by architect).

**Goal:** establish the documentation baseline so that every later change can be expressed as a
docs↔code diff against this foundation.

**Scope:**

- `docs/architecture.md` — high-level architecture map (C4 container).
- `docs/components/<slug>.md` — one file per component (17 components catalogued).
- `docs/contracts/<boundary>.md` — one file per public contract (6 contracts catalogued).
- `docs/ROADMAP.md` — this document.
- `docs/RUNBOOK.md` — first-30-minutes triage.
- `docs/architecture/STATUS.md` — meta-document.

**Closed when:** all files above are committed and `Issues/open/architect/AR-001_init_documentation.md`
moves to `Issues/done/architect/`.

**Status as of 2026-07-21:** files written, awaiting operator review + git commit. Closed
internally; AR-001 carry-over has moved to closure stage in memory.

## Active Waves

### Wave IT — Integration Testing Infrastructure (current after Wave 0)

**Goal:** adopt a three-tier testing infrastructure per ADR-0001: unit tests in `tests/`,
micro-benchmarks in `bench/`, integration load-testing pipeline in `itests/`. Closes the gap
that today's tests only mock Doctrine and never exercise a real database.

**Scope:** see ADR-0001 for the seven mandatory properties. Eleven sub-issues filed under
`Issues/open/developer/DE-001_*` through `DE-011-B_*` (decomposed by the architect on
2026-07-21 from the original `AR-006..AR-016` umbrella; `DE-011` was sub-split on
2026-07-21 into `DE-011-A` static + `DE-011-B` runtime-side with CI-gated DoD). Layer
decomposition:

- **Fixtures layer** (`tests/_db/`): DE-001 — per-DB-version SQL fixtures + `RequiresDatabase`
  trait.
- **Unit tests layer** (`tests/`): DE-002 — multi-vendor unit-test expansion for each strategy.
- **Micro-bench layer** (`bench/`): DE-003 (layout + README), DE-004 (strategy subjects),
  DE-005 (resolver + context + repository subjects).
- **Integration LT layer** (`itests/`): DE-006 (layout + README), DE-007 (docker-compose),
  DE-008 (migrations + migrate-up.sh), DE-009 (seed + fixtures), DE-010 (5 scenarios + runner
  base), DE-011-A (envelope wrapper + counters + metrics — closed), DE-011-B (parallel
  runner + CI smoke + Makefile + bench cross-link — open).

**Owner:** architect (ADR + decomposition; closed umbrella) + developer (per-issue
implementation; queue head at `Issues/open/developer/README.md`).

**Closed when:** CI smoke workflow runs green on a real PR; bench suite emits a baseline
report; first itests report artifact is uploaded.

## Planned Waves

### Wave 6 — Quality Gates (cross-cutting)

**Goal:** wire the existing `phpstan/phpstan: ^1.10` and `friendsofphp/php-cs-fixer: ^3.0`
`require-dev` entries into CI as enforced gates.

**Scope:** see ADR-0006 for the seven mandatory properties. Implementation filed at
`Issues/open/developer/DE-019_quality_gates.md`:
- `phpstan` at level 6 with `phpstan-baseline.neon` for legacy drift.
- `php-cs-fixer` with `@Symfony` ruleset + `native_function_invocation`; risky
  rules explicitly disabled.
- `.github/workflows/itests-smoke.yml` `quality-gates` job BEFORE `itests-smoke`
  (gates the rest of CI on quality pass).

**Owner:** architect (ADR approved) + developer (impl, `DE-019`).

### Wave 7 — Observability (cross-cutting)

**Goal:** introduce structured observability across the bundle's runtime hot paths
via two parallel channels: PSR-3 logging and Symfony EventDispatcher.

**Scope:** see ADR-0007 for the channel shape, the event catalogue, and the
opt-in injection pattern. Implementation filed at
`Issues/open/developer/DE-020_observability.md`:
- 5 new event classes (`ShardResolvedEvent`, `ContextEnteredEvent`,
  `ConnectionAcquiredEvent`, `FanOutStartedEvent`, `FanOutShardCompletedEvent`,
  `FanOutFailedEvent`) + `AbstractShardEvent` base.
- 4 hot-path components (`ShardResolver`, `CachedShardResolver`,
  `ShardConnectionManager`, `ShardContext`, `ShardedFinder`) emit events +
  log lines.
- DI extension supports two new optional services (`logger`, `event_dispatcher`).

**Owner:** architect (ADR approved) + developer (impl, `DE-020`).

### Wave 8 — Multi-shard operations

**Goal:** introduce two production-grade multi-shard operations: `shard:migrate --all`
and `ShardContext::withEntities` Saga-pattern cross-shard transactions.

**Scope:** see ADR-0008 for the concurrency model, partial-failure semantics, and
event emission. Implementation filed at
`Issues/open/developer/DE-021_multi_shard_operations.md`:
- `shard:migrate --all` — concurrent Doctrine Migrations across every configured
  shard with `proc_open`-spawned workers; bounded pool `min(8, $totalShards)`.
- `ShardContext::withEntities(array, callable)` — Saga-pattern rollback on
  per-shard failure.
- 8 new event classes (3 migration + 5 saga).

**Owner:** architect (ADR approved) + developer (impl, `DE-021`).

### Wave 9 — Admin CLI + Replica routing

**Goal:** ship three admin CLI commands for operator introspection plus a
per-shard read-replica routing extension to `ShardedFinder`.

**Scope:** see ADR-0009 for the command signatures and replica registry shape.
Implementation filed at
`Issues/open/developer/DE-022_admin_cli_replica_routing.md`:
- `shard:list` — enumerate configured shards.
- `shard:status` — health check each shard (primary + replicas) with
  `proc_open`-spawned workers.
- `shard:explain <key>` — show which shard a key routes to without persisting.
- `ShardedFinder::find(..., replicaAware: true)` — opt-in replica routing with
  primary fallback.
- 3 new event classes (`ReplicaSelectedEvent`, `ReplicaUnreachableEvent`,
  `ReplicaFallbackEvent`).

**Owner:** architect (ADR approved) + developer (impl, `DE-022`).

### Wave 1 — Strategy Extensibility ADR

**Goal:** lock down the public surface of custom strategies so that downstream bundles can rely on
a stable `app.shard_strategy` registration contract.

**Scope:**

- ADR-0002 — `app.shard_strategy` extensibility contract (accepted 2026-07-21; see
  `docs/adr/0002-shard-strategy-extensibility.md`). Locks public API of
  `AbstractShardStrategy` (three `protected` helpers) and concrete strategies as
  internal-only.
- `docs/components/strategy-base.md::Public API` updated (2026-07-21) with the canonical
  public-vs-internal split, error-semantics table, and extension contract.
- Tests: integration test that registers a third-party strategy via `app.shard_strategy`
  — `Issues/open/developer/DE-016_wave1_custom_strategy_integration_test.md`.

**Owner:** architect (ADR approved) + developer (test scaffolding, `DE-016`).

**Deprecation note:** the integration test is added through the Wave IT infrastructure
(`DE-010`'s `shard_resolution_*` scenarios cover hash / range / uuid; the Wave 1
integration test adds a fourth scenario for a custom strategy per the worked example in
ADR-0002).

### Wave 2 — Schema Bootstrap Workflow

**Goal:** add a `shard:migrate` command that runs Doctrine Migrations on a single shard, leaving
the destructive `shard:add` for greenfield provisioning only.

**Scope:**

- ADR-0003 — `shard:add` vs `shard:migrate` semantics (accepted 2026-07-21; see
  `docs/adr/0003-shard-add-vs-shard-migrate.md`).
- New `Command/ShardMigrateCommand.php` — `Issues/open/developer/DE-012_shard_migrate_command.md`
  (architect-decomposed, developer-owned; scope-revised to permit
  `doctrine/migrations: ^3.7` in `composer.json` `require`).
- Update `docs/RUNBOOK.md::Failure Mode 10` with the migration procedure.

**Owner:** architect (ADR approved) + developer (implementation, `DE-012`).

### Wave 3 — Resolver Hardening

**Goal:** close known gaps in `ShardResolver`:

- Composite-key extraction when partial criteria are supplied.
- Explicit cache for resolved (entity -> shard) pairs to amortize reflection cost.
- Test coverage for the "DI config wins over attribute" precedence.

**Scope:** architect decomposition closed on 2026-07-21 (see
`Issues/done/architect/AR-004_resolver_hardening_decomposition.md`). Three developer-owned
children:

- `Issues/done/developer/DE-013_resolver_precedence_tests.md` — three precedence tests
  (strategy, key, shardCount axes). Closed.
- `Issues/open/developer/DE-014_resolver_composite_key_tests.md` — partial-criteria and
  extras-in-criteria tests + completeness check in `ShardResolver`. Scope-revised by
  architect 2026-07-21 to permit a bounded source edit in
  `src/Resolver/ShardResolver.php::resolveShardIdFromCriteria`.
- `Issues/open/developer/DE-015_resolver_reflection_cache.md` — `CachedShardResolver`
  decorator using PSR-6 (matches existing `HashShardStrategy` pattern). Scope-revised
  by architect 2026-07-21 from WeakMap to PSR-6 per PHP 8.2 stdlib limitations.

**Owner:** developer.

**Coordination note:** parts of Wave 3 are already covered by DE-002 (multi-vendor unit-test
expansion for the resolver) and DE-010 (`shard_resolution_*` scenarios). Remaining work:
DE-014 (source + tests) and DE-015 (optional source + tests).

### Wave 5 — Cross-cutting / PHP 8.3 migration (current after Wave 4)

**Goal:** adopt PHP 8.3 as the new minimum runtime and the three language
improvements relevant to a typed PHP library (typed class constants,
`#[\Override]` attribute, `get_resource_id()`). Ships as a major version bump to
`2.0.0`.

**Scope:**

- ADR-0005 — PHP 8.3 migration (accepted 2026-07-21; see
  `docs/adr/0005-php-83-migration.md`). Constraint update from `">=8.2"` to
  `">=8.3"`; CI runner from `'8.2'` to `'8.3'`; STATUS.md table updated.
- `composer.json` + `composer.lock` — constraint and lockfile update.
- `.github/workflows/itests-smoke.yml` — `php-version` update.
- `src/**` — typed class constants on every `const` declaration;
  `#[\Override]` on every override method; `get_resource_id()` audit and
  replacement (likely zero hits).
- PHP 8.3 deprecation audit — `assert()`, `get_class()` without args, dynamic
  property creation. Likely zero issues per the audit table in ADR-0005.

**Owner:** architect (ADR approved) + developer (implementation, `DE-018`).

**Closed when:** `2.0.0` ships with PHP 8.3 minimum, the three features adopted,
all `vendor/bin/phpunit` cases green on PHP 8.3, and CI workflow passes on the
new PHP version.

### Wave 4 — Cross-Shard Read Coordinator

**Goal:** provide a `ShardedFinder` helper that fans out a query to multiple shards and merges
results. This is **read-only** and **non-transactional**; it does NOT promise linearizable ordering.

**Scope:**

- ADR-0004 — `ShardedFinder` cross-shard read coordinator (accepted 2026-07-21; see
  `docs/adr/0004-cross-shard-read-coordinator.md`). Bypasses `ShardContext::withShard`
  (write-path); throws on first shard failure (consistent with ADR-0002 error
  semantics); yields via `\Generator` (lazy).
- New component: `docs/components/finder.md` (component doc; added).
- New contract doc: `docs/contracts/sharded-finder.md` (proposed v1 surface; added).
- New implementation: `src/Finder/ShardedFinder.php` —
  `Issues/open/developer/DE-017_wave4_sharded_finder_implementation.md`.
- Tests: deterministic merge ordering; short-circuit semantics; failure framing.
- Bench subject for merge-overhead-per-shard-count (deferred — folded into a
  follow-up ADR with the parallel fan-out work).

**Owner:** architect (ADR + design + docs) + developer (impl, `DE-017`).

**Coordination note:** the bench subject for merge overhead is folded into the
follow-up ADR (`ADR-0006` candidate) that introduces parallel fan-out via Fibers.
Shipping the sequential implementation first lets us measure baseline before
adding concurrency.

**Three open questions resolved in ADR-0004 (with rationale):**

1. `ShardContext::withShard` vs bypass → **bypass** (write-path state machine;
   read-only fan-out is stateless; bypass avoids `I6` re-entrancy).
2. generator vs eager array → **generator** (lazy; lower memory; short-circuit).
3. throw vs accumulate (`Result<T>`) → **throw** (consistent with ADR-0002 throw
   semantics; no `Result<T>` value object yet — deferred to a future ADR if
   requested).

## Cross-Cutting Track Anchors

| Track | Owner | Notes |
|---|---|---|
| Observability | architect | Add `LoggerInterface` propagation through `ShardContext`; emit shard resolution events. |
| Logging | developer | Audit log strategy: PSR-3 with structured context. |
| Admin CLI | developer | `shard:list`, `shard:status` console commands. |
| Testing | architect + developer | Three-tier infra (Wave IT, ADR-0001). Per-version SQL fixtures, phpbench micro-benchmarks, itests/ CI-gated LT pipeline. |
| MCP efficiency | n/a | N/A — this is a library, not an MCP service. |
| Skill curation | n/a | N/A — no agent-runtime skills for this project yet. |

## Recently-Closed Waves

| Wave | Closed | Notes |
|---|---|---|
| Wave 0 (Initial Documentation) | 2026-07-21 | Documentation baseline committed (AR-001 closed). |

## Backlog / Open Questions

- Should `ShardContext::withEntity` accept a list of entities (cross-shard transaction), or is that
  out of scope by design? Current answer: out of scope (see `docs/architecture.md::Non-Goals`).
- Should the bundle provide a `doctrine.event_subscriber` instead of (or in addition to) the
  deprecated listener? Open; tracked under Wave 3.
- Should `ShardResolverListener` be removed entirely in 2.0? Open; tracked under Wave 1.
- Should MS SQL Server + Oracle be added to the itests compose stack? Open; deferred until a
  consumer requests it (see ADR-0001 `Out of scope`).
- Should `itests/reports/*.json` be wired into a trend dashboard? Open; defer to next wave.
- Should aggregate LT results be published as a project artefact (e.g. release notes)? Open;
  defer until one Wave IT cycle has run.
