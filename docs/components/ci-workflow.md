# Component: CI Workflows

> **Status: planned (Wave IT, AR-016 for `itests-smoke.yml`)**. The `.github/workflows/`
> directory does not yet exist on disk.

## Purpose

GitHub Actions workflows that gate every push / PR with the canonical test surface: PHPUnit
mock-based unit tests + (per AR-016) the itests smoke workload. Pattern ported from the
dbal-manager project's `.github/workflows/tests.yml` and
`.github/workflows/itests-smoke.yml`.

## Location

`.github/workflows/` at the repo root.

## Files (planned)

| File | Owner issue | Purpose | Trigger |
|---|---|---|---|
| `.github/workflows/tests.yml` | developer (out of Wave IT scope; baseline PR) | Run `vendor/bin/phpunit` on PHP 8.2 / 8.3 matrix. | push to develop, PR into master / develop |
| `.github/workflows/itests-smoke.yml` | AR-016 (Wave IT) | Bring up MySQL 8.4 + PostgreSQL 16 as service containers, run the 5 scenarios with 1k rows, upload `itests/reports/*.json` as artifacts. | push to develop, PR into master / develop, workflow_dispatch |

## Inputs / Outputs

### `tests.yml` (baseline)

```yaml
name: tests
on:
  push: { branches: [develop] }
  pull_request: { branches: [master, develop] }
jobs:
  phpunit:
    runs-on: ubuntu-latest
    strategy:
      matrix:
        php: ['8.2', '8.3']
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with: { php-version: '${{ matrix.php }}', extensions: json, pdo }
      - run: composer install --prefer-dist --no-progress
      - run: vendor/bin/phpunit
```

### `itests-smoke.yml` (Wave IT, AR-016)

Mirrors the dbal-manager workflow:

- Two service containers (`mysql:8.4`, `postgres:16`) with healthchecks.
- Apply `itests/migrations/{mysql,postgres}.sql`.
- Run `itests/bin/seed.sh --users 1000 --per-user 5 --events-per-order 3 --reset --chunk 500`
  against both vendors.
- For each of the 5 scenarios × 2 vendors, run `itests/bin/run-scenario.sh --rows 1000
  --chunk 100 --warmup`.
- Upload `itests/reports/*.json` as a build artifact (retention 14d).
- Failure blocks merge.

## Configuration

The workflows read no secrets beyond the standard `GITHUB_TOKEN`. The itests/ compose stack
runs in-process as service containers; no Docker-in-Docker is required.

## Invariants

- `I-CI1` — Every workflow file uses pinned action versions (`@v4`, `@v2`).
- `I-CI2` — Workflows MUST NOT install vendor dependencies from a cache key derived from
  `composer.lock` until that file is committed (currently it is gitignored; see the
  follow-up in the project's `.gitignore`).
- `I-CI3` — `itests-smoke.yml` MUST NOT touch `src/`, `tests/`, `composer.json` runtime deps,
  or `phpunit.xml.dist` per ADR-0001::I-IT1.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| Service container fails healthcheck | workflow fails at the service step; the run aborts. |
| itests scenario emits non-zero `errors` | workflow step exits non-zero; PR is blocked. |
| Workflow file syntax error | GitHub Actions reports a YAML parse error before any step runs. |
| PHP extension missing | `shivammathur/setup-php` reports the missing extension; the workflow fails fast. |

## Cross-Links

- ADR-0001 — Wave IT infrastructure; this component is the CI gate.
- `itests/README.md` (planned, AR-011) — the underlying subsystem whose smoke gate this is.
- `tests/PhpUnit/TestRun.php` — PHPUnit configuration consumed by `tests.yml`.

## Source

- `.github/workflows/tests.yml` (planned; baseline PR)
- `.github/workflows/itests-smoke.yml` (planned, AR-016)
