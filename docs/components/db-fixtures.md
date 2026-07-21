# Component: Per-DB-Version SQL Fixtures

> **Status: planned (Wave IT, AR-006)**. The directory does not yet exist on disk; AR-006
> establishes it.

## Purpose

Hand-written, per-version SQL fixtures that pin the exact DDL the bundle targets. Used by:

1. Unit tests that opt into real-database execution via `#[RequiresDatabase]` (a trait
   provided by AR-006).
2. Manual QA: operators can replay a fixture against any consumer environment to reproduce
   a bug.

Pattern ported from the dbal-manager project's `tests/_db/` (six files: mysql8, mysql84,
mariadb10, mariadb11, postgres16, postgres17).

## Location

`tests/_db/` at the repo root. One `.sql` file per supported Doctrine platform, plus a
README that documents the convention.

## Files (planned)

| File | Targets | Why separate |
|---|---|---|
| `tests/_db/mysql8_test_data_types.sql` | MySQL 8.0.x | Baseline; legacy consumers. |
| `tests/_db/mysql84_test_data_types.sql` | MySQL 8.4 | itests stack target. |
| `tests/_db/mariadb10_test_data_types.sql` | MariaDB 10.x | Consumers on MariaDB LTS. |
| `tests/_db/mariadb11_test_data_types.sql` | MariaDB 11.x | itests stack target. |
| `tests/_db/postgres16_test_data_types.sql` | PostgreSQL 16 | itests stack target. |
| `tests/_db/postgres17_test_data_types.sql` | PostgreSQL 17 | Forward-looking. |
| `tests/_db/README.md` | n/a | Convention doc. |

## Inputs / Outputs

### SQL shape (per file)

Each file is a pure DDL script with no inserts. It declares:

1. The tables the bundle's `#[Sharding]` strategies can operate on:
   `bench_users`, `bench_orders`, `bench_events`, `bench_shard_routing`.
2. The vendor-specific column types:
   - MySQL / MariaDB: `JSON`, `DATETIME`, `TINYINT`, `BIGINT AUTO_INCREMENT`.
   - PostgreSQL: `JSONB`, `TIMESTAMPTZ`, `SMALLINT`, `BIGSERIAL`.
3. The indexes the strategies rely on:
   - `idx_users_tenant` on `(tenant_id)`.
   - `uq_users_email` on `(email)`.
   - `idx_orders_user` on `(user_id)`.
   - `idx_events_type` on `(event_type)`.
4. The FK graph between users / orders / events.

### `#[RequiresDatabase]` trait (planned)

```php
namespace Elrise\Bundle\DoctrineShardManager\Tests\Db;

use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\After;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

trait RequiresDatabase
{
    abstract protected function platformKey(): string; // 'mysql84', 'postgres16', ...

    #[Before]
    protected function loadFixture(): void
    {
        $dsn = $_SERVER['SHARD_TEST_DSN'] ?? getenv('SHARD_TEST_DSN') ?: '';
        if ($dsn === '') {
            $this->markTestSkipped('SHARD_TEST_DSN not set');
        }
        $sql = file_get_contents(__DIR__ . "/../../_db/{$this->platformKey()}_test_data_types.sql");
        // Apply via DBAL Connection::executeStatement($sql); see AR-006 for the exact loader.
    }
}
```

A test that wants to opt in:

```php
use Elrise\Bundle\DoctrineShardManager\Tests\Db\RequiresDatabase;

final class HashShardStrategyIntegrationTest extends KernelTestCase
{
    use RequiresDatabase;

    protected function platformKey(): string { return 'mysql84'; }

    public function testResolveShardIdReturnsExpectedShardForKnownKeys(): void { /* ... */ }
}
```

## Configuration

`SHARD_TEST_DSN` (Doctrine DBAL-style connection string) is the convention for the single-DB
unit-test mode. The itests/ stack uses `ITESTS_MYSQL_DSN` and `ITESTS_PG_DSN` separately (see
`docs/components/itests-pipeline.md`).

## Invariants

- `I-F1` — Every `.sql` file is idempotent (`CREATE TABLE IF NOT EXISTS`); re-running is safe.
- `I-F2` — Every column type is the **vendor-canonical** type for that DB version. No
  cross-vendor portability tricks.
- `I-F3` — FK constraints are declared; the tests that opt into the trait MUST handle the
  truncation order (children before parents).
- `I-F4` — Per-DB-version differences live ONLY in the `.sql` files; the trait loader is
  shared across platforms.

## Failure Modes

| Failure | Surfaced as |
|---|---|
| `SHARD_TEST_DSN` not set | `markTestSkipped`; the test is opt-in by design. |
| DSN points to a non-existent DB | PHPUnit reports the connection error; the CI gate catches it. |
| Vendor SQL dialect drift (e.g., `JSON` vs `JSONB` declared wrong) | DBAL throws on `executeStatement`; the test fails with the underlying DB error. |

## Cross-Links

- ADR-0001 — Wave IT infrastructure; this component is layer 1 of the three-tier plan.
- `itests/README.md` (planned, AR-011) — the integration LT counterpart; the per-DB-version
  fixtures here are for single-DB unit tests, the itests/ migrations are for the LT scenarios.
- `composer.json` — adds nothing new; the trait is shipped inside the bundle's
  `tests/` namespace (autoload-dev).

## Source

- `tests/_db/README.md` (planned, AR-006)
- `tests/_db/mysql8_test_data_types.sql` (planned, AR-006)
- `tests/_db/mysql84_test_data_types.sql` (planned, AR-006)
- `tests/_db/mariadb10_test_data_types.sql` (planned, AR-006)
- `tests/_db/mariadb11_test_data_types.sql` (planned, AR-006)
- `tests/_db/postgres16_test_data_types.sql` (planned, AR-006)
- `tests/_db/postgres17_test_data_types.sql` (planned, AR-006)
- `tests/Db/RequiresDatabase.php` (planned, AR-006)
