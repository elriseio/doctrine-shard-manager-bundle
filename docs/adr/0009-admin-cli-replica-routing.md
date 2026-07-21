---
project_slug: shard-manager
doc_slug: adr_0009_admin_cli_replica_routing
doc_type: adr
applicable_roles: [architect, developer, operator]
version: 1
summary: "Introduce three admin CLI commands (shard:list, shard:status, shard:explain) for operator introspection, plus a per-shard read-replica registry with fallback semantics. Admin commands are pure additive; replica routing is opt-in (default = primary only)."
source_artifacts:
  - src/Command/ShardMigrateCommand.php (existing per ADR-0003 / DE-012; pattern reference)
  - src/Command/AddShardCommand.php (existing; pattern reference for CLI shape)
  - src/Manager/ShardConnectionManager.php (connection registry; replica extension target)
  - src/Finder/ShardedFinder.php (per ADR-0004 / DE-017; replica routing extension target)
  - docs/ROADMAP.md::Cross-Cutting Track Anchors (Admin CLI track)
  - composer.json (no new runtime deps required)
tags: [adr, wave_9, admin_cli, replica_routing, shard_list, shard_status, shard_explain, opt_in, non_breaking]
---

# ADR-0009: Admin CLI + Read Replica Routing

## Status

Accepted. Implementation follow-up filed at
`Issues/open/developer/DE-022_admin_cli_replica_routing.md`. Approval date:
2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + bounded-default resolution of two open design
  questions)
- developer (implementation, DE-022)

## Context

`docs/ROADMAP.md::Cross-Cutting Track Anchors` lists "Admin CLI" as
developer-owned with placeholder targets: `shard:list`, `shard:status`. No
implementation has shipped.

Operators currently debug shard configurations by inspecting YAML or running
custom DB queries against `doctrine_shard.connections` keys. They cannot easily
answer questions like:

- "Which shard would key `tenant_42` route to?"
- "Is shard_5 actually reachable right now?"
- "Are all 16 shards configured? What strategy + totalShards?"

A read-replica story is also missing. The bundle ships a `ShardFinder` for
cross-shard reads (per ADR-0004 / DE-017), but every read hits the primary
connection. Production deployments typically want reads routed to a per-shard
read replica (with fallback to primary if the replica is unreachable).

Wave 9 ships two capabilities as a single ADR:

1. **Admin CLI** — three new console commands for ops introspection.
2. **Replica routing** — `ShardFinder` extension to consult a per-shard
   replica registry.

## Decision

### Capability 1 — Admin CLI

Three new commands:

#### `bin/console shard:list`

| Aspect | Value |
|---|---|
| Purpose | Enumerate all configured shards with name + strategy + totalShards |
| Signature | `shard:list [--format=json\|table]` |
| Output (table) | `shard_id`, `strategy`, `totalShards`, `replica_count` columns |
| Output (json) | Array of `{shard_id, strategy, totalShards, replica_count}` |
| Exit code | `0` always (informational) |

#### `bin/console shard:status`

| Aspect | Value |
|---|---|
| Purpose | Health check each configured shard (primary + replicas) |
| Signature | `shard:status [--shard-id=<id>] [--format=json\|table]` |
| Output (table) | `shard_id`, `role`, `host`, `reachable`, `latency_ms` columns |
| Output (json) | Array of the above |
| Reachability check | `SELECT 1` query with 1s timeout |
| Exit code | `0` if all reachable; `1` if any unreachable |

#### `bin/console shard:explain`

| Aspect | Value |
|---|---|
| Purpose | Show which shard a given key routes to (without persisting) |
| Signature | `shard:explain <key> [--entity=<FQCN>]` |
| Output | `{shard_id, strategy, cache_hit_estimate}` |
| Exit code | `0` always |

### Capability 2 — Replica routing

#### Registry shape

```yaml
doctrine_shard:
    connections:
        shard_0:
            primary: 'mysql://user:pass@primary:3306/db'
            replicas:
                - 'mysql://user:pass@replica1:3306/db'
                - 'mysql://user:pass@replica2:3306/db'
        shard_1:
            primary: 'mysql://...'
            # no replicas → reads fall back to primary
```

The YAML schema is **backward-compatible**: existing single-string entries
(`shard_0: 'mysql://...'`) are interpreted as `{primary: 'mysql://...',
replicas: []}`. No existing consumer breaks.

#### Fallback semantics

When `ShardedFinder::find()` is invoked with `replica-aware = true`:

1. For each shard, pick the **first reachable replica** in registry order.
2. If no replica is reachable, fall back to the primary.
3. If the primary is unreachable, throw `\RuntimeException` (consistent with
   ADR-0007 throw-based error semantics).

