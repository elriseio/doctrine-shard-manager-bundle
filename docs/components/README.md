# Components

This directory holds one Markdown file per logical component of the bundle. A "component" is a
self-contained subsystem with its own contract, configuration, and failure modes. Each component
file follows the canonical shape:

1. **Purpose** — what the component is for.
2. **Inputs / Outputs** — public surface.
3. **Configuration** — how it is wired at runtime.
4. **Invariants** — what MUST hold true.
5. **Failure Modes** — what goes wrong and how it surfaces.
6. **Related Contracts** — `docs/contracts/<boundary>.md` references.
7. **Source** — relative paths into `src/`.

## Registry

| Slug | Component | Source root | Status |
|---|---|---|---|
| `attribute-sharding` | `#[Sharding]` attribute | `src/Attribute/Sharding.php` | stable |
| `config-dto` | Strategy config DTOs | `src/Config/Dto/` | stable |
| `config-converter` | snake_case -> camelCase key normalizer | `src/Config/ShardConfigConverter.php` | stable |
| `config-factory` | DTO factory wired to YAML params | `src/Config/ShardConfigFactory.php` | stable |
| `strategy-base` | Shared abstract strategy | `src/Strategy/AbstractShardStrategy.php` | stable |
| `strategy-hash` | Hash-based shard selector | `src/Strategy/HashShardStrategy.php` | stable |
| `strategy-range` | Range-table shard selector | `src/Strategy/RangeShardStrategy.php` | stable |
| `strategy-uuid` | UUIDv7-embedded shard selector | `src/Strategy/UuidShardStrategy.php` | stable |
| `resolver` | Entity -> shard-id resolver | `src/Resolver/ShardResolver.php` | stable |
| `manager-connection` | DBAL connection registry | `src/Manager/ShardConnectionManager.php` | stable |
| `manager-em-proxy` | ORM EntityManager registry | `src/Manager/EntityManagerProxy.php` | stable |
| `context` | Callback scoping context | `src/Context/ShardContext.php` | stable |
| `repository` | Facade repository | `src/Repository/ShardedRepository.php` | stable |
| `listener` | Doctrine event listener adapter | `src/Listener/ShardResolverListener.php` | deprecated |
| `command-add-shard` | CLI: bootstrap shard schema | `src/Command/AddShardCommand.php` | stable |
| `extension-di` | DI extension | `src/DependencyInjection/DoctrineShardExtension.php` | stable |
| `configuration` | Bundle config tree | `src/DependencyInjection/Configuration.php` | stable |
| `bundle` | Bundle entrypoint | `src/ElriseDoctrineShardBundle.php` | stable |
| `db-fixtures` | Per-DB-version SQL fixtures + `#[RequiresDatabase]` trait | `tests/_db/` | planned (AR-006) |
| `bench` | phpbench micro-benchmark suite | `bench/` | planned (AR-008..AR-010) |
| `itests-pipeline` | Integration load-testing pipeline | `itests/` | planned (AR-011..AR-016) |
| `ci-workflow` | GitHub Actions workflows (PHPUnit + itests smoke) | `.github/workflows/` | planned (AR-016) |

## Adding a new component

1. Add a row to the registry table above.
2. Create `docs/components/<slug>.md` with the canonical shape.
3. Add a row to `docs/contracts/README.md` if the component introduces a new contract boundary.
4. Bump `version` in `docs/architecture/STATUS.md` if the addition is part of a wave.
