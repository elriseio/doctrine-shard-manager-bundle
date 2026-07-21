# Component: `EntityManagerProxy`

## Purpose

ORM `EntityManagerInterface` registry keyed by shard id. Holds the currently active `EntityManager`
and proxies `forShard()` through `ShardConnectionManager::switchToShard()` so that connection and
entity-manager state stay aligned.

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `forShard(string $shardId): EntityManagerInterface` | shard id | Doctrine `EntityManagerInterface` |
| `getCurrentEntityManager(): EntityManagerInterface` | — | currently active EM |
| `getEntityManagers(): array` | — | map of all EMs |
| `getAvailableShards(): array` | — | list of registered shard ids |

## Configuration

`services.yaml`:

```yaml
Elrise\Bundle\DoctrineShardManager\Manager\EntityManagerProxy:
```

`$entityManagers` is injected as `array<string, EntityManagerInterface>` (typically the
`entity_managers` YAML parameter under `doctrine_shard`). Provided by the consumer application.

## Invariants

- `I-EP1` — `$entityManagers` is immutable after construction (`readonly`).
- `I-EP2` — `forShard` and `ShardConnectionManager::switchToShard` MUST agree on the shard id;
  otherwise `MissingEntityManagerException` is raised by this component after the connection has
  already been switched — see `docs/architecture.md::I4`.
- `I-EP3` — `getAvailableShards` returns the keys of `$entityManagers`, not of `$connections`; the
  two lists MUST be kept aligned by the consumer.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Unknown shard id | `MissingEntityManagerException("EntityManager for shard '<id>' not found.")` |
| `getCurrentEntityManager` before any `forShard` | `MissingEntityManagerException("Current EntityManager is not set.")` |

## Related Contracts

- `docs/contracts/entity-manager-proxy.md` — interface implemented.
- `docs/components/manager-connection.md` — coordinated partner.

## Source

- `src/Manager/EntityManagerProxy.php`
