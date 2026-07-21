# Integration Load-Testing Pipeline

This directory contains the CLI-driven integration load-testing pipeline for the bundle. It
runs the bundle's real classes against real MySQL 8.4 and PostgreSQL 16 instances under
controlled concurrency, with a fixed JSON metrics contract and a CI smoke gate. It is the
third tier of the three-tier testing infrastructure established in `ADR-0001`.

## Prerequisites

- PHP 8.2 or newer.
- Composer dependencies installed with `composer install`.
- Docker Engine with the Compose plugin available.
- No external database required; the compose stack brings up MySQL 8.4 and PostgreSQL 16 in
  named containers with healthchecks.
- The integration tests do not depend on any running app; the bundle ships no Symfony app, and
  the scenarios speak to DBAL directly.

## Bootstrap

```bash
composer install
bash itests/bin/itests-up.sh
```

The `itests-up.sh` wrapper delegates to `docker compose -f itests/docker-compose.yml up -d
--wait` and waits for both `mysql` and `postgres` healthchecks to pass before returning. Default
ports (33061 for MySQL, 54321 for PostgreSQL) are offset from the dbal-manager project's stack
so the two stacks can coexist on the same host.

## How it differs from `bench/`

| Concern | `bench/` | `itests/` |
|---|---|---|
| Process model | Single PHP process, `Revs` / `Iterations` loops. | Multi-process; bounded worker pool via `proc_open`. |
| Database | None by default; subjects that read DBAL opt in via `BENCH_DATABASE_URL`. | Required: MySQL 8.4 + PostgreSQL 16 via Compose. |
| Metric surface | phpbench aggregate (mode / time / memory). | Fixed JSON envelope: `scenario_result`, `db_counters`, `latency_ms`. |
| Concurrency signal | None; one PHP process per subject. | Bounded worker pool; cross-shard bleed detection. |
| Outputs | phpbench HTML / aggregate reports in `bench/.bench/`. | One JSON line per scenario on stdout; full envelope in `itests/reports/*.json`. |
| CI gate | None; opt-in via `composer bench`. | Required: `.github/workflows/itests-smoke.yml` runs on push to `develop` and PRs to `master`. |
| Operator artefact | None. | `itests/reports/*.json` per run (gitignored). |
| Failure mode | phpbench report exposes regressions over time. | Envelope carries `errors > 0`; CI fails on `errors > 0`. |
| Scope boundary | Subjects stay under `bench/`; no DB / no Symfony kernel. | Files stay under `itests/`; no edits to `src/`, `tests/`, `composer.json` runtime deps. |

The two layers are complementary: `bench/` measures the in-process cost of a strategy, while
`itests/` measures end-to-end behaviour against a real DB under controlled load.

## Layout

| Subdirectory | Owner issue | Purpose |
|---|---|---|
| `bin/` | AR-012, AR-013, AR-014, AR-016 | Operator-local Compose wrappers and CLI drivers: `itests-up.sh`, `itests-down.sh`, `itests-status.sh`, `itests-ps.sh`, `migrate-up.sh`, `seed.sh`, `run-scenario.sh`, `db-counters.sh`. |
| `migrations/` | AR-013 | Per-DDL SQL files for MySQL 8.4 and PostgreSQL 16 (parallel shape). Tables are `bench_itests_*` to avoid collision with other workloads on the same DB. |
| `fixtures/` | AR-014 | DTO factory (`factory.php`) providing deterministic `userRow`, `orderRow`, `eventRow` generators keyed to the bundle's strategies. |
| `scenarios/` | AR-015 | CLI scenarios; one JSON line on stdout each. Initial set: `shard_resolution_hash`, `shard_resolution_range`, `shard_resolution_uuid`, `shard_resolution_custom_strategy`, `bulk_write_per_shard`, `cross_shard_lookup`. |
| `runner/` | AR-016 | Metrics collector (`metrics.php`, fixed JSON envelope) + parallel runner (`parallel.php`, bounded worker pool via `proc_open`). |
| `reports/` | AR-016 | Per-run JSON artefacts emitted by the runner; gitignored (operator-local). |

## Running a scenario

Each scenario is a self-contained PHP CLI script that emits one JSON line on stdout and writes
`##CHUNK_BOUNDARY## <hrtime>` markers to stderr for per-chunk latency. The runner
(`itests/runner/metrics.php`) wraps each scenario in the canonical envelope:

```json
{
  "envelope_version": 1,
  "run_id": "<uuid>",
  "scenario": "shard_resolution_hash",
  "vendor": "mysql",
  "host": "<hostname>",
  "started_at": "<iso8601>",
  "finished_at": "<iso8601>",
  "scenario_result": { "rows": 1000, "chunk": 100, "duration_s": 0.234, "ops_per_sec": 4273, "peak_rss_bytes": 4194304, "errors": 0 },
  "db_counters": { "Com_insert": 1000, "Innodb_rows_inserted": 1000 },
  "latency_ms": { "p50": 1.2, "p95": 2.4, "p99": 3.1, "samples": 9 },
  "errors": 0
}
```

