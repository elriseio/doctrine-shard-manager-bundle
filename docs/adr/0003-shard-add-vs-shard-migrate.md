---
project_slug: shard-manager
doc_slug: adr_0003_shard_add_vs_shard_migrate
doc_type: adr
applicable_roles: [architect, developer, operator]
version: 1
summary: "Introduce a non-destructive `shard:migrate` console command that runs Doctrine Migrations on a single named shard, alongside the existing destructive `shard:add`. Closes the gap that `shard:add` drops and recreates tables and is therefore catastrophic on a populated shard. Adds `doctrine/migrations` as a runtime dependency of the bundle."
source_artifacts:
  - src/Command/AddShardCommand.php (existing destructive command)
  - docs/components/command-add-shard.md (existing `shard:add` semantics)
  - docs/RUNBOOK.md::Failure Mode 10 (`shard:add` drops existing data; current state)
  - docs/ROADMAP.md::Wave 2 (this ADR is Wave 2's decision)
  - composer.json (proposed runtime dep `doctrine/migrations`)
  - Issues/open/developer/DE-012_shard_migrate_command.md (implementation follow-up)
tags: [adr, wave_2, schema_migration, doctrine_migrations, additive, non_breaking, runtime_dep, command, scope_expansion]
---

# ADR-0003: `shard:add` (destructive) vs `shard:migrate` (additive) semantics

## Status

Accepted. Implementation follow-up filed at `Issues/open/developer/DE-012_shard_migrate_command.md`.
Approval date: 2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + scope expansion)
- developer (implementation, DE-012)

## Context

`src/Command/AddShardCommand.php` runs `SchemaTool::updateSchema($meta, saveMode: true)`
against a single shard's connection. The `saveMode: true` flag instructs
`SchemaTool::updateSchema` to **drop and recreate** every managed table. This is correct
for greenfield provisioning (an empty shard being added for the first time) but
**catastrophic on a populated shard** — every existing row is destroyed.

This is currently the only schema-management command in the bundle. Operators who need
to apply a schema change to an existing shard have to drop down to Doctrine Migrations
themselves (`bin/console doctrine:migrations:migrate --db=shard_X` after manually
re-wiring the connection), which is brittle and bypasses the bundle's connection /
strategy / DI seams.

