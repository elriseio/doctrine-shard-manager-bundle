# Architect Status — Doctrine Shard Manager Bundle

> Meta-document for the `elriseio/doctrine-shard-manager-bundle` project. Updated by the architect
> role at the end of each significant session.

## Goals

- Provide a stable, well-documented Symfony bundle for horizontal data sharding on top of
  Doctrine ORM/DBAL.
- Ship three pluggable strategies (`hash`, `range`, `uuid`) out of the box with a clear extension
  contract for downstream consumers.
- Keep the resolver layer transparent for application code — callers should not write
  per-shard branching.
- Maintain a docs↔code invariant: every component and contract has a corresponding documentation
  file, and every documentation file points at the source code it describes.
- Adopt empirical testing evidence (ADR-0001): unit + bench + itests, CI-gated, multi-vendor.

## Key Properties

| Dimension | Value |
|---|---|
| Size | 22 PHP source files in `src/`, 4 unit test files in `tests/`, 0 bench subjects, 0 itests/ files |
| Languages | PHP 8.2+, YAML, Markdown |
| Composer name | `elriseio/doctrine-shard-manager-bundle` |
| Required PHP | `>= 8.3` |
| Required Symfony | `7.2.*` |
| Required Doctrine | ORM `^3.3`, DBAL `^4.2` |
| Tests (current) | PHPUnit `^12.1` (mock-based) |
| Tests (planned, Wave IT) | PHPUnit + phpbench + CLI-driven itests/ + GitHub Actions smoke |
| Project kind | Library (`symfony-bundle`) |
| Phase | Stabilization → empirical evidence (Wave IT landing next) |

## Architect Cycles

| Cadence | Activity |
|---|---|
| Per-PR | Doc update for any new component or contract change. |
| Per-wave | `ROADMAP.md` walkthrough; close out completed waves. |
| Per-release | Tag, run static analysis (phpstan), update `CHANGELOG.md` (when adopted), publish LT artifact summary. |
| Per-LT-cycle | Inspect `itests/reports/*.json` trend; flag regressions in `docs/RUNBOOK.md`. |

## Captured Trade-offs

| Decision | Trade-off | Reference |
|---|---|---|
| Three strategies in-core | More surface area, but covers ~90% of use cases. Custom strategies are tagged services for the long tail. | `docs/components/strategy-base.md` |
| `#[Sharding]` attribute + YAML config | Attribute is colocated with the entity; YAML is central. The resolver merges with DI configs winning over attributes. | `docs/components/resolver.md::I-RES1` |
| Listener kept but un-wired | Backward compatibility for legacy consumers without making new code pay for it. | `docs/components/listener.md` |
| `shard:add` is destructive | Simple greenfield provisioning; migration story deferred to Wave 2 (`shard:migrate`). | `docs/components/command-add-shard.md::Safety Warning` |
| `ShardContext` re-entrant on thread / coroutine only | Simpler than an explicit context object; assumes single-flight semantics per worker. | `docs/architecture.md::I6` |
| Wave IT shape: ports dbal-manager pattern, scenarios are shard-specific | Reuse proven envelope + compose stack while keeping the test surface focused on sharding concerns. Avoids the dbal-manager pitfall of testing single-connection bulk paths. | ADR-0001::Decision |
| Wave IT scope excludes MS SQL + Oracle from itests/ | Reduces operator friction (two vendor services in compose); consumers on those platforms are still covered by mock-based unit tests. | ADR-0001::Out of scope |

## Architectural Decisions

See `docs/adr/` for the ADR index.

| ID | Title | Status | Date |
|---|---|---|---|
| ADR-0001 | Three-tier testing infrastructure (unit + bench + itests) | Accepted | 2026-07-21 |
| ADR-0002 | `app.shard_strategy` extensibility contract (Wave 1) | Accepted | 2026-07-21 |
| ADR-0003 | `shard:add` vs `shard:migrate` semantics (Wave 2) | Accepted | 2026-07-21 |
| ADR-0004 | Cross-shard read coordinator (Wave 4) | Accepted | 2026-07-21 |
| ADR-0005 | PHP 8.3 migration (Wave 5, cross-cutting; ships as `2.0.0`) | Accepted | 2026-07-21 |
| ADR-0006 | Quality Gates — phpstan + php-cs-fixer in CI (Wave 6) | Accepted | 2026-07-21 |
| ADR-0007 | Observability — PSR-3 logging + Symfony EventDispatcher (Wave 7) | Accepted | 2026-07-21 |
| ADR-0008 | Multi-shard operations — `shard:migrate --all` + cross-shard transactions (Wave 8) | Accepted | 2026-07-21 |
| ADR-0009 | Admin CLI + read replica routing (Wave 9) | Accepted | 2026-07-21 |

