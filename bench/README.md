# Micro-Benchmarks

This directory contains single-process phpbench subjects for the bundle's hot paths. Subjects
measure synthetic in-memory operations and are separate from the Docker-backed integration load
tests in `itests/`.

## Prerequisites

- PHP 8.2 or newer.
- Composer dependencies installed with `composer install`.
- `phpbench/phpbench` available through the development dependencies.
- A database is not required for strategy subjects. Subjects that add a real connection must use
  `BENCH_DATABASE_URL` and must document the required schema.

## Bootstrap

```bash
composer install
```

The benchmark suite is intentionally opt-in. It does not run as part of PHPUnit and does not
require the integration load-testing services.

## Running benchmarks

Run the aggregate report through the Composer script:

```bash
composer bench
```

Run a single subject or inspect phpbench options directly when narrowing an investigation:

```bash
vendor/bin/phpbench run bench/HashShardStrategyBench.php --report=aggregate
vendor/bin/phpbench --help
```

Benchmark output is generated locally. Record a representative sample in this README only when
a subject issue requires a baseline update; do not commit live machine output.

## Sample Report

Run on PHP 8.5 with one revision and one iteration as a representative smoke sample; the
live report supersedes this snapshot.

| Subject | Time |
|---|---|
| `HashShardStrategyBench::benchResolveCacheMiss` | 76.526 ms |
| `HashShardStrategyBench::benchResolveCacheHit` | 122.668 ms |
| `HashShardStrategyBench::benchResolveKeyTypes` | 82.030 ms |
| `RangeShardStrategyBench::benchResolveHot` | 57.120 ms |
| `RangeShardStrategyBench::benchResolveCold` | 525.196 ms |
| `UuidShardStrategyBench::benchResolve` | 60.032 ms |
| `UuidShardStrategyBench::benchGenerateUuid` | 122.089 ms |
| `ShardResolverBench::benchResolveFromEntity` | 20.000 μs |
| `ShardResolverBench::benchResolveFromId` | 16.000 μs |
| `ShardResolverBench::benchResolveFromCriteria` | 25.000 μs |
| `ShardConnectionManagerBench::benchSwitchToShard4` | 2.000 μs |
| `ShardConnectionManagerBench::benchSwitchToShard16` | 1.000 μs |
| `ShardConnectionManagerBench::benchSwitchToShard64` | 1.000 μs |
| `ShardConnectionManagerBench::benchGetConnectionForShard4` | 1.000 μs |
| `ShardConnectionManagerBench::benchGetConnectionForShard16` | 0.000 μs |
| `ShardConnectionManagerBench::benchGetConnectionForShard64` | 0.000 μs |
| `ShardContextBench::benchWithShard` | 1.000 μs |
| `ShardContextBench::benchWithEntity` | 2.000 μs |
| `ShardedRepositoryBench::benchFindOneById` | 765.000 μs |

## Subject plan

| Subject | Owner issue | Scope |
|---|---|---|
| `HashShardStrategyBench.php` | AR-009 / DE-004 | Hash resolution cache miss, cache hit, and key shapes. |
| `RangeShardStrategyBench.php` | AR-009 / DE-004 | Hot and cold range resolution. |
| `UuidShardStrategyBench.php` | AR-009 / DE-004 | UUID resolution and UUID generation. |
| `ShardResolverBench.php` | AR-010 / DE-005 | Entity, id, and composite-criteria resolution. |
| `ShardConnectionManagerBench.php` | AR-010 / DE-005 | Shard switching and connection map lookup. |
| `ShardContextBench.php` | AR-010 / DE-005 | `withShard` and entity context callbacks. |
| `ShardedRepositoryBench.php` | AR-010 / DE-005 | Repository facade lookup throughput. |

All subjects use the dbal-manager convention: `#[BeforeMethods('setUp')]`,
`#[AfterMethods('tearDown')]`, `#[Revs(N)]`, and `#[Iterations(M)]`. Strategy subjects construct
production strategies directly and do not read `BENCH_DATABASE_URL`.

## Adding a new bench subject

1. Choose one production hot path and define the single operation being measured.
2. Add one `*Bench.php` subject under this directory with deterministic setup data.
3. Keep database access out of `setUp()` unless the operation explicitly measures a real connection.
4. Use bounded `Revs` and `Iterations` values suitable for local and CI-adjacent runs.
5. Add the subject and its owner issue to the table above.
6. Run `composer bench --report=aggregate` and record only a representative sample when required.

## Integration load-testing

Micro-benchmarks measure single-process costs. The multi-process, database-backed load-testing
pipeline is documented in `itests/README.md` and its component contract is described in
`docs/components/itests-pipeline.md`.

The two pipelines share a single connection env contract. Subjects and scenarios both read
the same env vars; the canonical alias is `BENCH_DATABASE_URL`. Micro-benchmarks consume it
when a subject needs a real connection (`vendor/bin/phpbench run ... --report=aggregate`);
the integration load-testing harness resolves it from the same variable through
`itests/bin/run-scenario.sh` and the per-vendor `itests/docker-compose.yml`. Setting
`BENCH_DATABASE_URL` once is enough to opt both pipelines into the same DSN.

The harness emits one canonical envelope per scenario run with keys
`envelope_version`, `run_id`, `scenario`, `vendor`, `host`, `started_at`, `finished_at`,
`scenario_result`, `db_counters`, `latency_ms`, `errors`. CI smoke lives at
`.github/workflows/itests-smoke.yml` and is the only place where the cross-vendor matrix
(mysql × pg × 5 scenarios) is exercised end-to-end.

## References

- `docs/components/bench.md` — benchmark component contract.
- `docs/components/itests-pipeline.md` — integration load-testing contract.
- `docs/adr/0001-testing-infrastructure.md` — three-tier testing decision.