The failure mode is documented in `docs/RUNBOOK.md::Failure Mode 10` (`shard:add`
drops existing data), and the bundle's `docs/components/command-add-shard.md::Safety
Warning` already warns operators explicitly.

## Decision

Introduce a new console command `shard:migrate` that runs **Doctrine Migrations**
against a single named shard, **additively**. The two commands co-exist; neither is
deprecated in this wave.

### Concrete properties

1. **`shard:add` stays destructive** (unchanged). Existing semantics preserved; no
   operator-visible regression.
2. **`shard:migrate` is additive**. It runs `Doctrine\Migrations\DependencyFactory`
   against the named shard's `Connection` (resolved via
   `ShardConnectionManager::getConnectionForShard($id)`) and applies pending migrations
   in order, exactly as `bin/console doctrine:migrations:migrate` does for a single
   non-sharded connection.
3. **`shard:migrate` accepts a positional `<shard-id>` argument** (required) and an
   optional `--migration-set=<name>` flag (default: latest set). Optional `--dry-run`
   flag prints the planned migrations and exits 0 without applying.
4. **Runtime dependency**: add `doctrine/migrations` (^3.7) to `composer.json` `require`.
   This is the first new runtime dependency added by the bundle since the initial
   release. Rationale: `shard:migrate` cannot be implemented without instantiating
   `Doctrine\Migrations\DependencyFactory`; the `doctrine/migrations` package is the
   Doctrine-canonical migration runner and is already a transitive dev dep through
   `doctrine/orm`'s test fixtures. Promoting it to a direct runtime dep adds ~50 KB of
   typical install size (verified via `composer show doctrine/migrations` post-add).
5. **No changes to `shard:add`'s public surface**. The destructive command is left
   alone; the new command is purely additive.
6. **DI wiring**: `shard:migrate` is auto-discovered via the
   `Symfony\Component\Console\Attribute\AsCommand` attribute (or equivalent) — no edit
   to `src/DependencyInjection/DoctrineShardExtension.php` is required.
7. **Docs**: `docs/components/command-shard-migrate.md` is added (Purpose / Inputs /
   Configuration / Invariants / Failure Modes / Source).
   `docs/components/command-add-shard.md::Safety Warning` is updated to reference
   `shard:migrate` as the additive alternative.
   `docs/RUNBOOK.md::Failure Mode 10` is updated to point at `shard:migrate` as the
   recovery path for "I ran `shard:add` on a populated shard".

### Out of scope (deferred)

- A multi-shard migration command (`shard:migrate --all`) that runs the same migration
  across every configured shard in parallel. Tracked under Wave 4+ if/when consumers
  request it. The single-shard command is the smallest viable step; multi-shard adds
  operational complexity (concurrency, partial failure semantics) that needs its own
  ADR.
- A `shard:migrate:status` / `shard:migrate:list` informational command. Deferred —
  the upstream `doctrine:migrations:status` works against a single connection; consumers
  can call it per shard via the existing connection map.
- Deprecation of `shard:add`. The destructive command is still useful for greenfield
  provisioning and emergency resets. Deprecation is a separate decision (likely Wave 5+
  once the migration story is mature).

## Alternatives

### A. Patch `shard:add` with a `--safe` flag

Non-breaking at the binary level but expands the destructive command's API surface,
making it harder to reason about which flag combination is safe. Rejected: clarity
beats surface compression here.

### B. Replace `shard:add` with `shard:migrate`

A breaking change. Forces every consumer to migrate their provisioning scripts.
Rejected: the destructive greenfield case is real and useful; preserving it costs
nothing.

### C. Skip the bundle and document "use doctrine:migrations directly"

The bundle does not own the consumer's migration configuration; running
`doctrine:migrations:migrate --db=shard_X` requires the consumer to manually reconfigure
the connection, which bypasses `ShardConnectionManager` and the bundle's DI seams.
Rejected: violates the bundle's "resolver layer transparent for application code"
property (`docs/architecture/STATUS.md::Goals`).

### D. Vendor a fork of `doctrine/migrations` into the bundle

Rejected: maintenance burden, fork-drift risk, violates the project's preference for
upstream packages.

## Consequences

Positive:

- Operators who reach for `shard:add` on a populated shard now have a non-destructive
  alternative.
- The bundle owns the per-shard connection resolution; `shard:migrate` is consistent
  with the rest of the bundle's DI / connection model.
- Recovery path for "I ran `shard:add` on a populated shard" is now in-repo
  (`docs/RUNBOOK.md::Failure Mode 10` updates to point at `shard:migrate`).
- Future multi-shard migration (`shard:migrate --all`) becomes a thin wrapper over the
  single-shard command.

Negative:

- One new runtime dependency (`doctrine/migrations`). Mitigation: the package is
  small, stable, and already a transitive dep through `doctrine/orm`. The install-size
  delta is documented in this ADR's Decision section.
- Two commands to document (`shard:add` + `shard:migrate`). Mitigation: cross-link
  between the two `docs/components/command-*.md` files; the `Safety Warning` on
  `command-add-shard.md` explicitly steers operators to `shard:migrate` for non-empty
  shards.
- Scope expansion on DE-012 (originally forbidden `composer.json` runtime deps).
  Mitigation: the scope expansion is narrow — only `doctrine/migrations` is permitted;
  no other runtime deps may be added by DE-012.

## Follow-up

- Implementation: `Issues/open/developer/DE-012_shard_migrate_command.md`
  (scope-revised by architect on 2026-07-21 to permit `doctrine/migrations` in
  `composer.json` `require`).
- Future ADR (Wave 4+): `shard:migrate --all` semantics — concurrency, partial
  failure, ordering, and the cross-shard transaction question.

## Cross-References

- `src/Command/AddShardCommand.php` — existing destructive command (unchanged)
- `docs/components/command-add-shard.md` — `shard:add` semantics + new
  cross-reference to `shard:migrate`
- `docs/components/command-shard-migrate.md` — new (added by DE-012)
- `docs/RUNBOOK.md::Failure Mode 10` — updated to point at `shard:migrate`
- `docs/architecture.md` — `I-RES1` discussion now includes "additive migration is the
  operator's escape hatch for accidental `shard:add` on a populated shard"
- `docs/ROADMAP.md::Wave 2` — this ADR is Wave 2's decision; DE-012 is the
  implementation follow-up
- `composer.json` — `doctrine/migrations: ^3.7` added to `require`
- `Issues/open/developer/DE-012_shard_migrate_command.md` — implementation follow-up
- `Issues/open/architect/AR-003_shard_migrate_adr.md` — origin proposal (now closed)
