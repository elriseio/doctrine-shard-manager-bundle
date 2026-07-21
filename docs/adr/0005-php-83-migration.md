---
project_slug: shard-manager
doc_slug: adr_0005_php_83_migration
doc_type: adr
applicable_roles: [architect, developer, operator, consumer]
version: 1
summary: "Migrate the bundle's minimum PHP version from 8.2 to 8.3. Adopt three PHP 8.3 features (typed class constants, #\\[Override\\] attribute, get_resource_id()) where applicable. This is a breaking change for consumers on PHP 8.2; it ships as a major version bump to 2.0.0."
source_artifacts:
  - composer.json (current `"php": ">=8.2"`)
  - .github/workflows/itests-smoke.yml (current `php-version: '8.2'`)
  - docs/architecture/STATUS.md (current `Required PHP: >= 8.2`)
  - src/Contract/* (interface constants — candidates for typed constants)
  - src/Strategy/* (AbstractShardStrategy subclasses — candidates for #\\[Override\\])
  - src/Resolver/CachedShardResolver.php (PSR-6 decorator — candidate for #\\[Override\\])
  - src/DependencyInjection/DoctrineShardExtension.php (candidate for #\\[Override\\])
tags: [adr, wave_5, php_83, migration, breaking_change, major_version, typed_class_constants, override_attribute, get_resource_id]
---

# ADR-0005: Migrate from PHP 8.2 to PHP 8.3

## Status

Accepted. Implementation follow-up filed at
`Issues/open/developer/DE-018_php_83_migration.md`. Approval date: 2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + scope expansion)
- developer (implementation, DE-018)

## Context

The bundle currently declares `"php": ">=8.2"` in `composer.json` and pins the CI
runner to `php-version: '8.2'` in `.github/workflows/itests-smoke.yml`. PHP 8.2
active support ended in late 2024; only security-only patches remain. PHP 8.3
(released November 2023) is the current stable line and offers three language
improvements relevant to a typed PHP library:

1. **Typed class constants** — `public const NAME: string = 'value';` instead of
   `public const NAME = 'value';`. Catches type drift at compile time and aligns
   class-level API surface with the rest of the bundle's typed code style.
2. **`#[\Override]` attribute** — explicit override annotation on any method that
   overrides a parent class or interface method. Catches drift when a parent
   signature changes (e.g., a parent method is renamed in PHP 9.x).
3. **`get_resource_id()`** — explicit, type-safe replacement for the
   `(int) $resource` cast pattern. Audit-then-replace.

The bundle does not currently use any feature that PHP 8.3 removes or breaks (no
`str_getcsv` legacy options, no `E_STRICT` references, no `mysql_*` extensions, no
`ReflectionClass::newInstance()` calls without args). The migration is therefore
**backward-compatible at the source level** for the bundle itself, but
**breaking at the composer level** for consumers still on PHP 8.2.

`docs/architecture/STATUS.md::Key Properties` currently lists `Required PHP: >= 8.2`.
This ADR updates that property to `>= 8.3` and triggers a major version bump per
the project's release cadence.

## Decision

Adopt PHP 8.3 as the new minimum. Apply three language improvements throughout the
codebase. Ship as a major version bump (2.0.0).

### Concrete properties

1. **`composer.json`** — `"php": ">=8.3"` (was `">=8.2"`).
2. **`composer.lock`** — regenerated via `composer update --lock` so the lockfile
   reflects the new constraint.
3. **`.github/workflows/itests-smoke.yml`** — `php-version: '8.3'` (was `'8.2'`).
4. **`docs/architecture/STATUS.md::Key Properties`** — `Required PHP: >= 8.3`
   (was `>= 8.2`).
5. **Typed class constants** — every `const` declaration in `src/**` is updated to
   carry an explicit type. Examples:
   ```php
   // before
   public const CACHE_KEY_PREFIX = 'shard_resolver::';

   // after
   public const string CACHE_KEY_PREFIX = 'shard_resolver::';
   ```
   PHP 8.3 syntax: `public const string FOO = 'bar';` — type goes between the
   visibility modifier and the const name. (Pre-8.3: `public const string FOO` was
   a parse error.)
6. **`#[\Override]` attribute** — every method that overrides a parent class or
   interface method carries the attribute. Examples:
   - `HashShardStrategy::resolveShardId(mixed $key, array $options): ?string` —
     overrides `ShardStrategyInterface::resolveShardId(mixed, array): ?string`.
   - `RangeShardStrategy` and `UuidShardStrategy` — same.
   - `CachedShardResolver::resolveShardId` (when implemented per DE-015) —
     overrides `ShardResolverInterface`.
   - `DoctrineShardExtension::load(array $configs, ContainerBuilder $container)` —
     overrides `ExtensionInterface::load`.
   - `DoctrineShardExtension::getConfiguration(array $config, ContainerBuilder $container)` —
     overrides `ExtensionInterface::getConfiguration`.
   - `DoctrineShardExtension::getAlias()` — overrides `ExtensionInterface::getAlias`.
   - Any `#[AsCommand]`-decorated command class — overrides `Command::execute` if
     implemented.
   PHP 8.3 syntax: `#[\Override] public function foo(): void` — attribute on the
   line above the method declaration. (Pre-8.3: `#[Override]` did not exist in core.)
7. **`get_resource_id()`** — every `(int) $resource` cast in `src/**` is replaced
   with `get_resource_id($resource)`. First audit, then replace. (Likely zero hits
   in this bundle — Doctrine ORM/DBAL does not expose resource handles to bundle
   code; verify during implementation.)

### PHP 8.3 deprecation audit

PHP 8.3 does not introduce new deprecations that affect this bundle's runtime. The
following potential issues are explicitly verified by the implementation:

| Potential issue | Audit result (to be filled by DE-018) |
|---|---|
| `assert()` called with non-string arguments | None found (likely zero; verify) |
| `get_class()` without arguments outside a class scope | None found (likely zero; verify) |
| Dynamic property creation without `#[\AllowDynamicProperties]` | None found (all classes are either `final`, `readonly`, or extend typed classes; verify) |
| `RangeException` no longer extends `\Exception` | N/A — `RangeException` still extends `\Exception` in PHP 8.3 (changed in PHP 9.x only) |
| `E_STRICT` constant | N/A — not used in this bundle |

If any audit finds an issue, the implementation PR fixes it as part of DE-018.

### Out of scope (deferred)

- **PHP 8.4 migration** — out of scope. Filed as a separate ADR candidate when PHP
  8.3 EOL approaches.
- **`json_validate()` adoption** — the bundle does not parse JSON in
  user-facing paths (Doctrine handles JSON column types internally). Not adopting
  this feature.
- **`\Random\Randomizer` adoption** — out of scope. The bundle uses
  `Symfony\Component\Uid` for UUID generation (via `UuidShardStrategy::generateUuidWithShard`),
  not the new PHP 8.3 random APIs. No need to change.
- **Other PHP 8.3 features** — `Readonly amendments`, `New in initializers`,
  `#[\AllowDynamicProperties]` are noted but not adopted in this ADR. They may be
  adopted opportunistically in follow-up PRs.

### Release mechanics

This is a **breaking change** for consumers. Per the project's release cadence
(major version bump on breaking change), this ships as **2.0.0**. The
`CHANGELOG.md` (when adopted) will list the PHP 8.3 requirement as the breaking
entry under `## [2.0.0] - 2026-XX-XX`.

## Alternatives

### A. Stay on PHP 8.2

Keeps consumers on 8.2 happy. Rejected: PHP 8.2 active support has ended; staying
on it accumulates technical debt and forfeits the three language improvements this
ADR adopts.

### B. Jump to PHP 8.4

Skips 8.3 entirely. Rejected: skipping a release forfeits two years of bug fixes
and security patches for the consumers; 8.4 is younger (released November 2024)
and still maturing.

### C. Adopt only typed class constants (skip `#[\Override]` and `get_resource_id()`)

Minimal adoption. Rejected: the three features are complementary and ship together
cleanly. Half-measures create a follow-up ADR.

### D. Adopt new features but keep `"php": ">=8.2"` (impossible)

PHP 8.3-only features (`#[\Override]`, typed class constants) cannot be used on
PHP 8.2. The constraint and the feature adoption are coupled. Rejected: would
require a polyfill or runtime feature detection, neither of which the bundle
needs.

## Consequences

Positive:

- Consumers on PHP 8.3+ get compile-time type safety on class constants and
  override drift detection via `#[\Override]`.
- The CI matrix pins to a single supported PHP line (8.3); future PHP 8.3.x
  patches are picked up automatically.
- `get_resource_id()` (if any hits) replaces the brittle `(int) $cast` pattern.
- The bundle's release cadence aligns with PHP's own — major version bump per
  PHP major release.

Negative:

- **Breaking change** for consumers on PHP 8.2. Mitigation: this is a single
  breaking change with a clear migration path (upgrade PHP), documented in the
  2.0.0 release notes.
- The new typed-class-constants syntax `public const string FOO` is unusual in
  the wider PHP ecosystem (most libraries will adopt it over the next 12-18
  months). Mitigation: this is a one-time migration per file; the resulting code
  is more readable.
- Adding `#[\Override]` to every override method increases line count by one per
  override. Mitigation: the attribute is short (`#[\Override]` on its own line);
  it is not repeated, and the resulting drift-detection benefit outweighs the
  visual cost.

## Follow-up

- Implementation: `Issues/open/developer/DE-018_php_83_migration.md` (single
  bounded commit per `docs/agent_context/TASK_PLANNING_GUIDE.md`).
- Future ADR (Wave H2 / 2027): PHP 8.4 migration — adopt `property hooks`,
  `\Deprecated` attribute, asymmetric visibility, and any 8.4-specific bundle
  features.

## Cross-References

- `composer.json` — `"php": ">=8.2"` → `">=8.3"`
- `.github/workflows/itests-smoke.yml` — `php-version: '8.2'` → `'8.3'`
- `docs/architecture/STATUS.md::Key Properties` — `Required PHP: >= 8.2` → `>= 8.3`
- `src/Contract/*` — interfaces with constants (candidates for typed class constants)
- `src/Strategy/*` — strategies overriding `ShardStrategyInterface` (candidates for `#[\Override]`)
- `src/Resolver/CachedShardResolver.php` — PSR-6 decorator overriding
  `ShardResolverInterface` (candidate for `#[\Override]`)
- `src/DependencyInjection/DoctrineShardExtension.php` — DI extension overriding
  `ExtensionInterface` (candidates for `#[\Override]`)
- `src/Command/AddShardCommand.php` and any future commands (candidates for `#[\Override]`)
- `docs/ROADMAP.md::Wave 5 — Cross-cutting` — this ADR's roadmap slot
- `Issues/open/developer/DE-018_php_83_migration.md` — implementation follow-up
- `Issues/open/architect/AR-006_php_83_migration.md` — origin proposal (now closed)
