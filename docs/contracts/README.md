# Contracts

A "contract" in this bundle is a stable, public interface that consumers depend on. Each contract
file documents:

1. The PHP interface (signature, semantics).
2. Implementations shipped with the bundle.
3. Test obligations and breaking-change rules.

## Registry

| Boundary | Interface | Implementations | Status |
|---|---|---|---|
| `shard-resolver` | `ShardResolverInterface` | `ShardResolver`, `CachedShardResolver` (PSR-6 decorator) | stable |
| `shard-strategy` | `ShardStrategyInterface` | `HashShardStrategy`, `RangeShardStrategy`, `UuidShardStrategy`, plus any user-defined `app.shard_strategy` tagged service | stable |
| `shard-context` | `ShardContextInterface` | `ShardContext` | stable |
| `shard-connection-manager` | `ShardConnectionManagerInterface` | `ShardConnectionManager` | stable |
| `entity-manager-proxy` | `EntityManagerProxyInterface` | `EntityManagerProxy` | stable |
| `sharded-repository` | `ShardedRepositoryInterface` | `ShardedRepository` | stable |
| `sharded-finder` | *(no interface in v1; concrete `final` class per ADR-0004)* | `ShardedFinder` | stable |

## Compatibility Rules

- Adding a new method to a contract interface is a **breaking change** for downstream consumers
  (any class implementing it directly). Plan a deprecation cycle: add the method with a default
  implementation in PHP 8.4 / interface default method, or add a new interface that extends the
  old one.
- Adding a new implementation (e.g., a new strategy) is **non-breaking**.
- Removing a method or renaming a method is **breaking**.
- Changing a method's signature (parameter list, return type) is **breaking**.

## Versioning

The bundle follows SemVer. Contract changes are tracked in `docs/adr/` and noted in the
release notes of `CHANGELOG.md` (when the project adopts one).

## Adding a new contract

1. Add a row to the registry table above.
2. Create `docs/contracts/<boundary>.md` with the canonical shape.
3. Add the interface to `src/Contract/<Name>.php`.
4. Wire concrete implementation in `src/Resources/config/services.yaml` with an interface alias.
5. Bump `version` in `docs/architecture/STATUS.md`.
6. Document the contract test obligation in the contract file.