All nine ADRs are now Accepted. The next ADR slot (ADR-0010) is reserved for
Fibers-based parallel fan-out (per ADR-0004 §Follow-up), PHP 8.4 migration (per
ADR-0005 §Follow-up), or a future cross-cutting concern — see `docs/ROADMAP.md`
and `Issues/open/architect/` for any newly-proposed architect work.

## Known Architectural Risks

| Risk | Severity | Mitigation |
|---|---|---|
| `ShardConnectionManager` and `EntityManagerProxy` drift in registered shard ids | medium | `docs/architecture.md::I4` documents the invariant; AR-007 multi-vendor unit tests + AR-015 `shard_resolution_*` scenarios verify it under concurrency. |
| `#[Sharding]` attribute reflection cost on first hit | low | AR-009 + AR-010 micro-benchmarks establish a baseline; Wave 3 adds the resolver cache decorator. |
| `shard:add` accidentally run on populated shard | high | `Safety Warning` in component doc; Wave 2 introduces additive `shard:migrate`. |
| `ShardResolverListener` (deprecated) confusion | low | Commented out of `services.yaml`; class-level `@deprecated` PHPDoc. |
| Cache failure path under load | low | AR-015 `shard_resolution_hash` scenario includes a cache-failure branch (throwing PSR-6 mock). |
| Cross-shard bleed under concurrency | medium | AR-016's parallel runner exercises `ShardContext` from N workers; per-run `errors` counter surfaces regressions. |
| MySQL vs PostgreSQL SQL dialect drift in fixtures | medium | AR-006 ships per-version SQL files; idempotent (`CREATE TABLE IF NOT EXISTS`); AR-013 mirrors the convention for itests. |

## Last Updated

- **2026-07-21 (initial)** — bootstrap. Created `docs/architecture.md`, `docs/components/`,
  `docs/contracts/`, `docs/ROADMAP.md`, `docs/RUNBOOK.md`. Wave 0 declared closed.
- **2026-07-21 (Wave IT)** — drafted ADR-0001 (three-tier testing infrastructure).
  Decomposed Wave IT into 11 sub-issues AR-006 through AR-016. Added `Testing` to the
  cross-cutting track anchors.
- **2026-07-21 (queue hygiene)** — architect closed `AR-001` (moved to `Issues/done/architect/`,
  DoD-Report already present). Architect decomposed `AR-004..AR-016` into 14 developer-owned
  tasks (`DE-001..DE-014`, with `DE-013/14/15` covering Wave 3 resolver hardening and
  `DE-012` covering the Wave 2 `shard:migrate` follow-up). Files relocated from
  `Issues/open/architect/` to `Issues/open/developer/` per
  `docs/agent_context/AGENT_ISSUE_ROUTING_AND_LOCATION.md` Rule 3. The architect queue
  (`Issues/open/architect/`) now holds only architect-owned design/ADR drafts:
  `AR-002` (Wave 1 strategy extensibility ADR), `AR-003` (Wave 2 ADR + child), `AR-005`
  (Wave 4 cross-shard read coordinator ADR).
