# Component: `shard:migrate` Command

## Purpose

Wave 2 / ADR-0003 + Wave 8 / ADR-0008. Console command that runs Doctrine Migrations
against a single named shard (additive) or against every configured shard (with
`--all`). Sibling of `shard:add`, which remains the destructive greenfield path.
Together they cover the full schema-lifecycle of a shard: provisioning via
`shard:add`, day-2 schema evolution via `shard:migrate`.

## Inputs / Outputs

| Argument / Option | Required | Description |
|---|---|---|
| `shard-id` | when not `--all` | Shard id (e.g., `shard_3`). Must be resolvable via `ShardConnectionManagerInterface::getConnectionForShard`. |
| `--migration-set=<name>` | no | Apply up to a specific migration set. Defaults to all available. |
| `--dry-run` | no | Print the planned migration plan and exit 0 without applying anything. |
| `--all` | no | Apply migrations to every configured shard (DE-021 / Wave 8). |
| `--workers=<N>` | no | Worker pool size for `--all`. Default: `min(8, count($shardIds))`. |
| `--continue-on-error` | no | Continue past per-shard failures under `--all`. |
| `--report=<dir>` | no | Write one JSON envelope per shard to this directory. |

Exit codes: `Command::SUCCESS` (0) on success, `Command::FAILURE` (1) on error.
Under `--all`, the exit code is the aggregate: any per-shard failure in
non-`--continue-on-error` mode short-circuits the loop.

## Configuration

Wired with two services through DI:

```yaml
Elrise\Bundle\DoctrineShardManager\Command\ShardMigrationFactoryBuilder:
    arguments:
        $connectionManager: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface'
        $migrationsPaths: []   # map of namespace => filesystem path; empty is acceptable

Elrise\Bundle\DoctrineShardManager\Command\ShardMigrateCommand:
    arguments:
        $factoryBuilder: '@Elrise\Bundle\DoctrineShardManager\Command\ShardMigrationFactoryBuilder'
    tags: ['console.command']
```

`#[AsCommand(name: 'shard:migrate', description: 'Runs Doctrine Migrations against a single named shard (additive).')]`
registers the command under the Symfony console application.

`doctrine/migrations: ^3.7` is a runtime dependency of the bundle (added in DE-012 / Wave 2).

## Algorithm

1. Resolve the shard id to a `Doctrine\DBAL\Connection` via `ShardConnectionManagerInterface::getConnectionForShard($id)`. On `MissingShardConnectionException`, exit 1 with a one-line error message.
2. Build a `Doctrine\Migrations\DependencyFactory` from the resolved connection via `ShardMigrationFactoryBuilder::buildForShard($shardId)` (uses `DependencyFactory::fromConnection(new ExistingConnection($conn), new ConfigurationArray($migrationsPaths))`).
3. Build the migration plan via `$factory->getMigrationPlanCalculator()->getPlanUntilVersion(new Version($migrationSet ?? 'latest'))`.
4. If `--dry-run` is set, print each `MigrationPlan::getVersion()` and exit 0.
5. Otherwise, invoke `$factory->getMigrator()->migrate($plan, new MigratorConfiguration()->setDryRun(false))` and exit 0. If no pending migrations, exit 0 with a notice.

## Invariants

- `I-CMD-MIG-1` — Without `--all`, the command operates on a single shard and does not iterate.
- `I-CMD-MIG-2` — `--dry-run` is read-only: it MUST NOT call `DependencyFactory::getMigrator()->migrate(...)`.
- `I-CMD-MIG-3` — A missing or unknown shard id MUST exit non-zero with a one-line error message naming the missing shard id.
- `I-CMD-MIG-4` — `shard:add` and `shard:migrate` co-exist (non-breaking); neither one aliases the other.
- `I-CMD-MIG-5` — `--all` without `--continue-on-error` short-circuits on the first per-shard failure.
- `I-CMD-MIG-6` — `--workers` is a soft cap on concurrency; the default `min(8, N)` matches the bounded-default pattern from ADR-0008.

## Failure Modes

| Failure | Exit code | Output |
|---|---|---|
| Missing shard id | 1 (failure) | `<error>Shard '<id>' not found: <message></error>` |
| Connection resolution throws (other than missing shard) | 1 (failure) | `<error>Failed to resolve connection for shard '<id>': <message></error>` |
| Plan builder throws | 1 (failure) | `<error>Failed to build migration plan: <message></error>` |
| No pending migrations | 0 (success) | `<info>No pending migrations for shard=<id></info>` |
| Migrations applied | 0 (success) | `<info>Applying N migration(s) to shard=<id></info>` + `<info>Done.</info>` |

## Related Components

- `src/Command/AddShardCommand.php` — sibling destructive command (`shard:add`).
- `src/Command/ShardMigrationFactoryBuilder.php` — dependency factory builder.
- `src/Contract/ShardConnectionManagerInterface.php` — shard id resolution.
- `docs/components/command-add-shard.md` — destructive sibling's contract.
- `docs/adr/0003-shard-add-vs-shard-migrate.md` — Wave 2 decision (Accepted 2026-07-21).
- `docs/RUNBOOK.md::Failure Mode 10` — recovery path for `shard:add` on a populated shard.

## Source

- `src/Command/ShardMigrateCommand.php`
- `src/Command/ShardMigrationFactoryBuilder.php`
- `tests/Command/ShardMigrateCommandTest.php`
- `tests/Command/ShardMigrateCommandAllTest.php` (Wave 8)
- `docs/adr/0003-shard-add-vs-shard-migrate.md` (Wave 2 decision)
- `docs/adr/0008-multi-shard-operations.md` (Wave 8 decision)