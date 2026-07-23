---
project_slug: shard-manager
doc_slug: adr_0001_testing_infrastructure
doc_type: adr
applicable_roles: [architect, developer, tester]
version: 1
summary: "Adopt a three-tier testing infrastructure for the bundle: unit tests (tests/), phpbench micro-benchmarks (bench/), and a CLI-driven integration load-testing pipeline (itests/) backed by docker compose with MySQL 8.4 and PostgreSQL 16 plus a CI smoke gate. Closes the gap that today's tests/ only contains mock-based unit tests with no multi-vendor coverage, no DB-side counters, no concurrency signal, and no automated regression detection. Pattern ported from the dbal-manager project's ADR-0004 and adapted to the sharding use case (per-shard correctness + cross-shard routing)."
source_artifacts:
  - <external>/Er/dbal-manager/bench/README.md (micro-bench contract)
  - <external>/Er/dbal-manager/itests/README.md (integration load-testing pipeline contract)
  - <external>/Er/dbal-manager/docs/adr/0004-integration-load-testing-pipeline.md (ADR template + decision shape)
  - <external>/Er/dbal-manager/itests/docker-compose.yml (mysql 8.4 + postgres 16 stack)
  - <external>/Er/dbal-manager/itests/bin/itests-up.sh (operator-local wrapper pattern)
  - <external>/Er/dbal-manager/itests/bin/seed.sh (seed CLI pattern)
  - <external>/Er/dbal-manager/itests/bin/run-scenario.sh (scenario runner + envelope pattern)
  - <external>/Er/dbal-manager/itests/bin/db-counters.sh (DB-side counter reader)
  - <external>/Er/dbal-manager/itests/runner/metrics.php (fixed JSON envelope)
  - <external>/Er/dbal-manager/.github/workflows/itests-smoke.yml (CI smoke gate)
  - <external>/Er/dbal-manager/tests/_db/README.md (per-DB-version fixture convention)
  - <external>/Er/dbal-manager/docs/ROADMAP.md (Wave LT entry shape)
  - composer.json (phpbench/phpbench missing; phpunit/phpunit already present)
  - src/Strategy/HashShardStrategy.php (micro-bench target 1)
  - src/Strategy/RangeShardStrategy.php (micro-bench target 2)
  - src/Strategy/UuidShardStrategy.php (micro-bench target 3)
  - src/Resolver/ShardResolver.php (micro-bench target 4)
  - src/Manager/ShardConnectionManager.php (micro-bench target 5)
  - src/Context/ShardContext.php (micro-bench target 6)
  - src/Repository/ShardedRepository.php (micro-bench target 7)
  - tests/Strategy/*Test.php (existing unit-test seam)
  - tests/Resolver/ShardResolverTest.php (existing unit-test seam)
  - tests/Repository/ShardedRepositoryTest.php (existing unit-test seam)
tags: [adr, wave_it, integration_testing, load_testing, itests, bench, docker_compose, ci_smoke, mysql, postgres, phpunit, phpbench, bounded_scope]
---

# ADR-0001: Three-tier testing infrastructure (unit + bench + itests)

## Status

Accepted. Decomposition into 11 sub-issues filed at `Issues/open/architect/AR-006_*.md`
through `AR-016_*.md` on 2026-07-21. Implementation wave: Wave IT (after Wave 0 closure per
`docs/ROADMAP.md::Current State`).

## Date

2026-07-21

## Authors

- architect (this ADR; decomposition owner)
- developer (each sub-issue owner per `Issues/open/developer/` once AR-016 ships the handoff)

## Context

`elriseio/doctrine-shard-manager-bundle` is a Symfony bundle positioned for horizontal data
sharding across multiple Doctrine connections. Today's test surface (per `phpunit.xml.dist` +
`tests/`) is **mock-based unit tests only**:

- `tests/Strategy/HashShardStrategyTest.php` (159 lines, 11 tests; PSR-6 mocked).
- `tests/Strategy/RangeShardStrategyTest.php` (similar pattern).
- `tests/Strategy/UuidShardStrategyTest.php` (similar pattern).
- `tests/Resolver/ShardResolverTest.php` (Doctrine mocks).
- `tests/Repository/ShardedRepositoryTest.php` (Doctrine mocks).

The bundle targets **MySQL/MariaDB + PostgreSQL + SQL Server + Oracle** consumers (per
`composer.json` keywords + Doctrine 3.x platform matrix), yet no test runs against any real
database. Three concrete gaps:

1. **No multi-vendor DB coverage.** A regression that breaks the PostgreSQL-specific JSON
   path inside a strategy cannot be detected until a consumer reports it.
2. **No DB-side counters.** Latency is measured wall-clock on the PHP side only; lock-wait,
   index usage, and per-vendor activity counters are not collected. A regression that turns
   the hash strategy into a table scan on PostgreSQL is invisible until production.
3. **No concurrency signal.** A regression that introduces shared mutable state inside
   `ShardContext::currentShardId` (see `docs/architecture.md::I6`) is not exercised; the
   tests are single-process. The first symptom will be a customer's forked worker reporting
   data on the wrong shard.
4. **No micro-bench baseline.** Performance regressions (e.g., new reflection cost on every
   call, slow SHA-256 hashing) are not measured. `composer bench` is not configured.
5. **No CI gate.** `vendor/bin/phpunit` is not wired into `.github/workflows/`. The first CI
   workflow does not exist yet.

The bundle is consumed as a library, not a standalone app. End-to-end HTTP load testing
(Gatling / k6 / Locust) would require shipping a sample Symfony app — out of scope (no app, no
HTTP surface, no public route map).

What is feasible inside the existing PHP + CLI + DBAL shape: a **three-tier testing
infrastructure** that runs the bundle's real classes against real MySQL / MariaDB / PostgreSQL
instances under controlled concurrency, with structured metrics output.

## Decision

Adopt a three-tier testing infrastructure as a new project layer, fully contained under three
top-level directories (`bench/`, `itests/`, `tests/_db/`) plus a `.github/workflows/`
addition. The layer has seven mandatory properties:

1. **Unit tests remain in `tests/`.** Existing mock-based tests stay; they cover contract
   semantics (return values, error paths, edge cases) cheaply. New unit tests for Wave IT
   additions follow the same pattern (PHPUnit `createMock` for the seam, no Docker).
2. **Per-DB-version SQL fixtures live in `tests/_db/`.** One `.sql` file per supported
   Doctrine platform (mysql 8, mysql 8.4, mariadb 10.x, mariadb 11, postgres 16, postgres
   17). Files are loaded by a fixture trait when an integration test class opts into
   `#[RequiresDatabase]`. Pattern ported from `<external>/Er/dbal-manager/tests/_db/`.
3. **Micro-benchmarks live in `bench/`** driven by `phpbench/phpbench` (single PHP process,
   `Revs`/`Iterations` loop). Pattern ported from
   `<external>/Er/dbal-manager/bench/`. Subjects cover: hash / range / uuid strategy
   resolveShardId throughput (cache hit + miss paths); resolver composite-key extraction;
   `switchToShard` overhead; `ShardContext::withShard` callback invocations;
   `ShardedRepository::findOneById` round-trip.
4. **Integration load-testing lives in `itests/`.** Bounded subsystem mirroring
   `<external>/Er/dbal-manager/itests/`:
   - `itests/docker-compose.yml` brings up MySQL 8.4 + PostgreSQL 16 with healthchecks,
     named volumes, and explicit ports (33061 / 54321 for the shard stack; default 3306/5432
     reserved for the consumer's own services). The subsystem does not depend on any
     external DB.
   - `itests/bin/*.sh` are operator-local compose wrappers: `itests-up.sh`, `itests-down.sh`,
     `itests-status.sh`, `itests-ps.sh`, `migrate-up.sh`, `seed.sh`, `run-scenario.sh`.
   - `itests/migrations/{mysql,postgres}.sql` are per-DDL schema files. Tables are
     `bench_itests_*` parallel between vendors. Idempotent (`CREATE TABLE IF NOT EXISTS`).
   - `itests/fixtures/factory.php` provides deterministic DTO generators (`User`, `Order`)
     keyed to the bundle's hash / range / uuid strategies.
   - `itests/scenarios/*.php` are runnable as `php itests/scenarios/<name>.php` with
     structured JSON output (one line per scenario run). Initial scenarios:
     `shard_resolution_hash`, `shard_resolution_range`, `shard_resolution_uuid`,
     `bulk_write_per_shard`, `cross_shard_lookup`.
   - `itests/runner/metrics.php` exposes a fixed JSON envelope:
     `{envelope_version: 1, run_id, scenario, vendor, host, started_at, finished_at,
     scenario_result, db_counters, latency_ms: {p50, p95, p99, samples}, errors}`.
   - `itests/runner/parallel.php` drives multiple scenario processes via `proc_open` with
     a bounded worker pool. Single-process mode is the default (CI smoke); parallel mode is
     operator-local only.
   - `itests/reports/` holds per-run JSON artifacts; gitignored.
5. **DB-side counter reader** at `itests/bin/db-counters.sh` captures a stable 8-row set
   per vendor (`SHOW GLOBAL STATUS` for MySQL; `pg_stat_database` + optional
   `pg_stat_statements` for PG) before / after each scenario run. The runner computes the
   per-key delta and emits it as the envelope's `db_counters` field.
6. **CI smoke gate** at `.github/workflows/itests-smoke.yml` runs a small workload
   (1k rows, 1 worker, MySQL + PostgreSQL services as GitHub Actions service containers) on
   every push to `develop` and on PRs into `master`. Failure blocks merge; the workflow
   uploads `itests/reports/*.json` as a build artifact (retention 14d).
7. **Bounded scope.** Every Wave IT file lives under `bench/`, `itests/`, `tests/_db/`,
   or `.github/workflows/`. No edits to `src/`, `tests/*Test.php` (existing), `composer.json`
   runtime deps, `phpunit.xml.dist` (existing), or the existing `.github/workflows/tests.yml`
   (does not yet exist). The only new workflow file allowed is
   `.github/workflows/itests-smoke.yml`.

Out of scope for this ADR:

- HTTP load testing (k6 / Locust / Gatling). Re-evaluate if the bundle ever ships a sample app.
- Continuous profiling (Blackfire / Tideways / XHProf). Defer to the wave after Wave IT.
- Soak / stress / spike profiles beyond what AR-014 covers. Soak (>10 min sustained) is a
  separate wave candidate.
- MS SQL Server / Oracle DB-side coverage. The DBAL platform matrix supports them, but
  integration testing against them requires additional Docker images that are out of scope
  for Wave IT. Their strategy path is covered by mock-based unit tests + manual QA.

## Alternatives

### A. Extend PHPUnit with database tests via dama/doctrine-test-bundle

Run PHPUnit against real databases using a transactional wrapper. Cost: fights the bundle's
"no app" shape (the bundle ships no Symfony app), adds a runtime dep, and does not produce
DB-side counters or concurrency signal. Rejected: better-suited to application projects than
to bundles.

### B. Extend phpbench with concurrency

`phpbench/phpbench` does not natively support multi-process workers. Workaround: spawn `Revs`
iterations across `N` child processes via `pcntl_fork` or `proc_open`. Cost: fights the
framework, no structured metrics, no DB-side counters, no CI smoke. Rejected: phpbench is the
wrong tool for the load-testing use case.

### C. Add a Symfony app and run k6 against it

Out of scope: the project ships no app, no route map, no HTTP surface. Adding one would
change the project's identity (from bundle to bundle-with-app). Rejected: scope creep.

### D. Do nothing; rely on existing mock-based unit tests

Current state. Rejected: the gaps are concrete (no multi-vendor, no DB counters, no
concurrency, no CI gate, no micro-bench baseline), and the bundle's own positioning
("designed for high-load systems") is undermined by an absence of empirical evidence.

### E. Use a hosted LT service (k6 Cloud, Blackfire)

Operator-local cost and external dependency for a library that runs on every consumer's own
DB. Rejected: violates the self-hostable property of the LT pipeline.

### F. Reuse the dbal-manager itests/ pipeline verbatim

Strongly considered; rejected in favour of a **sharding-specific adaptation**. The dbal-manager
pipeline tests bulk operations on a single connection; the shard-manager pipeline must test
**per-shard routing** (multiple connections, multi-vendor connections — two different MySQL
shards + two different PostgreSQL shards in parallel) and **strategy correctness** under
adversarial inputs. The pattern (compose stack, JSON envelope, metrics collector, parallel
runner, CI smoke) is identical and explicitly borrowed; the scenario set is shard-manager-
specific.

## Consequences

Positive:

- Concrete load evidence for all three strategies on MySQL 8.4 and PostgreSQL 16.
- Multi-vendor regression detection: a strategy change that breaks one vendor's path will
  fail CI smoke before merge.
- DB-side counters surface per-run InnoDB row inserts, buffer-pool reads, PG row activity,
  and (when installed) pg_stat_statements totals.
- Concurrency signal via the bounded worker pool: a regression that introduces shared
  mutable state in `ShardContext` will manifest as cross-shard bleed.
- The CI smoke gate gives every contributor an early signal without requiring a local
  Docker daemon.
- Bench subjects establish a statistical baseline for future optimization work (Wave H2).

Negative:

- New layer increases repo surface area (~ 25 new files across 11 issues). Mitigated by
  strict scope: only `bench/`, `itests/`, `tests/_db/`, `.github/workflows/`.
- Docker dependency for full LT; mitigated by CI smoke using GitHub Actions service
  containers (no local Docker required for smoke contributors).
- Operational cost: each LT run takes ~3 min on CI smoke and ~15 min on full local run.
  Mitigated by gating smoke on push to `develop` and PRs to `master`; full run is opt-in
  via `workflow_dispatch`.

Follow-up decisions needed:

- Whether to wire `itests/reports/*.json` into a trend dashboard. Defer to next wave.
- Whether to publish aggregate LT results as a project artefact (e.g. release notes).
  Defer until one Wave IT cycle has run.
- Whether to add an MS SQL Server + Oracle variant to the itests compose stack. Defer
  until a consumer requests it; the existing mock-based unit tests cover their strategy
  path in the meantime.

## Decomposition

The 11 sub-issues live in `Issues/open/architect/` with `AR-` prefix (architect as author)
per `AGENT_ISSUE_NAMING_CONVENTIONS.md`. AR-016 produces `Issues/open/developer/` children
and a handoff. Each sub-issue is bounded to one commit per
`docs/agent_context/TASK_PLANNING_GUIDE.md`:

| Issue | Title | Layer | Owner |
|---|---|---|---|
| AR-006 | `tests/_db/` fixture files + `RequiresDatabase` trait | fixtures | developer |
| AR-007 | Multi-vendor unit-test expansion (per strategy, per platform) | tests | developer |
| AR-008 | `bench/` directory layout + `bench/README.md` | docs + layout | developer |
| AR-009 | phpbench subjects: strategy resolveShardId throughput | bench | developer |
| AR-010 | phpbench subjects: resolver + context + repository | bench | developer |
| AR-011 | `itests/` directory layout + `itests/README.md` | docs + layout | developer |
| AR-012 | `itests/docker-compose.yml` (mysql 8.4 + postgres 16) | infra | developer |
| AR-013 | `itests/migrations/{mysql,postgres}.sql` + `migrate-up.sh` | schema | developer |
| AR-014 | `itests/bin/seed.sh` + `itests/fixtures/factory.php` | fixtures | developer |
| AR-015 | `itests/scenarios/*.php` (5 scenarios) + runner base | scenarios | developer |
| AR-016 | `itests/runner/{metrics,parallel}.php` + `itests-smoke.yml` + `bench/README.md` cross-link + Makefile | infra + ci + docs | developer |

Each sub-issue inherits the seven properties above as its scope boundary.

## Cross-References

- `<external>/Er/dbal-manager/bench/README.md` — micro-bench contract; AR-009 + AR-010
  port the convention.
- `<external>/Er/dbal-manager/itests/README.md` — integration LT contract; AR-011..AR-016
  port the convention with shard-manager-specific scenarios.
- `<external>/Er/dbal-manager/docs/adr/0004-integration-load-testing-pipeline.md` — ADR
  template + decision shape; this ADR mirrors the structure.
- `<external>/Er/dbal-manager/.github/workflows/itests-smoke.yml` — CI smoke gate;
  AR-016 mirrors the workflow with shard-manager-specific service names.
- `<external>/Er/dbal-manager/tests/_db/README.md` — per-DB-version fixture convention;
  AR-006 mirrors the convention.
- `composer.json` — adds `phpbench/phpbench` as `require-dev`; no runtime deps added.
- `docs/ROADMAP.md` — Wave IT entry added; replaces the placeholder "Resolver Hardening"
  wave from Wave 3 to the second planned wave after Wave IT closure.
- `docs/architecture.md::I1..I7` — invariants covered by the itests scenarios (especially
  `I2` strategy precedence, `I4` connection / EM coordination, `I5` cache failure).
- `Issues/open/architect/README.md` — convention reference for the
  `Issues/open/developer/` README created alongside AR-016.
