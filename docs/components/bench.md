# Component: phpbench Micro-Benchmark Suite

> **Status: planned (Wave IT, AR-008 / AR-009 / AR-010)**. The directory does not yet exist on
> disk; AR-008 establishes it.

## Purpose

Single-process, synthetic-shape micro-benchmarks for the bundle's hot paths. Establishes a
statistical baseline that future optimization work (Wave 3 resolver cache, Wave H2 perf) can
diff against.

## Location

`bench/` at the repo root. Pattern ported from the dbal-manager project's
`bench/` (see ADR-0001::source_artifacts).

## Inputs / Outputs

| Subject | Method | Measures |
|---|---|---|
| `bench/HashShardStrategyBench.php` | `benchResolveCacheMiss` | Cold SHA-256 + modulo path; no PSR-6. |
| `bench/HashShardStrategyBench.php` | `benchResolveCacheHit` | Warm path; mock PSR-6 returning a fixed shard id. |
| `bench/RangeShardStrategyBench.php` | `benchResolveHot` | Binary search in a 12-range table; warm path. |
| `bench/RangeShardStrategyBench.php` | `benchResolveCold` | Cold path (range table rebuild on every call). |
| `bench/UuidShardStrategyBench.php` | `benchResolve` | UUIDv7 clock_seq_low extraction. |
| `bench/UuidShardStrategyBench.php` | `benchGenerateUuid` | `generateUuidWithShard($i)` throughput. |
| `bench/ShardResolverBench.php` | `benchResolveFromEntity` | `#[Sharding]` attribute reflection cost. |
| `bench/ShardResolverBench.php` | `benchResolveFromId` | Id-based resolution (no reflection). |
| `bench/ShardResolverBench.php` | `benchResolveFromCriteria` | Composite-key extraction. |
| `bench/ShardConnectionManagerBench.php` | `benchSwitchToShard` | Pure PHP lookup + assignment overhead. |
| `bench/ShardConnectionManagerBench.php` | `benchGetConnectionForShard` | Map lookup with 4 / 16 / 64 entries. |
| `bench/ShardContextBench.php` | `benchWithShard` | `withShard($id, fn($em) => null)` round-trip. |
| `bench/ShardedRepositoryBench.php` | `benchFindOneById` | Resolver + context + repository facade throughput (mocked EM). |

All subjects use `#[BeforeMethods('setUp')]`, `#[AfterMethods('tearDown')]`, `#[Revs(N)]`, and
`#[Iterations(M)]` per the dbal-manager convention.

## Configuration

`composer.json` adds `phpbench/phpbench` as a dev dependency:

```json
{
  "require-dev": {
    "phpbench/phpbench": "^1.2"
  },
  "scripts": {
    "bench": "phpbench run --report=aggregate"
  }
}
```

Subjects read `BENCH_DATABASE_URL` only when their `setUp()` actually needs a real connection
(connection-manager and repository subjects use mocks; strategy subjects use the in-memory
strategy directly).

## Invariants

- `I-B1` — The `bench/` directory is excluded from `phpunit.xml.dist`'s default test suite (the
  filesystem scan) so `vendor/bin/phpunit` does not load bench subjects.
- `I-B2` — Subjects MUST NOT touch `src/`; they read via the public `Contract/*` interfaces only.
- `I-B3` — Subjects MUST NOT depend on the docker-compose stack; bench is single-process,
  single-PHP by design.
- `I-B4` — `composer bench` is opt-in (not CI-gated). The `aggregate` report is the only
  required output; additional reports may be added without breaking the gate.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| `phpbench/phpbench` not installed | `composer bench` fails with `command not found`; install dev deps first. |
| Subject uses a non-existent method | `phpbench` error; the bench run aborts before the aggregate report. |
| `#[Revs]` / `#[Iterations]` set too high | Long-running bench; not a failure, just slow. |

## Cross-Links

- ADR-0001 — Wave IT infrastructure; this component is layer 2 of the three-tier plan.
- `itests/README.md` (planned) — the integration LT counterpart; bench measures single-process
  micro-costs; itests measures multi-process concurrency + DB-side counters.

## Source

- `bench/README.md` (planned, AR-008)
- `bench/HashShardStrategyBench.php` (planned, AR-009)
- `bench/RangeShardStrategyBench.php` (planned, AR-009)
- `bench/UuidShardStrategyBench.php` (planned, AR-009)
- `bench/ShardResolverBench.php` (planned, AR-010)
- `bench/ShardConnectionManagerBench.php` (planned, AR-010)
- `bench/ShardContextBench.php` (planned, AR-010)
- `bench/ShardedRepositoryBench.php` (planned, AR-010)
