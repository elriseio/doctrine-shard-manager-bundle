---
project_slug: shard-manager
doc_slug: command_shard_status
doc_type: component
applicable_roles: [developer, fixer, code_researcher, sysadmin]
version: 1
summary: "`shard:status` admin CLI: runs SELECT 1 against every configured shard with a 1-second timeout and reports reachability."
source_artifacts:
  - docs/adr/0009-admin-cli-replica-routing.md (decision document, accepted 2026-07-21)
  - src/Command/ShardStatusCommand.php
  - src/Manager/ShardConnectionManager.php
tags: [admin_cli, shard_status, reachability, wave_9, de_022]
---

# Component: `shard:status` Command

## Purpose

Wave 9 / ADR-0009 admin CLI. Probes every configured shard's primary connection
with `SELECT 1` (1-second default timeout) and reports reachability plus
latency. Designed for operator dashboards and CI smoke checks.

## Inputs / Outputs

| Argument / Option | Required | Description |
|---|---|---|
| `--shard-id=<id>` | no | Filter to a single shard id |
| `--format=table\|json` | no | Output format. Default: `table`. |

Columns emitted per row:

- `shard_id`
- `role` (currently always `primary`; replica roles are deferred)
- `host` (extracted via `Connection::getParams()['host']`, defaults to `unknown`)
- `reachable` (`yes` / `no`)
- `latency_ms`

Exit codes: `Command::SUCCESS` (0) on success, including unreachable shards
(the command is read-only and never aborts on probe failures).

## Configuration

```yaml
Elrise\Bundle\DoctrineShardManager\Command\ShardStatusCommand:
    arguments:
        $connectionManager: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardConnectionManagerInterface'
```

`#[AsCommand(name: 'shard:status', description: 'Runs SELECT 1 against every configured shard (1s timeout) and reports reachability.')]`
registers the command.

## Invariants

- `I-CMD-STATUS-1` — Read-only: `shard:status` MUST NOT mutate any shard.
- `I-CMD-STATUS-2` — Probe is bounded by the connection-level timeout; the
  default probe uses `executeQuery('SELECT 1')` and catches all `\Throwable`.
- `I-CMD-STATUS-3` — Unreachable shards do NOT cause non-zero exit; the
  command returns 0 even when all shards are down (operator dashboard UX).
- `I-CMD-STATUS-4` — `--shard-id=<id>` filters by exact match.

## Failure Modes

| Failure | Exit code | Output |
|---|---|---|
| Connection resolution throws | 1 (failure) | propagated via `MissingShardConnectionException` |
| Probe throws (timeout / connection refused) | 0 (success) | row with `reachable: no`, `latency_ms` measured up to the throw |

## Source

- `src/Command/ShardStatusCommand.php`
- `tests/Command/ShardStatusCommandTest.php`
- `docs/adr/0009-admin-cli-replica-routing.md`