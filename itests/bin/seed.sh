#!/usr/bin/env bash
set -euo pipefail

# Wave IT / DE-009 — populate the bench_itests_* tables on both vendors.
#
# Flags:
#   --users N             number of users (default 10000)
#   --per-user N          orders per user (default 5)
#   --events-per-order N  events per order (default 3)
#   --chunk N             insert batch size (default 1000)
#   --reset               TRUNCATE events, orders, users (children first) on both vendors
#   --dsn-mysql DSN       override mysql DSN (default mysql://root:itests@127.0.0.1:33061/itests)
#   --dsn-pg DSN          override pg DSN (default pgsql://itests:itests@127.0.0.1:54321/itests)
#
# DoD:
#   bash itests/bin/seed.sh --users 1000 --per-user 5 --events-per-order 3 --reset --chunk 500
#   populates all three tables on both vendors.
#   Re-running without --reset exits 1 with the empty-tables hint.

USERS=10000
PER_USER=5
EVENTS_PER_ORDER=3
CHUNK=1000
RESET=0
DSN_MYSQL='mysql://root:itests@127.0.0.1:33061/itests'
DSN_PG='pgsql://itests:itests@127.0.0.1:54321/itests'

while [ $# -gt 0 ]; do
    case "$1" in
        --users)            USERS="$2"; shift 2 ;;
        --per-user)         PER_USER="$2"; shift 2 ;;
        --events-per-order) EVENTS_PER_ORDER="$2"; shift 2 ;;
        --chunk)            CHUNK="$2"; shift 2 ;;
        --reset)            RESET=1; shift ;;
        --dsn-mysql)        DSN_MYSQL="$2"; shift 2 ;;
        --dsn-pg)           DSN_PG="$2"; shift 2 ;;
        --help|-h)
            sed -n '2,18p' "$0"
            exit 0
            ;;
        *)
            echo "unknown flag: $1" >&2
            exit 2
            ;;
    esac
done

COMPOSE_FILE="$(dirname "$0")/../docker-compose.yml"
SEED_PHP="$(dirname "$0")/seed.php"

if ! command -v docker >/dev/null 2>&1; then
    echo "docker not found in PATH" >&2
    exit 1
fi

if ! docker compose -f "$COMPOSE_FILE" ps --services --status running 2>/dev/null | grep -q .; then
    echo "itests stack is not running. Start it with: bash itests/bin/itests-up.sh && bash itests/bin/migrate-up.sh" >&2
    exit 1
fi

reset_vendor() {
    local vendor="$1"
    local dsn="$2"

    if [ "$vendor" = "mysql" ]; then
        docker compose -f "$COMPOSE_FILE" exec -T mysql \
            mysql -uroot -pitests itests -e "SET FOREIGN_KEY_CHECKS=0; TRUNCATE TABLE bench_itests_events; TRUNCATE TABLE bench_itests_orders; TRUNCATE TABLE bench_itests_users; TRUNCATE TABLE bench_itests_shard_routing; SET FOREIGN_KEY_CHECKS=1;"
    else
        docker compose -f "$COMPOSE_FILE" exec -T postgres \
            psql -U itests -d itests -v ON_ERROR_STOP=1 -c "TRUNCATE TABLE bench_itests_events, bench_itests_orders, bench_itests_users, bench_itests_shard_routing RESTART IDENTITY CASCADE;"
    fi
}

assert_empty_vendor() {
    local vendor="$1"
    local dsn="$2"
    local probe_php
    probe_php="$(mktemp)"
    cat >"$probe_php" <<EOF
<?php
require_once '$SEED_PHP';
EOF
    # Use a small inline query via docker exec instead of relying on the driver.
    if [ "$vendor" = "mysql" ]; then
        local n
        n=$(docker compose -f "$COMPOSE_FILE" exec -T mysql \
            mysql -uroot -pitests itests -Nse "SELECT (SELECT COUNT(*) FROM bench_itests_users)+(SELECT COUNT(*) FROM bench_itests_orders)+(SELECT COUNT(*) FROM bench_itests_events)+(SELECT COUNT(*) FROM bench_itests_shard_routing);")
        rm -f "$probe_php"
        if [ "${n:-0}" != "0" ]; then
            echo "tables are not empty on $vendor (rows=$n); pass --reset to truncate before seeding" >&2
            exit 1
        fi
    else
        local n
        n=$(docker compose -f "$COMPOSE_FILE" exec -T postgres \
            psql -U itests -d itests -tA -c "SELECT (SELECT COUNT(*) FROM bench_itests_users)+(SELECT COUNT(*) FROM bench_itests_orders)+(SELECT COUNT(*) FROM bench_itests_events)+(SELECT COUNT(*) FROM bench_itests_shard_routing);")
        rm -f "$probe_php"
        if [ "${n:-0}" != "0" ]; then
            echo "tables are not empty on $vendor (rows=$n); pass --reset to truncate before seeding" >&2
            exit 1
        fi
    fi
}

if [ "$RESET" = "1" ]; then
    echo "resetting mysql ..."
    reset_vendor mysql "$DSN_MYSQL"
    echo "resetting pg ..."
    reset_vendor pg "$DSN_PG"
else
    echo "checking empty tables on mysql ..."
    assert_empty_vendor mysql "$DSN_MYSQL"
    echo "checking empty tables on pg ..."
    assert_empty_vendor pg "$DSN_PG"
fi

seed_table() {
    local vendor="$1"
    local dsn="$2"
    local table="$3"
    local rows="$4"
    local user_start="$5"
    local order_start="$6"

    local extra=()
    if [ "$table" = "orders" ]; then
        extra=(--user-id-start="$user_start")
    fi
    if [ "$table" = "events" ]; then
        extra=(--order-id-start="$order_start")
    fi

    php "$SEED_PHP" \
        --vendor="$vendor" \
        --table="$table" \
        --dsn="$dsn" \
        --rows="$rows" \
        --chunk="$CHUNK" \
        "${extra[@]}"
}

ORDERS=$((USERS * PER_USER))
EVENTS=$((ORDERS * EVENTS_PER_ORDER))

for vendor_pair in "mysql:$DSN_MYSQL" "pg:$DSN_PG"; do
    vendor="${vendor_pair%%:*}"
    dsn="${vendor_pair#*:}"

    echo "seeding $vendor users ($USERS) ..."
    seed_table "$vendor" "$dsn" "users" "$USERS" 1 1

    echo "seeding $vendor orders ($ORDERS) ..."
    seed_table "$vendor" "$dsn" "orders" "$ORDERS" 1 1

    echo "seeding $vendor events ($EVENTS) ..."
    seed_table "$vendor" "$dsn" "events" "$EVENTS" 1 1
done

echo "seed done: $USERS users, $ORDERS orders, $EVENTS events on both vendors"