- **2026-07-21 (developer-to-architect guidance pass)** — developer session closed
  `DE-013` (precedence tests, commit `6e8a1e2`) and shipped the static parts of
  `DE-011` (commit `595e4bc`). Four issues blocked on contract-level / environment-level
  constraints surfaced to architect via `developer_to_architect_guidance` handoffs.
  Architect resolved each:
  - **ADR-0003** accepted (Wave 2 `shard:add` vs `shard:migrate` semantics). Adds
    `doctrine/migrations: ^3.7` as the bundle's first new runtime dependency since
    initial release. `AR-003` closed; `DE-012` scope-revised to permit that single dep.
  - **DE-014** scope-revised: permit a bounded source edit in
    `src/Resolver/ShardResolver.php::resolveShardIdFromCriteria` to add composite-key
    completeness check (closes the latent `array_intersect_key`-silent-success bug
    surfaced by the developer).
  - **DE-015** scope-revised: replace PHP 8.2 `WeakMap`-keyed-by-FQCN requirement with
    a PSR-6 `CacheItemPoolInterface` decorator (matches the existing
    `HashShardStrategy::cache` pattern; `psr/cache` is already a transitive dep).
  - **DE-011** split (violated `TASK_PLANNING_GUIDE.md` by bundling seven
    sub-deliverables): `DE-011-A` (envelope wrapper + counters + metrics, closed) +
    `DE-011-B` (parallel runner + CI workflow + bench cross-link + Makefile, open with
    CI-gated runtime DoD; Makefile excluded by `.gitignore` is documented as a
    project-wide pre-existing wart, out-of-scope for the issue).
- **2026-07-21 (Wave 1 + Wave 4 ADR session)** — architect closed `AR-002` (Wave 1)
  and `AR-005` (Wave 4). Both ADRs written and accepted on the same day:
  - **ADR-0002** (`docs/adr/0002-shard-strategy-extensibility.md`) — locks public API
    of `AbstractShardStrategy` (3 `protected` helpers) and concrete strategies as
    internal-only. Worked example for `TenantPrefixedStrategy`. Component doc
    `docs/components/strategy-base.md::Public API` updated with the canonical
    public-vs-internal split.
  - **ADR-0004** (`docs/adr/0004-cross-shard-read-coordinator.md`) — resolves three
    blocking open questions with bounded defaults (bypass `withShard`; generator;
    throw). New component doc `docs/components/finder.md` and new contract doc
    `docs/contracts/sharded-finder.md` added.
  - Two developer follow-ups filed: `DE-016` (Wave 1 custom-strategy integration
    test) and `DE-017` (Wave 4 `ShardedFinder` implementation). All four planned
    ADRs (ADR-0001, ADR-0002, ADR-0003, ADR-0004) are now Accepted.
- **2026-07-21 (queue hygiene, this session)** — architect queue
  (`Issues/open/architect/`) is now empty. All AR-* tasks closed (`AR-001` through
  `AR-005`). The next architect work, if any, will surface as new
  `AR-<NNN>_<slug>.md` files in `Issues/open/architect/` per the standard
  decomposition flow.
- **2026-07-21 (Wave 5 cross-cutting — PHP 8.3 migration)** — `AR-006` closed.
  ADR-0005 accepted (`docs/adr/0005-php-83-migration.md`); ships as major version
  bump to `2.0.0`. Three PHP 8.3 features adopted: typed class constants,
  `#[\Override]` attribute, `get_resource_id()`. Follow-up developer task
  `DE-018` filed. Architect queue returns to empty after this entry.
- **2026-07-21 (Wave 6 + Wave 7 + Wave 8 + Wave 9 — strategic forward plan)** —
  `AR-007`, `AR-008`, `AR-009`, `AR-010` closed. Four new ADRs (ADR-0006, ADR-0007,
  ADR-0008, ADR-0009) accepted on the same day, defining the next four waves:
  - **ADR-0006** (`docs/adr/0006-quality-gates.md`) — phpstan level 6 +
    php-cs-fixer dry-run as CI gates.
  - **ADR-0007** (`docs/adr/0007-observability.md`) — PSR-3 + EventDispatcher
    observability channel across `ShardResolver`, `ShardContext`,
    `ShardConnectionManager`, `CachedShardResolver`, `ShardedFinder`.
  - **ADR-0008** (`docs/adr/0008-multi-shard-operations.md`) — `shard:migrate --all`
    + `ShardContext::withEntities` Saga-pattern cross-shard transactions.
  - **ADR-0009** (`docs/adr/0009-admin-cli-replica-routing.md`) — three admin
    CLI commands (`shard:list`, `shard:status`, `shard:explain`) + per-shard
    read-replica routing with fallback semantics.
  Four follow-up developer tasks filed: `DE-019`, `DE-020`, `DE-021`, `DE-022`.
  All nine planned ADRs (ADR-0001..ADR-0009) are now Accepted.
