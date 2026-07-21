# Architecture Decision Records

This directory holds the project's ADRs. Each ADR is a short, focused record of an
architecturally significant decision: its context, options considered, decision made,
consequences, and follow-up.

## Index

| ID | Title | Status | Date | Owner |
|---|---|---|---|---|
| ADR-0001 | Three-tier testing infrastructure (unit + bench + itests) | Accepted | 2026-07-21 | architect |
| ADR-0002 | `app.shard_strategy` extensibility contract (Wave 1) | Accepted | 2026-07-21 | architect |
| ADR-0003 | `shard:add` (destructive) vs `shard:migrate` (additive) semantics | Accepted | 2026-07-21 | architect |
| ADR-0004 | Cross-shard read coordinator (Wave 4) | Accepted | 2026-07-21 | architect |
| ADR-0005 | PHP 8.3 migration (Wave 5, cross-cutting; ships as `2.0.0`) | Accepted | 2026-07-21 | architect |
| ADR-0006 | Quality Gates — phpstan + php-cs-fixer in CI (Wave 6, cross-cutting) | Accepted | 2026-07-21 | architect |
| ADR-0007 | Observability — PSR-3 logging + Symfony EventDispatcher (Wave 7, cross-cutting) | Accepted | 2026-07-21 | architect |
| ADR-0008 | Multi-shard operations — `shard:migrate --all` + cross-shard transactions (Wave 8) | Accepted | 2026-07-21 | architect |
| ADR-0009 | Admin CLI + read replica routing (Wave 9) | Accepted | 2026-07-21 | architect |

The next ADR slot (ADR-0010) is reserved for Fibers-based parallel fan-out (per
ADR-0004 §Follow-up), PHP 8.4 migration (per ADR-0005 §Follow-up), or a future
cross-cutting concern — see `docs/ROADMAP.md` and `docs/architecture/STATUS.md`.

## ADR Template

Each ADR is a single Markdown file with these sections:

1. **Status** — `Proposed`, `Accepted`, `Superseded`, `Deprecated`.
2. **Date** — `YYYY-MM-DD`.
3. **Authors** — role + slug (e.g., `architect`).
4. **Context** — what forces the decision; what problem we are solving.
5. **Decision** — the choice we made.
6. **Alternatives** — options that were considered and rejected, with reasons.
7. **Consequences** — positive, negative, and risks.
8. **Follow-up** — concrete next steps; may include issue references.

## Naming

- File: `NNNN-<kebab-case-slug>.md` — 4-digit zero-padded index.
- Cross-references use the file path, not the slug.

## When to write an ADR

Write an ADR if the change satisfies **any** of:

1. Adds or removes a public contract (`src/Contract/*`).
2. Changes the layering rules in `docs/architecture.md`.
3. Modifies a destructive default (e.g., `saveMode: true` in `shard:add`).
4. Adds a new external dependency on a stable interface (PSR, Symfony, Doctrine).
5. Retires a documented component or contract.

Do NOT write an ADR for: bug fixes, internal refactors, test additions, doc-only changes.
