---
project_slug: shard-manager
doc_slug: adr_0006_quality_gates
doc_type: adr
applicable_roles: [architect, developer, contributor]
version: 1
summary: "Wire the existing `phpstan/phpstan: ^1.10` and `friendsofphp/php-cs-fixer: ^3.0` dev dependencies into CI as enforced gates. Adopt phpstan level 6 with a baseline-neon file for legacy drift. Defer mutation testing and coverage thresholds. Ships as a non-breaking change (dev-only)."
source_artifacts:
  - composer.json (existing `require-dev` for phpstan and php-cs-fixer)
  - .github/workflows/itests-smoke.yml (CI workflow target)
  - phpstan-baseline.neon (new file, baseline for legacy drift)
  - .php-cs-fixer.php (new file, code style config)
tags: [adr, wave_6, quality_gates, phpstan, cs_fixer, ci, static_analysis, code_style, non_breaking]
---

# ADR-0006: Quality Gates — Static Analysis + Code Style in CI

## Status

Accepted. Implementation follow-up filed at
`Issues/open/developer/DE-019_quality_gates.md`. Approval date: 2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + scope expansion)
- developer (implementation, DE-019)

## Context

`composer.json` already declares `phpstan/phpstan: ^1.10` and
`friendsofphp/php-cs-fixer: ^3.0` in `require-dev`, plus a `composer cs:fix`
script. Neither tool is currently wired into `.github/workflows/itests-smoke.yml`
or used as a CI gate. Pre-commit checks are also absent.

The bundle ships ~22 PHP source files in `src/`, 4+ unit test files in `tests/`,
and growing bench/itests infrastructure. Three concrete gaps:

1. **No code-style enforcement.** Regressions in indentation, import order, or
   PSR-12 compliance can land silently.
2. **No static analysis.** Type drift, dead code, undefined method calls, and
   missing return types can land silently. The previous developer-to-architect
   guidance handoffs (DE-014, DE-015) surfaced exactly this kind of drift
   (`ShardResolver::resolveShardIdFromCriteria` silent success bug caught only
   at runtime).
3. **No enforced baseline for new contributors.** A new contributor opens a PR;
   they have no signal about which style rules are enforced.

Wave 6 of the roadmap is the Quality Gates wave. It turns the existing
`require-dev` tools into enforced gates without changing the public API.

## Decision

Wire `phpstan` and `php-cs-fixer` into CI as enforced gates. Defer mutation
testing and coverage thresholds to a future wave.

### Concrete properties

1. **`phpstan`** — adopted at **level 6** (out of 9). Higher levels (7, 8, 9)
   would surface too much legacy drift for the v1 bundle; level 6 catches the
   high-signal issues (return types, parameter types, dead code) without
   blocking on cosmetic strictness.
2. **`phpstan-baseline.neon`** — generated via `phpstan analyse --generate-baseline`
   on the current codebase. The baseline is a known-ignore list with a strict
   rule: every baseline entry MUST carry a `// @phpstan-ignore-next-line`-free
   justification comment in the source file when the corresponding line is
   touched. New code MUST pass at level 6 without baseline entries; existing
   baseline entries are removed when the underlying code is fixed.
