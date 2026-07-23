# Architecture

> Canonical high-level architecture map for the `elriseio/doctrine-shard-manager-bundle` Symfony bundle.
> This document is the source of truth for cross-component contracts and invariants. Any change that
> touches a contract boundary (see `docs/contracts/README.md`) MUST be reflected here.

## 1. Domain

The bundle provides horizontal data sharding on top of Doctrine ORM and DBAL for Symfony 7.2 applications.
A `Shard` is a logical partition of data — typically backed by a separate database connection
(`doctrine.dbal.default_shard_0`, `..._shard_1`, ...), but the abstraction is independent of physical
layout: a shard can be a schema, a database, a host, or any addressable Doctrine `Connection`.

Sharding is **transparent** for application code: developers write a `ShardedRepository` or use
`ShardContext::withShard()`/`withEntity()` callbacks, and the bundle selects the right connection
and `EntityManager` for the requested entity.

## 2. Goals

| Goal | Description |
|---|---|
| `G1` | Transparent routing: callers do not write per-shard branching. |
| `G2` | Pluggable strategies: `hash`, `range`, `uuid` (UUIDv7) ship out of the box; custom strategies via `app.shard_strategy` tag. |
| `G3` | Dual configuration surface: PHP attribute `#[Sharding]` on entity class, or YAML under `doctrine_shard.sharding_configs`. |
| `G4` | Cache-first resolution: PSR-6 cache layer, graceful degradation on cache failure. |
| `G5` | Schema bootstrap: `bin/console shard:add <id>` provisions a shard's schema from filtered entity metadata. |
| `G6` | Doctrine 3.3 + DBAL 4.2 compatibility, PHP 8.2 strict types. |

## 3. Non-Goals

- Cross-shard transactions (XA / 2PC). Callers manage transactional boundaries per shard.
- Automatic re-sharding (live data migration between shard counts). The bundle selects the shard; migration tooling is out of scope.
- Read-replica routing. The bundle chooses a shard by key, not by read/write intent.
- A query DSL or cross-shard aggregations. Cross-shard reads must be done by the caller (or an external service).
- Multi-tenant row-level isolation. Sharding is at the connection level, not at the row filter level.

## 4. High-Level Architecture (C4 Container)

```
            +--------------------------+
            |   Symfony Application    |
            |     (consumer code)      |
            +------------+-------------+
                         |
              uses interfaces in src/Contract/
                         |
            +------------v-------------+
            |  ShardContext /          |
            |  ShardedRepository       |
            +------------+-------------+
                         |
            +------------v-------------+
            |   ShardResolver          |   <-- strategy selection, key extraction
            +------------+-------------+
                         |
            +------------v-------------+      +-----------------------+
            |   ShardStrategy (IF)    | <--> |   Hash / Range / UUID |
            +--------------------------+      +-----------------------+
                         |
            +------------v-------------+
            |  ShardConnectionManager  |   <-- DBAL Connection per shard
            +------------+-------------+
                         |
            +------------v-------------+
            |  EntityManagerProxy      |   <-- ORM EntityManager per shard
            +------------+-------------+
                         |
            +------------v-------------+
            |  Doctrine DBAL / ORM     |
            +--------------------------+
```

Layering rules (must hold):

- `Contract/*` interfaces are the only types consumers depend on directly.
- `Strategy/*` depends only on `Contract/ShardStrategyInterface` and `Config/Dto/*`.
- `Resolver/*` depends only on `Contract/*`, `Attribute/*`, and `Strategy/*` instances injected at construction.
- `Context/*` orchestrates `Resolver`, `ConnectionManager`, `EntityManagerProxy` — it does not touch Doctrine directly.
- `Manager/*` is a thin Doctrine binding layer (`ShardConnectionManager` wraps `Connection` lookup;
  `EntityManagerProxy` wraps `EntityManager` lookup).
- `Repository/*` provides a higher-level facade; it composes `ShardContext` and `ShardResolver`.
- `Listener/*` is a Doctrine event-listener adapter (currently `@deprecated` — see ADR-0001 if present).
- `Command/*` is the CLI surface (`shard:add`).
- `DependencyInjection/*` and `Resources/config/services.yaml` are the only places that wire concrete implementations to interfaces.

## 5. Shard Resolution Pipeline

