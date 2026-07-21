#!/usr/bin/env bash
set -euo pipefail

# Wave IT / DE-008 — apply the bench_itests_* schema to the itests stack.
# Idempotent: every CREATE in the SQL files uses IF NOT EXISTS.
# Stack must be up; bring it up via: bash itests/bin/itests-up.sh

COMPOSE_FILE="$(dirname "$0")/../docker-compose.yml"

if ! command -v docker >/dev/null 2>&1; then
    echo "docker not found in PATH" >&2
    exit 1
fi

if ! docker compose -f "$COMPOSE_FILE" ps --services --status running 2>/dev/null | grep -q .; then
    echo "itests stack is not running. Start it with: bash itests/bin/itests-up.sh" >&2
    exit 1
fi

MYSQL_SQL="$(dirname "$0")/../migrations/mysql.sql"
PG_SQL="$(dirname "$0")/../migrations/postgres.sql"

if [ ! -f "$MYSQL_SQL" ]; then
    echo "missing migration file: $MYSQL_SQL" >&2
    exit 1
fi

if [ ! -f "$PG_SQL" ]; then
    echo "missing migration file: $PG_SQL" >&2
    exit 1
fi

echo "applying mysql.sql ..."
docker compose -f "$COMPOSE_FILE" exec -T mysql \
    mysql -uroot -pitests itests < "$MYSQL_SQL"

echo "applying postgres.sql ..."
docker compose -f "$COMPOSE_FILE" exec -T postgres \
    psql -U itests -d itests -v ON_ERROR_STOP=1 -f - < "$PG_SQL"

MARIADB_SQL="$(dirname "$0")/../migrations/mariadb.sql"
if [ -f "$MARIADB_SQL" ]; then
    echo "applying mariadb.sql ..."
    docker compose -f "$COMPOSE_FILE" exec -T mariadb \
        mariadb -uroot -pitests itests < "$MARIADB_SQL"
fi

echo "migrations applied"