3. **`.php-cs-fixer.php`** — adopted with the `@Symfony` ruleset (matches the
   bundle's `symfony/framework-bundle: 7.2.*` dependency) plus `native_function_invocation`
   to enforce `mb_*` over `*_encoding()` aliases. Risky rules (`strict_param`,
   `void_return`, etc.) are explicitly disabled; cosmetic-only.
4. **CI gate** — `.github/workflows/itests-smoke.yml` adds a `quality-gates` job
   that runs `composer phpstan` and `composer cs:fix --dry-run --diff` BEFORE
   the existing `itests-smoke` job. Failure of either gate blocks the merge.
5. **Composer scripts** — added:
   - `"phpstan": "phpstan analyse --memory-limit=1G"`
   - `"phpstan-baseline": "phpstan analyse --memory-limit=1G --generate-baseline"`
   - `"cs:check": "php-cs-fixer fix --dry-run --diff"`
   - The existing `"cs:fix": "@php vendor/bin/php-cs-fixer fix"` is kept.
6. **Makefile (operator-local)** — added `make phpstan`, `make cs-check`,
   `make cs-fix` targets mirroring the `itests-*` family. Local-only per
   `.gitignore` (project-wide pre-existing setting; documented in ADR-0005
   follow-up `DE-011-B`).

### Out of scope (deferred to follow-up ADRs)

- **Mutation testing** (e.g., `infection/infection`) — adds 5-10 minutes to CI
  per run; the v1 bundle does not yet have a stable mutation baseline. Filed
  as a Wave 6+ follow-up if a contributor volunteers to maintain it.
- **Coverage thresholds** — `phpunit/phpunit` supports `--coverage-text` and
  `--coverage-clover`, but a hard threshold (e.g., 80%) on a v1 bundle would
  block too many PRs. Filed as a Wave 7+ follow-up.
- **Psalm adoption** — Psalm is a strong static analyzer but adopting both
  phpstan and Psalm doubles the CI cost for marginal signal. phpstan alone is
  sufficient for the v1 bundle.

## Alternatives

### A. Adopt Psalm instead of phpstan

Psalm has a stronger type system but a smaller ecosystem and a more verbose
config. Rejected: phpstan is the more common choice for Symfony bundles; the
existing `require-dev` already declares phpstan, so adopting it costs zero new
dependencies.

### B. Adopt both phpstan and Psalm

Doubles CI cost. Rejected: marginal signal at the v1 bundle's complexity level.

### C. Adopt only php-cs-fixer (skip phpstan)

Half-measure. Rejected: the developer-to-architect guidance handoffs already
surfaced static-analysis-class bugs that phpstan would have caught (e.g., the
silent `array_intersect_key` in `ShardResolver::resolveShardIdFromCriteria`).

### D. Hard 90% coverage threshold

Premature for a v1 bundle. Coverage reporting will be wired but no hard
threshold until the bundle matures.

### E. Pre-commit hook enforcement (husky, captainhook)

Out of scope; CI is the enforcement point. Local pre-commit is encouraged but
not enforced.

## Consequences

Positive:

- Code-style regressions caught at CI time, not at code review time.
- Static-analysis drift caught at CI time (return types, parameter types,
  dead code).
- phpstan baseline gives a stable starting point for new contributors.
- Three new composer scripts + three new Makefile targets for local convenience.

Negative:

- CI runtime increases by ~30 seconds for phpstan + ~10 seconds for cs-fixer
  dry-run. Acceptable trade-off.
- The phpstan baseline file will need to be regenerated as the bundle evolves;
  this is documented but adds a recurring maintenance step.
- `friendsofphp/php-cs-fixer: ^3.0` requires PHP 7.4+ to run (we run on 8.3+ per
  ADR-0005); no compatibility concern.

## Follow-up

- Implementation: `Issues/open/developer/DE-019_quality_gates.md` (single bounded
  commit per `docs/agent_context/TASK_PLANNING_GUIDE.md`).
- Future ADR (Wave 7+): coverage thresholds — adopt a hard percentage gate
  when the bundle reaches a stable coverage baseline.
- Future ADR (Wave 7+): mutation testing — adopt `infection/infection` if a
  contributor volunteers to maintain it.

## Cross-References

- `composer.json` (existing `phpstan/phpstan` and `friendsofphp/php-cs-fixer`
  `require-dev` entries; new composer scripts added)
- `.github/workflows/itests-smoke.yml` (new `quality-gates` job added before
  the `itests-smoke` job)
- `phpstan-baseline.neon` (new file, generated from current codebase)
- `.php-cs-fixer.php` (new file, `@Symfony` ruleset)
- `Makefile` (operator-local; new `phpstan`/`cs-check`/`cs-fix` targets)
- `docs/ROADMAP.md::Wave 6 — Quality Gates` — this ADR's roadmap slot
- `Issues/open/developer/DE-019_quality_gates.md` — implementation follow-up
- `Issues/open/architect/AR-007_quality_gates.md` — origin proposal (now closed)
