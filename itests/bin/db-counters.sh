#!/usr/bin/env bash
# Wave IT / DE-011 — DB-side counter capture per vendor.
#
# Emits a stable 8-row key<TAB>value set per vendor on stdout.
# Vendor is read from $DB_VENDOR ('mysql' | 'pg' | 'postgres').
# Connection params come from the same env vars the scenarios use.
#
# MySQL uses `SHOW GLOBAL STATUS` filtered to a stable subset.
# PostgreSQL uses `pg_stat_database` for the bound DB plus optional
# `pg_stat_statements` rows if the extension is installed.

set -euo pipefail

DB_VENDOR="${DB_VENDOR:-mysql}"
ROWS=()

mysql_capture() {
  local host="${DB_HOST:-127.0.0.1}"
  local port="${DB_PORT:-33061}"
  local user="${DB_USER:-root}"
  local pass="${DB_PASSWORD:-itests}"

  # Stable 8-row subset covering inserts / selects / tx / connections.
  local keys=(
    "Innodb_rows_inserted"
    "Innodb_rows_read"
    "Innodb_rows_updated"
    "Innodb_rows_deleted"
    "Com_select"
    "Com_insert"
    "Com_commit"
    "Threads_connected"
  )

  for key in "${keys[@]}"; do
    local value
    value="$(mysql --protocol=TCP -h "$host" -P "$port" -u "$user" -p"$pass" \
      -N -B -e "SHOW GLOBAL STATUS LIKE '${key}'" 2>/dev/null \
      | awk 'NR==1 {print $2}')"
    if [[ -z "${value}" ]]; then
      value="0"
    fi
    printf '%s\t%s\n' "$key" "$value"
  done
}

pg_capture() {
  local host="${DB_HOST:-127.0.0.1}"
  local port="${DB_PORT:-54321}"
  local user="${DB_USER:-postgres}"
  local pass="${DB_PASSWORD:-itests}"
  local dbname="${DB_NAME:-itests}"

  export PGPASSWORD="$pass"

  # 8-row stable subset.
  psql -h "$host" -p "$port" -U "$user" -d "$dbname" -At -F $'\t' -c "
    SELECT 'pg_stat_database_tup_inserted', tup_inserted FROM pg_stat_database WHERE datname = '${dbname}'
    UNION ALL SELECT 'pg_stat_database_tup_fetched', tup_fetched FROM pg_stat_database WHERE datname = '${dbname}'
    UNION ALL SELECT 'pg_stat_database_tup_updated', tup_updated FROM pg_stat_database WHERE datname = '${dbname}'
    UNION ALL SELECT 'pg_stat_database_tup_deleted', tup_deleted FROM pg_stat_database WHERE datname = '${dbname}'
    UNION ALL SELECT 'pg_stat_database_numbackends', numbackends FROM pg_stat_database WHERE datname = '${dbname}'
    UNION ALL SELECT 'pg_stat_database_xact_commit', xact_commit FROM pg_stat_database WHERE datname = '${dbname}'
    UNION ALL SELECT 'pg_stat_database_xact_rollback', xact_rollback FROM pg_stat_database WHERE datname = '${dbname}'
    UNION ALL SELECT 'pg_stat_database_blks_read', blks_read FROM pg_stat_database WHERE datname = '${dbname}'
  " 2>/dev/null || {
    # pg_stat_database unavailable for this DB — emit zeroed rows so the envelope shape stays stable.
    printf 'pg_stat_database_tup_inserted\t0\n'
    printf 'pg_stat_database_tup_fetched\t0\n'
    printf 'pg_stat_database_tup_updated\t0\n'
    printf 'pg_stat_database_tup_deleted\t0\n'
    printf 'pg_stat_database_numbackends\t0\n'
    printf 'pg_stat_database_xact_commit\t0\n'
    printf 'pg_stat_database_xact_rollback\t0\n'
    printf 'pg_stat_database_blks_read\t0\n'
  }
}

case "$DB_VENDOR" in
  mysql) mysql_capture ;;
  mariadb) mysql_capture ;;
  pg|postgres|postgresql) pg_capture ;;
  *) echo "unknown DB_VENDOR: $DB_VENDOR" >&2; exit 2 ;;
esac