The runner is invoked through `itests/bin/run-scenario.sh <scenario-name> --vendor=mysql
--rows=1000`. Single-process mode is the CI smoke default; parallel mode is opt-in and runs N
worker processes via `proc_open`.

## Adding a new scenario

1. Choose one bundle behaviour that warrants an empirical end-to-end signal under real DB load.
2. Add `itests/scenarios/<name>.php` with the standard flags (`--dsn`, `--rows`, `--chunk`,
   `--reset`, `--warmup`). Use `Doctrine\DBAL\DriverManager` directly; do not boot a Symfony
   kernel.
3. Emit one JSON line on stdout matching the `scenario_result` contract. On DBAL exception,
   emit a one-line error JSON and exit non-zero.
4. Write `##CHUNK_BOUNDARY## <hrtime>` markers to stderr for each chunk boundary so the
   runner can compute p50 / p95 / p99.
5. Add the scenario to the table in `docs/components/itests-pipeline.md` and to the
   `## Scenarios` section above.

## Invariants

The seven properties from `ADR-0001::Decision` hold for every Wave IT file in this directory:

1. Unit tests remain in `tests/`. The mock-based contract tests stay where they are; the
   load-testing pipeline is a complementary layer, not a replacement.
2. Per-DB-version SQL fixtures live in `tests/_db/`. The itests migrations are the parallel
   operator-local fixture set; the two are intentionally separate because the itests stack is
   self-contained and does not depend on `tests/_db/`.
3. Micro-benchmarks live in `bench/` driven by `phpbench/phpbench`. The itests layer does
   not duplicate micro-bench subjects; both layers reference the same hot paths but with
   different process models.
4. Integration load-testing lives in `itests/`. The compose stack brings up MySQL 8.4 and
   PostgreSQL 16 with healthchecks, named volumes, and explicit ports (33061 / 54321). The
   subsystem does not depend on any external DB.
5. DB-side counter reader at `itests/bin/db-counters.sh` captures a stable row set per
   vendor (`SHOW GLOBAL STATUS` for MySQL; `pg_stat_database` + optional
   `pg_stat_statements` for PostgreSQL) before / after each scenario run. The runner computes
   the per-key delta and emits it as the envelope's `db_counters` field.
6. CI smoke gate at `.github/workflows/itests-smoke.yml` runs a small workload (1k rows, 1
   worker, MySQL + PostgreSQL as GitHub Actions service containers) on every push to
   `develop` and on PRs into `master`. Failure blocks merge; the workflow uploads
   `itests/reports/*.json` as a build artefact (retention 14d).
7. Bounded scope. Every Wave IT file lives under `itests/` or `.github/workflows/`. No edits
   to `src/`, `tests/*Test.php` (existing), `composer.json` runtime deps, `phpunit.xml.dist`
   (existing), or the existing `.github/workflows/tests.yml` (does not exist yet). The only
   new workflow file allowed is `.github/workflows/itests-smoke.yml`.

## itests-specific invariants

In addition to the seven ADR-0001 properties, the itests layer enforces six operational
invariants (`I-IT1` through `I-IT6`) tracked in `docs/components/itests-pipeline.md`:

- `I-IT1` — Bounded scope: every Wave IT file lives under `itests/` (or `.github/workflows/`).
- `I-IT2` — Self-contained: the compose stack brings up MySQL 8.4 and PostgreSQL 16; no
  external DB is required.
- `I-IT3` — CLI scenarios: each scenario is runnable as `php itests/scenarios/<name>.php`.
- `I-IT4` — Concurrency-capable: `itests/runner/parallel.php` drives multiple processes via
  `proc_open` with a bounded worker pool.
- `I-IT5` — Metrics contract: fixed JSON envelope shape; new fields MAY be added, existing
  fields MUST NOT be renamed.
- `I-IT6` — CI smoke gate: `.github/workflows/itests-smoke.yml` runs on push to `develop`
  and PRs to `master`.

## Status

Active, Wave IT. The architectural decision lives in
[`ADR-0001`](../adr/0001-testing-infrastructure.md); the component contract is
[`docs/components/itests-pipeline.md`](../components/itests-pipeline.md). The wave plan and
acceptance criteria for the remaining sub-issues are tracked in
[`docs/ROADMAP.md`](../ROADMAP.md) under the Wave IT entry.

## References

- [`docs/adr/0001-testing-infrastructure.md`](../adr/0001-testing-infrastructure.md) — the
  three-tier testing decision.
- [`docs/components/itests-pipeline.md`](../components/itests-pipeline.md) — the itests
  component contract.
- [`docs/architecture.md`](../architecture.md) — the bundle's invariants; the itests
  scenarios explicitly cover `I2` (strategy precedence), `I4` (connection / EM coordination),
  and `I5` (cache failure).
- `bench/README.md` — micro-bench counterpart (layer 2 of the three-tier plan).
- `tests/_db/README.md` — per-DB-version SQL fixture convention used for unit tests with the
  `#[RequiresDatabase]` trait.