Replicas are checked lazily on the first `find()` call after the bundle boots;
cached for 60 seconds (PSR-6, per ADR-0002). The cache key is per-shard.

#### Opt-in

Replica routing is **opt-in**. Consumers continue to get primary-only routing
unless they set `doctrine_shard.finder.replica_aware: true` in YAML.

#### Observability

Per ADR-0007, replica-aware `find()` calls emit:
- `ReplicaSelectedEvent(shardId, role: 'primary'|'replica', host)` per shard.
- `ReplicaUnreachableEvent(shardId, host, cause)` on connection failure.
- `ReplicaFallbackEvent(shardId, attempted_role, fallback_role)` when falling
  back from replica to primary.

### Backward compatibility

- **Admin CLI commands are additive.** No existing public API changes.
- **Replica routing is opt-in.** Default behavior (primary-only) is unchanged.
- **YAML schema is backward-compatible.** Existing single-string connection
  entries continue to work.

### Out of scope (deferred)

- **MySQL/PostgreSQL replication lag monitoring** — out of scope. A future
  ADR may add `ReplicaLagEvent` if consumers request it.
- **Read-write splitting at the connection layer** — out of scope for v1.
  The bundle ships `ShardFinder` (read paths) but does not yet auto-route
  writes through replicas. Writes always go to primary; this is documented.
- **Connection-level load balancing across replicas** — out of scope. The
  current design picks the first reachable replica; round-robin or
  least-loaded selection is a future enhancement.

## Alternatives

### A. Skip admin CLI; ship only replica routing

Half-measure. Rejected: admin CLI has near-zero implementation cost and
high operator value; it should not wait.

### B. Skip replica routing; ship only admin CLI

Half-measure. Rejected: replica routing is the more impactful capability for
production deployments; admin CLI alone is operationally incremental.

### C. Round-robin replica selection

Theoretically more balanced. Rejected: round-robin requires tracking call counts
per replica, adding state; the "first reachable in registry order" default
is simpler and matches operator expectations.

### D. Active-active multi-primary replication

Out of scope. The bundle targets primary-replica topology; active-active
requires conflict resolution (CRDTs, last-write-wins) that is not a bundle
concern.

### E. `shard:explain` for all configured entities at once

Rejected: enumerating all entities is unbounded. The command accepts a single
key + optional FQCN; bulk exploration is a CLI composition (`for key in keys;
do shard:explain $key; done`).

## Consequences

Positive:

- Operators get three first-class introspection commands; debugging no longer
  requires reading YAML.
- Read-replica routing scales read traffic without bundle-level changes.
- Both capabilities are backward-compatible.
- Replica routing emits observability events (per ADR-0007) for production
  monitoring.

Negative:

- Replica registry YAML adds a new key (`replicas: []`) that consumers may
  not notice in upgrade notes. Mitigation: the existing single-string format
  is the canonical "no replicas" case; consumers who want replicas add the
  `replicas:` key explicitly.
- `shard:status` runs a `SELECT 1` against every configured shard; on a
  large fleet (e.g., 64 shards) this is 64 round-trips. Mitigation: the
  command runs workers in parallel (per the bounded-default pattern from
  ADR-0008: `min(8, $totalShards)` workers).

## Follow-up

- Implementation: `Issues/open/developer/DE-022_admin_cli_replica_routing.md`
  (single bounded commit per `docs/agent_context/TASK_PLANNING_GUIDE.md`).
- Future ADR (Wave 9+): replica-lag-aware routing — pick the replica with the
  smallest replication lag instead of the first reachable.
- Future ADR (Wave 9+): write-write splitting — auto-route writes to a
  per-shard designated write node.

## Cross-References

- `docs/ROADMAP.md::Cross-Cutting Track Anchors` (Admin CLI track anchor)
- `src/Command/AddShardCommand.php` (pattern reference for CLI shape)
- `src/Command/ShardMigrateCommand.php` (existing per ADR-0003 / DE-012;
  pattern reference)
- `src/Manager/ShardConnectionManager.php` (connection registry; replica
  extension target)
- `src/Finder/ShardedFinder.php` (per ADR-0004 / DE-017; replica routing
  extension target)
- `docs/adr/0007-observability.md` (event emission channel for replica
  events)
- `docs/ROADMAP.md::Wave 9 — Admin CLI + Replica routing` — this ADR's
  roadmap slot
- `Issues/open/developer/DE-022_admin_cli_replica_routing.md` —
  implementation follow-up
- `Issues/open/architect/AR-010_admin_cli_replica_routing.md` — origin
  proposal (now closed)
