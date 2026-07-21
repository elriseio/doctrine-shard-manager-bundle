---
project_slug: shard-manager
doc_slug: adr_0002_shard_strategy_extensibility
doc_type: adr
applicable_roles: [architect, developer, consumer]
version: 1
summary: "Lock down the public extension surface of the `app.shard_strategy` extensibility contract so that downstream consumers can write custom strategies without reading the source. Declares which members of `AbstractShardStrategy` are public API vs internal helpers, the interface contract for a custom strategy (interface methods required, optional overrides, error semantics), and a worked example of a custom strategy that ships with the documentation."
source_artifacts:
  - src/Contract/ShardStrategyInterface.php (interface to implement)
  - src/Strategy/AbstractShardStrategy.php (base class with shared helpers)
  - src/Strategy/HashShardStrategy.php (canonical concrete strategy)
  - src/Strategy/RangeShardStrategy.php (canonical concrete strategy)
  - src/Strategy/UuidShardStrategy.php (canonical concrete strategy)
  - docs/components/strategy-base.md (component doc; updated)
  - docs/contracts/shard-strategy.md (contract doc; already has Service Wiring)
  - docs/ROADMAP.md::Wave 1 (this ADR is Wave 1's decision)
tags: [adr, wave_1, extensibility, custom_strategy, public_api, contract, app_shard_strategy, scope_decision]
---

# ADR-0002: `app.shard_strategy` extensibility contract

## Status

Accepted. Implementation follow-up filed at `Issues/open/developer/DE-016_wave1_custom_strategy_integration_test.md`.
Approval date: 2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + scope expansion)
- developer (integration test follow-up, DE-016)

## Context

`src/Contract/ShardStrategyInterface.php` defines the four methods every strategy must
implement. `src/Strategy/AbstractShardStrategy.php` is the canonical base class that
ships with three protected helpers: `resolveShardIndexFromId`, `defaultCacheKey`,
`normalizeKey`. The bundle's three concrete strategies (`HashShardStrategy`,
`RangeShardStrategy`, `UuidShardStrategy`) all extend `AbstractShardStrategy` and use
these helpers.

A consumer who writes a custom strategy today cannot tell from the public documentation:

1. Whether they may rely on the `protected` helpers of `AbstractShardStrategy` (yes,
   since they extend it — but the contract is implicit).
2. Whether `AbstractShardStrategy` itself is part of the public API (yes; consumers
   extend it), or an internal detail that may change without notice.
3. What the **error semantics** of each interface method are (which throw, which
   return null, which return sentinel values).
4. What happens if a custom strategy throws an exception inside
   `ShardResolver::resolveShardId` — does the resolver swallow it, propagate it, or
   wrap it?

`docs/contracts/shard-strategy.md::Service Wiring` documents the YAML registration
pattern (custom strategy tagged with `app.shard_strategy`, name bound in
`ShardResolver::strategies`). That part is locked. The surface area of the base
class and the error-semantics contract are not.

Wave 1 of the roadmap is this ADR.

## Decision

Lock down the public extension surface of `app.shard_strategy` so that a consumer can
write a correct custom strategy from the documentation alone, without reading the
source of `AbstractShardStrategy` or the concrete strategies.

### Public API vs internal helpers

The following table is the canonical contract:

| Member | Visibility | Public API? | Stability |
|---|---|---|---|
| `ShardStrategyInterface` (the interface itself) | n/a | **YES — public** | Stable across minor versions; breaking changes require a major version bump |
| `ShardStrategyInterface::resolveShardId(mixed, array): ?string` | n/a | **YES — public** | Stable; new optional parameters are non-breaking |
| `ShardStrategyInterface::getTotalShards(): int` | n/a | **YES — public** | Stable |
| `ShardStrategyInterface::resolveShardIndex(mixed): int` | n/a | **YES — public** | Stable |
| `ShardStrategyInterface::getCacheKey(mixed): string` | n/a | **YES — public** | Stable |
| `AbstractShardStrategy` (the base class) | abstract | **YES — public, but extending is optional** | Stable; new `protected` helpers are non-breaking. Existing `protected` helpers will not be renamed or removed without a deprecation cycle |
| `AbstractShardStrategy::resolveShardIndexFromId(string, string, int): int` | `protected` | **YES — public helper** | Stable; consumers extending the base class may rely on it |
| `AbstractShardStrategy::defaultCacheKey(mixed, string): string` | `protected` | **YES — public helper** | Stable |
| `AbstractShardStrategy::normalizeKey(mixed): string` | `protected` | **YES — public helper** | Stable; will not be removed without a deprecation cycle |
| Concrete strategies (`HashShardStrategy` etc.) | n/a | **NO — internal reference implementations** | May change between minor versions; consumers must NOT extend or type-hint against them. Use `ShardStrategyInterface` for type hints |
| `ShardResolver::strategies` map shape | `private` | **YES — public, but consumers register via DI** | Stable; consumers register their custom strategy via the `app.shard_strategy` service tag, not by mutating the map directly |