```
caller  -->  ShardedRepository::findOneById(id, User::class)
                 |
                 v
           ShardResolverInterface::resolveShardIdFromId(id, User::class)
                 |
                 +-- getShardingConfig(User::class)
                 |     |  (a) shardingConfigs[User] from YAML/DI
                 |     |  (b) #[Sharding] attribute on User (reflection)
                 |
                 +-- strategies[strategyName]  (DI-injected map)
                 |
                 v
           HashShardStrategy::resolveShardId($key, $options)
                 |
                 +-- $cache?->getItem($cacheKey)   (PSR-6)
                 |     |   hit  -> return cached shard
                 |     |   miss -> compute, store, return
                 |
                 v
           "shard_3"
                 |
                 v
           ShardContext::withShard("shard_3", $cb)
                 |
                 +-- ShardConnectionManager::switchToShard("shard_3")
                 +-- EntityManagerProxy::forShard("shard_3")
                 |
                 v
           $cb($em, "shard_3")
```

The resolver contract has three entry points:

| Method | Use case |
|---|---|
| `resolveShardId(object $entity)` | Entity already exists; pull key via getter/property. |
| `resolveShardIdFromId(mixed $id, string $entityClass)` | Lookup by primary key; works without loading entity. |
| `resolveShardIdFromCriteria(array $criteria, string $entityClass)` | Lookup by arbitrary criteria; resolver extracts the configured `key` field. |

## 6. Strategies

| Strategy | Class | Key type | Determinism | Use case |
|---|---|---|---|---|
| `hash` | `HashShardStrategy` | scalar / stringifiable | Yes (SHA-256 + modulo) | Even distribution when key has no natural ordering. |
| `range` | `RangeShardStrategy` | numeric / datetime | Yes (sorted range table, binary search) | Time-series or numeric partitioning. |
| `uuid` | `UuidShardStrategy` | UUIDv7 string | Yes (clock_seq_low byte, configurable bit width) | UUIDv7 keys with shard encoded in low byte. |

All three share the `AbstractShardStrategy` base for cache key normalization and shard-id parsing.
Each strategy receives a typed config DTO (`HashShardConfig`, `RangeShardConfig`, `UuidShardConfig`)
plus an optional `Psr\Cache\CacheItemPoolInterface` and `Psr\Log\LoggerInterface`.

## 7. Configuration

Two surfaces, single source of truth (later wins):

1. PHP attribute on the entity class:

   ```php
   #[Sharding(strategy: 'hash', key: 'userId', shardCount: 4)]
   class User { ... }
   ```

2. YAML under `config/packages/doctrine_shard.yaml`:

   ```yaml
   doctrine_shard:
     shard:
       hash: { total_shards: 4, shard_prefix: 'shard_', shard_index_offset: 0 }
       range: { ... }
       uuid: { ... }
     sharding_configs:
       App\Entity\User:
         strategy: hash
         key: userId
         shardCount: 4
   ```

The DI extension converts YAML to parameters (`doctrine_shard.shard`, `doctrine_shard.sharding_configs`),
then `services.yaml` builds the strategy services, `ShardConfigFactory` produces the typed DTOs, and
`ShardResolver` is constructed with the strategies map plus the sharding configs map.

## 8. Public Service Surface

Services registered as `public: true` (effective via `Contract/*` aliases):

| Service ID | Type |
|---|---|
| `Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface` | alias of `ShardResolver` |
| `Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface` | alias of `ShardConnectionManager` |
| `Elrise\Bundle\DoctrineShardManager\Contract\EntityManagerProxyInterface` | alias of `EntityManagerProxy` |
| `Elrise\Bundle\DoctrineShardManager\Contract\ShardContextInterface` | alias of `ShardContext` |
| `Elrise\Bundle\DoctrineShardManager\Contract\ShardedRepositoryInterface` | alias of `ShardedRepository` |

Tagged services:

- `app.shard_strategy` — every strategy implementation; `ShardResolver` aggregates them by name.

## 9. Invariants

- `I1` — **Single resolver per process.** `ShardResolver` is registered as a singleton; consumers must not re-instantiate it. Two resolvers would diverge on attribute-vs-config priority.
- `I2` — **Strategy name is the contract key.** `sharding_configs.<class>.strategy` MUST match one of the registered `app.shard_strategy` tagged services; otherwise `RuntimeException("Unknown sharding strategy: ...")` at resolve time.
- `I3` — **Sharding config key is unique per entity class.** When both `sharding_configs` and `#[Sharding]` are present, the `sharding_configs` entry wins (DI-supplied configs are checked first in `ShardResolver::getShardingConfig`).
- `I4` — **Connection and EntityManager are looked up by the same shard id.** `ShardConnectionManager::switchToShard($id)` and `EntityManagerProxy::forShard($id)` MUST agree on the existence of `$id`; otherwise `MissingShardConnectionException` and `MissingEntityManagerException` are raised independently.
- `I5` — **Cache failures are non-fatal.** Strategies catch all `\Exception` from the cache pool, log a warning, and fall through to the direct computation path.
- `I6` — **`ShardContext::withShard()` is re-entrant only on the same thread / coroutine.** The `currentShardId` and `currentConnection` fields are process-local state; concurrent callers will race. Callers that need concurrency must serialize shard transitions.
- `I7` — **`ShardResolverListener` is deprecated.** It is kept for backward compatibility but no longer wired by default in `services.yaml`. New consumers should use `ShardedRepository` or `ShardContext`.

