# Component: `shard:add` Command

## Purpose

Console command that initializes the schema of a single shard. It filters Doctrine entity metadata
to only those classes carrying `#[Sharding]` (so non-shared entities are not created on the shard)
and runs `SchemaTool::updateSchema()` with `saveMode: true` (drop-and-recreate semantics).

## Inputs / Outputs

| Argument | Required | Description |
|---|---|---|
| `shard` | yes | Shard id (e.g., `shard_3`). Must match a registered EntityManager. |

Exit codes: `Command::SUCCESS` (0) on success, `Command::FAILURE` (1) on error.

## Configuration

The command is wired with `$entityManagers` (map of shard id → `EntityManagerInterface`). Provided
by the consumer application; the bundle does not register EntityManagers by itself.

```yaml
Elrise\Bundle\DoctrineShardManager\Command\AddShardCommand:
    tags: ['console.command']
```

`#[AsCommand(name: 'shard:add', description: 'Adds a new shard and initializes its schema')]`
registers the command under the Symfony console application.

## Algorithm

1. Validate the shard argument is present and matches a registered EM.
2. Filter `EntityManagerInterface::getMetadataFactory()->getAllMetadata()` to only classes that
   carry `#[Sharding]` (via reflection).
3. If empty, print a notice and exit success.
4. Apply `SchemaTool::updateSchema($filteredMetadata, saveMode: true)` — note: `saveMode: true`
   means **drop and recreate**, which is intentional for greenfield shard provisioning. Existing
   data is destroyed.

## Invariants

- `I-CMD1` — Only entities with `#[Sharding]` are touched on the shard. Plain entities are NOT
  created on shard connections even if the consumer has multiple EM configurations.
- `I-CMD2` — `saveMode: true` is the documented behavior. Consumers that want additive migration
  must use Doctrine Migrations instead of this command.

## Failure Modes

| Failure | Exit code | Output |
|---|---|---|
| Empty `$entityManagers` | 0 (success) | `<comment>The list of entity managers is empty...</comment>` |
| Unknown shard id | 1 (failure) | `<error>Shard '<id>' not found. Available: [...]</error>` |
| EM connection is not `Doctrine\DBAL\Connection` | 1 (failure) | `<error>Connection for '<id>' is not a Doctrine\DBAL\Connection.</error>` |
| No sharded entities for the shard | 0 (success) | `<comment>No sharded entities for '<id>'.</comment>` |
| `SchemaTool` throws | 1 (failure) | `<error>Error: <message></error>` |

## Safety Warning

`saveMode: true` will drop all existing tables for the filtered entities on the shard before
recreating them. This is the intended behavior for provisioning new shards but is destructive.
Do not run against a populated shard without backing up first.

For additive schema changes on a populated shard, use `bin/console shard:migrate <shard-id>`
instead. It runs Doctrine Migrations on the shard connection and is documented at
`docs/components/command-shard-migrate.md` (Wave 2, ADR-0003).

## Related Components

- `docs/components/resolver.md` — uses `#[Sharding]` attribute to filter entities.
- `docs/components/attribute-sharding.md` — filter criterion.

## Source

- `src/Command/AddShardCommand.php`