### Custom strategy contract

A consumer who writes a custom strategy must:

1. **Implement `ShardStrategyInterface`** — directly or by extending
   `AbstractShardStrategy` (recommended for most cases).
2. **Tag the service with `app.shard_strategy`** in `services.yaml`.
3. **Bind the strategy name in `ShardResolver`'s `$strategies` argument** — either in
   the consumer's own `services.yaml` or via a compiler pass. The strategy name
   (e.g., `'custom'`) is the key referenced in `sharding_configs.<FQCN>.strategy`
   and `#[Sharding(strategy: 'custom')]`.
4. **Implement deterministic `resolveShardId`** — same input must produce same output
   for the lifetime of the request, or for the lifetime of the process if the
   strategy caches (matching the existing `I-AS1` cache-key determinism invariant
   in `docs/components/strategy-base.md`).

A consumer MAY:

- Override `resolveShardIndex`, `getCacheKey`, `getTotalShards` if the defaults do not
  fit.
- Use the `protected` helpers of `AbstractShardStrategy` (`resolveShardIndexFromId`,
  `defaultCacheKey`, `normalizeKey`) as-is.
- Inject a PSR-6 `CacheItemPoolInterface` via the constructor (matches the existing
  pattern in `HashShardStrategy`); the strategy is responsible for handling cache
  failures gracefully (typically fall through to recomputation; consistent with the
  test obligation in `docs/contracts/shard-strategy.md::Test Obligations`).

A consumer MUST NOT:

- Rely on `private` or `protected` (non-`protected`) members of `AbstractShardStrategy`
  or any concrete strategy.
- Type-hint against a concrete strategy class; use `ShardStrategyInterface` instead.
- Modify the bundle's internal state from a custom strategy; strategies are
  stateless (or hold only injected dependencies).

### Error semantics

The bundle uses **throw-based error semantics** consistently:

| Method | On invalid input | On missing data | On infrastructure failure |
|---|---|---|---|
| `resolveShardId` | throws `\InvalidArgumentException` | throws `\RuntimeException` | throws `\RuntimeException` (e.g., cache pool exception) |
| `resolveShardIndex` | throws `\InvalidArgumentException` | throws `\RuntimeException` | throws `\RuntimeException` |
| `getCacheKey` | throws `\InvalidArgumentException` | n/a (returns opaque string) | throws `\RuntimeException` |
| `getTotalShards` | n/a | throws `\RuntimeException` if not configured | n/a |
| `resolveShardIndexFromId` (helper) | throws `\RuntimeException` on parse failure | returns `-1` for empty prefix | n/a |
| `normalizeKey` (helper) | throws `\InvalidArgumentException` for unsupported types | n/a | n/a |

`ShardResolver::resolve` propagates strategy exceptions verbatim — the resolver does
NOT swallow, wrap, or log them. This matches the existing `docs/RUNBOOK.md` failure
modes (`Unknown sharding strategy`, `No shard for key`, etc.).

### Worked example

```php
namespace App\Shard;

use Elrise\Bundle\DoctrineShardManager\Contract\ShardStrategyInterface;
use Elrise\Bundle\DoctrineShardManager\Strategy\AbstractShardStrategy;

final class TenantPrefixedStrategy extends AbstractShardStrategy implements ShardStrategyInterface
{
    public function resolveShardId(mixed $key, array $options = []): ?string
    {
        if (!is_string($key) || !str_starts_with($key, 'tenant_')) {
            throw new \InvalidArgumentException(
                "TenantPrefixedStrategy requires a 'tenant_<id>' key, got: " . var_export($key, true),
            );
        }

        $tenantId = (int) substr($key, 7);
        $totalShards = $this->getTotalShards();

        return sprintf('shard_%d', ($tenantId % $totalShards) + ($options['shardIndexOffset'] ?? 0));
    }

    public function getTotalShards(): int
    {
        return 16;
    }
}
```