## 10. Failure Modes

See `docs/RUNBOOK.md` for the triage procedure. Quick reference:

| Failure | First signal | Likely cause |
|---|---|---|
| `MissingShardConnectionException` | RuntimeException during resolve | YAML `connections` map missing entry for the resolved shard id |
| `MissingEntityManagerException` | RuntimeException during resolve | YAML `entity_managers` map missing entry for the resolved shard id |
| `Unknown sharding strategy: <name>` | RuntimeException from `ShardResolver` | `app.shard_strategy` tag missing for the configured name |
| `No sharding config or attribute found for <class>` | RuntimeException from `ShardResolver::getShardingConfig` | `sharding_configs` empty and class has no `#[Sharding]` |
| `Range min > max` / `Overlapping ranges` | InvalidArgumentException at boot | Range strategy config has invalid ranges |

## 11. Diagrams

A future AD series will cover:

- ADR-0001 — listener deprecation (drafted in code; needs decision text).
- ADR-0002 — strategy extensibility contract (public vs internal symbols).
- ADR-0003 — schema bootstrap workflow and migration story.

See `docs/adr/` for the index.

## 12. Testing Layer (Wave IT, planned)

A three-tier testing layer complements the production layer. It is **not part of the runtime
contract**; nothing under `tests/`, `bench/`, `itests/`, or `.github/workflows/` ships to
consumers. The layer is documented for transparency and so that contributors know where to
add coverage.

| Tier | Location | Tooling | Scope | Source-of-truth file |
|---|---|---|---|---|
| Unit | `tests/` | PHPUnit `^12.1` | Mock-based contract semantics; no Docker. | `phpunit.xml.dist` |
| Fixture SQL | `tests/_db/` | Plain SQL + `#[RequiresDatabase]` trait | Per-DB-version DDL fixtures for opt-in unit tests. | (planned, AR-006) |
| Micro-bench | `bench/` | `phpbench/phpbench` `^1.2` | Single-process synthetic-shape micro-costs; statistical aggregate report. | (planned, AR-008..AR-010) |
| Integration LT | `itests/` | bash + docker compose + PHP CLI scenarios | Real MySQL 8.4 + PostgreSQL 16; multi-process, DB-side counters, fixed JSON envelope. | (planned, AR-011..AR-016) |
| CI gate | `.github/workflows/` | GitHub Actions | `tests.yml` (PHPUnit matrix) + `itests-smoke.yml` (small itests workload). | (planned, AR-016) |

The seven invariants that govern this layer live in `docs/adr/0001-testing-infrastructure.md`.
Briefly:

1. **Bounded scope.** Wave IT files live only under `tests/_db/`, `bench/`, `itests/`, or
   `.github/workflows/`. No edits to `src/`, `tests/*Test.php` (existing), `composer.json`
   runtime deps, `phpunit.xml.dist`, or pre-existing workflows.
2. **Self-contained.** `itests/docker-compose.yml` brings up real DBs with healthchecks.
3. **CLI scenarios.** Each scenario is `php itests/scenarios/<name>.php` with one JSON line.
4. **Concurrency-capable.** `itests/runner/parallel.php` drives multiple processes.
5. **Metrics contract.** Fixed JSON envelope shape; new fields may be added, existing
   fields MUST NOT be renamed.
6. **CI smoke gate.** `.github/workflows/itests-smoke.yml` runs on every push to `develop`
   and PR into `master`.

Layering rule: the testing layer depends on the production layer (it imports the public
contracts), never the reverse. A test file MUST NOT use a non-public class from `src/`; if
the test needs internal state, refactor the production code to expose the missing seam.

## 13. Cross-References

- `docs/components/README.md` — component registry.
- `docs/contracts/README.md` — contract registry.
- `docs/ROADMAP.md` — planned work and active waves.
- `docs/RUNBOOK.md` — first-30-minutes triage.
- `docs/architecture/STATUS.md` — meta-document for this project.
- `docs/adr/0001-testing-infrastructure.md` — Wave IT ADR (three-tier testing).
