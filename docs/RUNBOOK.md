# Runbook

> First-30-minutes triage guide for the bundle. Each section is a real failure mode with a
> deterministic escalation path.

## TL;DR — Decision Tree

```
RuntimeException during shard resolution
├── "No sharding config or attribute found for <class>"
│       → Add #[Sharding] attribute OR sharding_configs entry. See "Missing config".
├── "Unknown sharding strategy: <name>"
│       → Add the strategy service with tag app.shard_strategy. See "Unknown strategy".
├── "Cannot extract sharding key '<key>' from <class>"
│       → Entity lacks the getter/property. See "Missing key".
└── Other
        → Run `bin/console shard:add --help` and `bin/console debug:container` to verify wiring.

MissingShardConnectionException / MissingEntityManagerException
├── at request time → YAML `connections` / `entity_managers` map missing entry
└── at boot time   → check `services.yaml` aliases for typos

"Overlapping ranges" / "Range min > max"
        → Fix doctrine_shard.shard.range.range_table in YAML.
```

## Failure Modes

### 1. `No sharding config or attribute found for <FQCN>`

**Symptom:** `RuntimeException` thrown from `ShardResolver::getShardingConfig` during the first
request that touches the entity.

**Root cause:** neither `doctrine_shard.sharding_configs.<FQCN>` nor `#[Sharding]` on the entity
class is configured.

**Fix:**

1. Add `#[Sharding(strategy: '...', key: '...', shardCount: N)]` to the entity class, OR
2. Add the FQCN entry under `doctrine_shard.sharding_configs.<FQCN>` in YAML.

**Verification:** re-run the failing request; the exception should be gone.

### 2. `Unknown sharding strategy: <name>`

**Symptom:** `RuntimeException` thrown from `ShardResolver::getStrategy` during shard resolution.

**Root cause:** `sharding_configs.<FQCN>.strategy` (or `#[Sharding(strategy: ...)]`) names a
strategy that is not registered with the `app.shard_strategy` tag.

**Fix:**

1. Verify the bundle's defaults are present: `bin/console debug:container --tag=app.shard_strategy`.
2. If the strategy name is custom, register the service with the `app.shard_strategy` tag.
3. If the strategy name is misspelled, fix the YAML or the attribute.

**Verification:** re-run `debug:container --tag=app.shard_strategy` and confirm the missing
strategy shows up.

### 3. `Cannot extract sharding key '<key>' from <FQCN>`

**Symptom:** `RuntimeException` thrown from `ShardResolver::extractSingleKey` during shard resolution.

**Root cause:** the entity class lacks a `get<Key>()` method and a public `$<key>` property.

**Fix:**

1. Add a public `get<Key>(): <Type>` method, OR
2. Add a public `$<key>` property, OR
3. Fix the configured key name in `sharding_configs.<FQCN>.key` to match an existing member.

**Verification:** the entity now serializes the key without throwing.

### 4. `MissingShardConnectionException: Connection for shard '<id>' not found.`

**Symptom:** at request time, `ShardConnectionManager::getConnectionForShard($id)` throws.

**Root cause:** `doctrine_shard.connections.<id>` (or the equivalent configured by the consumer)
is missing for the resolved shard id. The two most common cases:

- The entity's sharding config produces a shard id outside the configured set (e.g., `shard_5`
  when only `shard_0..shard_3` are configured).
- The YAML `connections` map was edited but the cache was not cleared.

**Fix:**

1. Add the missing connection to the YAML.
2. `bin/console cache:clear` if running in a Symfony app context.

**Verification:** `bin/console debug:container --parameter=doctrine_shard.connections` shows
the entry.

### 5. `MissingEntityManagerException: EntityManager for shard '<id>' not found.`

**Symptom:** at request time, `EntityManagerProxy::forShard($id)` throws.

**Root cause:** same shape as case 4, but on the EM side. Typically caused by a
`connections` / `entity_managers` mismatch — the connection exists for `$id` but the EM does not,
or vice versa.

**Fix:** align the two maps; see `docs/architecture.md::I4`.

### 6. `Range min (X) > max (Y)`

**Symptom:** `\InvalidArgumentException` thrown from `RangeShardConfig::__construct` at boot time
(container compile).

**Root cause:** an entry in `doctrine_shard.shard.range.range_table` has `min > max`.

**Fix:** swap the values or correct the entry.

### 7. `Overlapping ranges: [<min>,<max>] and [<min>,<max>]`

**Symptom:** `\InvalidArgumentException` thrown from `RangeShardStrategy::checkRangeOverlaps` at
construction time.

**Root cause:** two ranges in `range_table` overlap. Overlap is detected at construction; the
bundle refuses to start.

**Fix:** adjust the boundaries so the ranges partition the key space disjointly.

### 8. `No shard for key <key>`

**Symptom:** `\RuntimeException` thrown from `RangeShardStrategy::findShard` at resolve time.

**Root cause:** the supplied key falls outside every configured range. Likely a misconfiguration
or a key that should have been routed by a different strategy.

**Fix:** extend the range table to cover the missing interval, OR fix the strategy name in the
sharding config.

### 9. `Shard index <n> exceeds configured shard count <m>` (UUIDv7)

**Symptom:** `\RuntimeException` thrown from `UuidShardStrategy::resolveShardId` at resolve time.

**Root cause:** a UUIDv7 key encodes a shard index that exceeds `totalShards`. This typically
happens when `totalShards` is reduced after UUIDs have already been generated with a higher
bit pattern, or when the UUIDv7 is malformed and the byte decode returns an out-of-range value.

**Fix:** verify `totalShards` and `shardBits` are consistent with how UUIDs were generated. The
generated UUIDs MUST have been created by `UuidShardStrategy::generateUuidWithShard($i)` with
`$i < totalShards` at the time.

### 10. `shard:add` drops existing data

**Symptom:** existing rows in a shard's tables disappear after running `bin/console shard:add <id>`.

**Root cause:** the command uses `SchemaTool::updateSchema($meta, saveMode: true)`, which is
**drop-and-recreate**, not additive migration. See `docs/components/command-add-shard.md::Safety
Warning`.

**Fix:**

- For greenfield provisioning: this is the intended behavior.
- For an existing shard: do NOT use `shard:add`. Use the new
  `bin/console shard:migrate <shard-id>` command (Wave 2, ADR-0003) which runs Doctrine
  Migrations on a single shard and is additive. See
  `docs/components/command-shard-migrate.md` for the full contract. As a fallback, you can
  also use `doctrine:schema:update --complete --force` against the shard connection
  manually.

## Escalation

If the runbook does not cover a failure, file an issue in `Issues/open/architect/` with the
following structure:

```yaml
## Metadata
routing: architect
severity: <low|medium|high|critical>
component: <slug from docs/components/README.md>
symptom: <one-line description>
```

The architect role will triage and either fix in this wave or schedule into the next wave per
the roadmap.