YAML registration:

```yaml
App\Shard\TenantPrefixedStrategy:
    tags: ['app.shard_strategy']

Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver:
    arguments:
        $strategies:
            hash:    '@Elrise\Bundle\DoctrineShardManager\Strategy\HashShardStrategy'
            range:   '@Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy'
            uuid:    '@Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy'
            tenant:  '@App\Shard\TenantPrefixedStrategy'
```

Consumer references the custom strategy via `sharding_configs.<FQCN>.strategy: 'tenant'`
or `#[Sharding(strategy: 'tenant', ...)]`.

## Alternatives

### A. Force direct interface implementation (no `AbstractShardStrategy` base)

Treat `AbstractShardStrategy` as internal. Consumers implement `ShardStrategyInterface`
directly. Rejected: the three `protected` helpers (`resolveShardIndexFromId`,
`defaultCacheKey`, `normalizeKey`) are non-trivial and force every consumer to
re-implement them. The base class adds value without adding coupling — the helper
methods are stateless and pure.

### B. Move helpers to a separate trait (`ShardStrategyHelpersTrait`)

Pure separation; consumers opt in. Rejected: traits in PHP are second-class reuse
mechanisms, and the helper methods are most useful when paired with the interface
implementation that the base class already provides. The base-class approach is
simpler.

### C. Lock down `ShardResolver::strategies` map shape as `private` (no consumer access)

Already true (the map is `private`); the consumer registers via the service tag,
not by direct map mutation. Rejected: this is the current behaviour and is correct.

### D. Add a `ShardStrategyRegistry` indirection layer

Service-tag scan + cache + lookup API. Rejected: premature abstraction. The current
`ShardResolver::strategies` constructor argument + DI binding is sufficient; the
resolver IS the registry. A separate registry would add a layer without solving a
real problem.

## Consequences

Positive:

- Consumers can write a correct custom strategy from the documentation alone
  (worked example + interface contract + error semantics table).
- The `app.shard_strategy` extension surface is explicit: which members of
  `AbstractShardStrategy` are public, which are internal, what error semantics
  apply.
- Concrete strategies are now explicitly NOT public API; consumers cannot
  accidentally couple to `HashShardStrategy` or its siblings.
- The error-semantics table is the canonical reference for new failure-mode
  additions to `docs/RUNBOOK.md`.

Negative:

- Adding new `protected` helpers to `AbstractShardStrategy` is non-breaking but
  increases the surface area the bundle promises to maintain. Mitigation: every new
  helper must come with a docblock comment naming it as `@public-helper` so the
  public/internal split stays explicit.
- The error-semantics table covers the common cases but does not enumerate every
  possible infrastructure failure. Mitigation: the table is normative for the
  methods named; consumers implement custom failure handling in their own strategies
  and may diverge from these defaults provided the divergence is documented in
  their own ADR-equivalent.

## Follow-up

- Implementation: `Issues/open/developer/DE-016_wave1_custom_strategy_integration_test.md`
  (integration test scaffolding for a third-party strategy; uses the worked example
  above).
- Future ADR (Wave 4+): if a `Result<T>` value object is ever introduced for partial
  failures elsewhere in the bundle, this ADR will be revisited to align the
  strategy error semantics with the bundle-wide convention.
- Doc maintenance: every new `protected` helper added to `AbstractShardStrategy`
  must come with a docblock `@public-helper` tag and be added to the public-API
  table above in the next ADR revision.

## Cross-References

- `src/Contract/ShardStrategyInterface.php` — the interface
- `src/Strategy/AbstractShardStrategy.php` — the base class (public-API section
  added by `docs/components/strategy-base.md` update)
- `docs/components/strategy-base.md` — updated with `Public API` section
- `docs/contracts/shard-strategy.md` — `Service Wiring` section documents the
  YAML registration pattern (already present)
- `docs/ROADMAP.md::Wave 1` — this ADR is Wave 1's decision
- `docs/architecture.md` — `I-RES1` discussion (DI config wins over attribute) is
  independent of this ADR
- `Issues/open/developer/DE-016_wave1_custom_strategy_integration_test.md` —
  implementation follow-up
- `Issues/open/architect/AR-002_strategy_extensibility_adr.md` — origin proposal
  (now closed)
