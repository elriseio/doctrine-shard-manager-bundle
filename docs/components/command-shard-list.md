---
project_slug: shard-manager
doc_slug: command_shard_list
doc_type: component
applicable_roles: [developer, fixer, code_researcher, sysadmin]
version: 1
summary: "`shard:list` admin CLI: lists the configured shards and their replica counts. Output via table (default) or JSON via --format=json."
source_artifacts:
  - docs/adr/0009-admin-cli-replica-routing.md (decision document, accepted 2026-07-21)
  - src/Command/ShardListCommand.php
  - src/Manager/ShardConnectionManager.php
  - src/Contract/ShardConnectionManagerInterface.php
tags: [admin_cli, shard_list, wave_9, de_022]
---

# Component: `shard:list` Command

## Purpose

Wave 9 / ADR-0009 admin CLI. Lists the configured shards, their strategy, total
shard count, and replica count. The fastest read-only command in the admin
tooling family; designed for both human inspection and JSON-based automation.

## Inputs / Outputs

| Argument / Option | Required | Description |
|---|---|---|
| `--format=table\|json` | no | Output format. Default: `table`. |

Columns emitted per row:

- `shard_id`
- `strategy` (defaults to `hash` when no `sharding_configs` entry exists)
- `totalShards` (defaults to `1`)
- `replica_count` (number of replicas configured for the shard)

Exit codes: `Command::SUCCESS` (0) on success, `Command::FAILURE` (1) on
configuration error (e.g. malformed shard entries).

## Configuration

```yaml
Elrise\Bundle\DoctrineShardManager\Command\ShardListCommand:
    arguments:
        $connectionManager: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface'
        $resolver: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface'
        $shardingConfigs: '%doctrine_shard.sharding_configs%'
```

`#[AsCommand(name: 'shard:list', description: 'Lists the configured shards and their replica counts.')]`
registers the command under the Symfony console application.

## Invariants

- `I-CMD-LIST-1` — Read-only: `shard:list` MUST NOT execute any query against
  any shard. The command only inspects the bundle's connection-manager config.
- `I-CMD-LIST-2` — Empty configuration prints the header row only and exits 0.
- `I-CMD-LIST-3` — `replica_count` reflects the `describeShard().replicas`
  cardinality; the shape introduced by DE-022 / ADR-0009.

## Failure Modes

| Failure | Exit code | Output |
|---|---|---|
| Malformed shard entry (no `primary` key) | 1 (failure) | propagated via `MissingShardConnectionException` |
| Unknown `--format` value | 1 (failure) | JSON branch only matches `json`; everything else falls through to `table` |

## Source

- `src/Command/ShardListCommand.php`
- `tests/Command/ShardListCommandTest.php`
- `docs/adr/0009-admin-cli-replica-routing.md`