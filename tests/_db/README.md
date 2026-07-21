# Database Fixtures

This directory contains idempotent DDL fixtures for opt-in database integration tests.
Each platform key maps to one SQL file and must preserve the same four-table shape while
using vendor-canonical column types.

## Platform keys

| Platform key | Target |
|---|---|
| `mysql8` | MySQL 8.0 |
| `mysql84` | MySQL 8.4 |
| `mariadb10` | MariaDB 10 |
| `mariadb11` | MariaDB 11 |
| `postgres16` | PostgreSQL 16 |
| `postgres17` | PostgreSQL 17 |

## Conventions

- DDL must remain safe to replay with `CREATE TABLE IF NOT EXISTS`.
- Tables must be created in parent-first order: `bench_users`, `bench_orders`,
  `bench_events`, then `bench_shard_routing`.
- Tables must be removed in child-first order: `bench_events`, `bench_orders`,
  `bench_shard_routing`, then `bench_users`.
- Foreign keys must reference columns with matching vendor-specific types.
- Platform differences belong in SQL files, not in the shared fixture loader.
- Fixture files contain DDL only; individual tests own their data setup.

## Running an opt-in test

Set `SHARD_TEST_DSN` to a Doctrine DBAL URL. Set `SHARD_TEST_PLATFORM` when the
platform cannot be inferred from the URL.

```bash
SHARD_TEST_DSN='mysql://user:password@127.0.0.1/database' \
SHARD_TEST_PLATFORM='mysql84' \
vendor/bin/phpunit tests/Strategy/HashShardStrategyIntegrationTest.php
```

Tests using `Tests\Db\RequiresDatabase` are skipped when `SHARD_TEST_DSN` is not set.
The trait applies each DDL statement through Doctrine DBAL and removes the fixture tables
after each test.
