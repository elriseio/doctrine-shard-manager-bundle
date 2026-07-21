---
project_slug: shard-manager
doc_slug: command_shard_explain
doc_type: component
applicable_roles: [developer, fixer, code_researcher]
version: 1
summary: "`shard:explain <key>` admin CLI: explains the shard routing for a given key and optional entity FQCN."
source_artifacts:
  - docs/adr/0009-admin-cli-replica-routing.md (decision document, accepted 2026-07-21)
  - src/Command/ShardExplainCommand.php
tags: [admin_cli, shard_explain, routing, wave_9, de_022]
---

# Component: `shard:explain` Command

## Purpose

Wave 9 / ADR-0009 admin CLI. Resolves a sharding key (or composite identifier)
to its shard id and reports the strategy used. Designed for debugging routing
without exercising a real write path.

## Inputs / Outputs

| Argument / Option | Required | Description |
|---|---|---|
| `key` | yes | Sharding key value (or composite identifier) |
| `--entity=<FQCN>` | yes (effectively) | FQCN of the sharded entity; without it the command refuses to run |

JSON envelope on stdout:

```json
{
  "shard_id": "shard_2",
  "strategy": "hash",
  "cache_hit_estimate": "n/a"
}
```

`cache_hit_estimate` is a placeholder; real estimation is out of scope for
Wave 9 (no PSR-6 pool is consulted here). Future waves may wire a probe
through `CachedShardResolver`.

Exit codes: `Command::SUCCESS` (0) on success, `Command::FAILURE` (1) when
`--entity` is missing, the class does not exist, or the class has no
`#[Sharding]` attribute.

## Configuration

```yaml
Elrise\Bundle\DoctrineShardManager\Command\ShardExplainCommand:
    arguments:
        $resolver: '@Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface'
        $shardingConfigs: '%doctrine_shard.sharding_configs%'
```

## Invariants

- `I-CMD-EXPLAIN-1` — Read-only: `shard:explain` MUST NOT execute any
  write query. It only invokes `ShardResolver::resolveShardIdFromId()`.
- `I-CMD-EXPLAIN-2` — The strategy field reflects the `sharding_configs`
  entry for the entity, or `hash` when no entry exists.
- `I-CMD-EXPLAIN-3` — Missing `--entity` always exits 1; the command never
  silently picks a default entity.

## Failure Modes

| Failure | Exit code | Output |
|---|---|---|
| Missing `--entity` | 1 (failure) | `<error>--entity=<FQCN> is required to explain a shard route.</error>` |
| Unknown entity class (not in `sharding_configs`, class does not exist) | 1 (failure) | `<error>Unknown entity class '<fqcn>'.</error>` |
| Entity has no `#[Sharding]` attribute | 1 (failure) | `<error>Entity '<fqcn>' has no #[Sharding] attribute.</error>` |

## Source

- `src/Command/ShardExplainCommand.php`
- `tests/Command/ShardExplainCommandTest.php`
- `docs/adr/0009-admin-cli-replica-routing.md`