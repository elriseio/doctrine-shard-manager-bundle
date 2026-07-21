#!/usr/bin/env bash
# Wave IT / DE-011 — run-scenario envelope wrapper.
#
# Captures DB-side counters before/after, parses the ##CHUNK_BOUNDARY##
# stderr stream emitted by the scenario script, computes latency
# percentiles via itests/runner/metrics.php, and prints one envelope
# JSON line on stdout. Optionally appends the envelope as one NDJSON
# line to --report PATH.
#
# Env contract (shared with bench/README.md BENCH_DATABASE_URL):
#   DB_VENDOR    = 'mysql' | 'pg'             (required)
#   DB_HOST      = host of the running container (default 127.0.0.1)
#   DB_PORT      = mapped port (default 33061 / 54321)
#   DB_USER      = user with read access to status tables
#   DB_PASSWORD  = matching password
#   DB_NAME      = target database name
#
# Required positional / flag args:
#   --scenario <name>     Scenario key (matches itests/scenarios/<name>.php).
#   --vendor <v>          'mysql' | 'pg' — overrides DB_VENDOR if set.
#   --rows <N>            Forwarded to the scenario (see runner_base.php).
#   --chunk <N>           Forwarded to the scenario.
#   --warmup              Forwarded to the scenario.
#   --reset               Forwarded to the scenario (TRUNCATEs routing table).
#   --report <path>       Optional NDJSON output path.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RUNNER_DIR="$(cd "${SCRIPT_DIR}/../runner" && pwd)"
SCENARIO_DIR="$(cd "${SCRIPT_DIR}/../scenarios" && pwd)"

SCENARIO=""
VENDOR=""
ROWS=""
CHUNK=""
WARMUP=""
RESET=""
REPORT=""
EXTRA_ARGS=()

while [[ $# -gt 0 ]]; do
  case "$1" in
    --scenario) SCENARIO="$2"; shift 2 ;;
    --vendor)   VENDOR="$2"; shift 2 ;;
    --rows)     ROWS="$2"; shift 2 ;;
    --chunk)    CHUNK="$2"; shift 2 ;;
    --warmup)   WARMUP=1; shift ;;
    --reset)    RESET=1; shift ;;
    --report)   REPORT="$2"; shift 2 ;;
    --) shift; EXTRA_ARGS=("$@"); break ;;
    *) echo "unknown flag: $1" >&2; exit 2 ;;
  esac
done

if [[ -z "$SCENARIO" ]]; then
  echo "--scenario is required" >&2
  exit 2
fi

SCENARIO_FILE="${SCENARIO_DIR}/${SCENARIO}.php"
if [[ ! -f "$SCENARIO_FILE" ]]; then
  echo "scenario file not found: $SCENARIO_FILE" >&2
  exit 2
fi

if [[ -n "$VENDOR" ]]; then
  export DB_VENDOR="$VENDOR"
fi

if [[ -z "${DB_VENDOR:-}" ]]; then
  echo "DB_VENDOR (or --vendor) is required" >&2
  exit 2
fi

# Vendor-aware canonical DSN.
case "$DB_VENDOR" in
  mysql)
    DSN="${DB_DSN:-mysql://${DB_USER:-root}:${DB_PASSWORD:-itests}@${DB_HOST:-127.0.0.1}:${DB_PORT:-33061}/${DB_NAME:-itests}}"
    HEALTH_CMD=(bash -c 'exec 3<>/dev/tcp/${DB_HOST:-127.0.0.1}/${DB_PORT:-33061}')
    ;;
  mariadb)
    DSN="${DB_DSN:-mariadb://${DB_USER:-root}:${DB_PASSWORD:-itests}@${DB_HOST:-127.0.0.1}:${DB_PORT:-33062}/${DB_NAME:-itests}}"
    HEALTH_CMD=(bash -c 'exec 3<>/dev/tcp/${DB_HOST:-127.0.0.1}/${DB_PORT:-33062}')
    ;;
  pg|postgres|postgresql)
    DSN="${DB_DSN:-pgsql://${DB_USER:-postgres}:${DB_PASSWORD:-itests}@${DB_HOST:-127.0.0.1}:${DB_PORT:-54321}/${DB_NAME:-itests}}"
    HEALTH_CMD=(bash -c 'exec 3<>/dev/tcp/${DB_HOST:-127.0.0.1}/${DB_PORT:-54321}')
    ;;
  *) echo "unknown DB_VENDOR: $DB_VENDOR" >&2; exit 2 ;;
esac

# Health probe — best effort; emit warning but proceed so the scenario
# itself surfaces the failure with a clear error.
if ! (bash -c "exec 3<>/dev/tcp/${DB_HOST:-127.0.0.1}/${DB_PORT:-33061}" 2>/dev/null \
  || bash -c "exec 3<>/dev/tcp/${DB_HOST:-127.0.0.1}/${DB_PORT:-33062}" 2>/dev/null \
  || bash -c "exec 3<>/dev/tcp/${DB_HOST:-127.0.0.1}/${DB_PORT:-54321}" 2>/dev/null); then
  echo "WARN: DB port not reachable for vendor=$DB_VENDOR" >&2
fi

ENVELOPE_VERSION=1
RUN_ID="$(date -u +%Y%m%dT%H%M%SZ)-$$"
STARTED_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

# Snapshot DB counters BEFORE.
COUNTERS_BEFORE="$(bash "${SCRIPT_DIR}/db-counters.sh" 2>/dev/null || true)"

# Compose scenario argv.
SCENARIO_ARGS=(--dsn "$DSN" --vendor "$DB_VENDOR")
if [[ -n "$ROWS" ]];   then SCENARIO_ARGS+=(--rows "$ROWS");   fi
if [[ -n "$CHUNK" ]];  then SCENARIO_ARGS+=(--chunk "$CHUNK"); fi
if [[ -n "$WARMUP" ]]; then SCENARIO_ARGS+=(--warmup);         fi
if [[ -n "$RESET" ]];  then SCENARIO_ARGS+=(--reset);          fi

# Run scenario; capture stdout (one JSON line) and stderr (chunk boundaries).
SCENARIO_STDOUT="$(mktemp)"
SCENARIO_STDERR="$(mktemp)"
SCENARIO_RC=0
php "$SCENARIO_FILE" "${SCENARIO_ARGS[@]}" \
  >"$SCENARIO_STDOUT" 2>"$SCENARIO_STDERR" || SCENARIO_RC=$?

FINISHED_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

# Snapshot DB counters AFTER.
COUNTERS_AFTER="$(bash "${SCRIPT_DIR}/db-counters.sh" 2>/dev/null || true)"

# Compute latency percentiles from the stderr stream.
SAMPLES_PHP="$(cat <<'PHP'
$lines = file('php://stdin', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$boundaries = [];
foreach ($lines as $line) {
    if (!preg_match('/^##CHUNK_BOUNDARY##\s+(\d+)$/', $line, $m)) {
        continue;
    }
    $boundaries[] = (int) $m[1];
}
$samples = [];
for ($i = 1; $i < count($boundaries); $i++) {
    $deltaNs = $boundaries[$i] - $boundaries[$i - 1];
    $samples[] = round($deltaNs / 1e6, 4);
}
require getenv('METRICS_FILE');
echo json_encode(\Elrise\Bundle\DoctrineShardManager\Itests\Runner\MetricsCollector::computePercentiles($samples));
PHP
)"
SAMPLES_JSON="$(awk '/^##CHUNK_BOUNDARY##/ {print}' "$SCENARIO_STDERR" | METRICS_FILE="${RUNNER_DIR}/metrics.php" php -r "$SAMPLES_PHP")"

# Compose envelope via PHP so we keep numeric precision in counter deltas.
ENVELOPE_PHP="$(cat <<PHP
\$before = [];
\$after = [];
foreach (explode("\n", trim(getenv('COUNTERS_BEFORE') ?? '')) as \$row) {
    if (\$row === '') { continue; }
    [\$k, \$v] = explode("\t", \$row, 2);
    \$before[\$k] = (int) \$v;
}
foreach (explode("\n", trim(getenv('COUNTERS_AFTER') ?? '')) as \$row) {
    if (\$row === '') { continue; }
    [\$k, \$v] = explode("\t", \$row, 2);
    \$after[\$k] = (int) \$v;
}
\$delta = [];
foreach (\$after as \$k => \$v) {
    \$delta[\$k] = \$v - (\$before[\$k] ?? 0);
}

\$scenarioResult = json_decode(file_get_contents(getenv('SCENARIO_STDOUT')), true);
if (!is_array(\$scenarioResult)) {
    \$scenarioResult = ['error' => 'scenario did not emit JSON', 'rc' => (int) getenv('SCENARIO_RC')];
}

\$latency = json_decode(getenv('SAMPLES_JSON'), true);
if (!is_array(\$latency)) {
    \$latency = ['p50' => 0.0, 'p95' => 0.0, 'p99' => 0.0, 'samples' => 0];
}

\$envelope = [
    'envelope_version' => (int) getenv('ENVELOPE_VERSION'),
    'run_id' => getenv('RUN_ID'),
    'scenario' => getenv('SCENARIO'),
    'vendor' => getenv('DB_VENDOR'),
    'host' => getenv('DB_HOST_DEFAULT'),
    'started_at' => getenv('STARTED_AT'),
    'finished_at' => getenv('FINISHED_AT'),
    'scenario_result' => \$scenarioResult,
    'db_counters' => ['before' => \$before, 'after' => \$after, 'delta' => \$delta],
    'latency_ms' => \$latency,
    'errors' => [],
];
echo json_encode(\$envelope, JSON_THROW_ON_ERROR);
PHP
)"

DB_HOST_DEFAULT="${DB_HOST:-127.0.0.1}"
ENVELOPE="$(COUNTERS_BEFORE="$COUNTERS_BEFORE" \
  COUNTERS_AFTER="$COUNTERS_AFTER" \
  SCENARIO_STDOUT="$SCENARIO_STDOUT" \
  SCENARIO_RC="$SCENARIO_RC" \
  SAMPLES_JSON="$SAMPLES_JSON" \
  ENVELOPE_VERSION="$ENVELOPE_VERSION" \
  RUN_ID="$RUN_ID" \
  SCENARIO="$SCENARIO" \
  DB_VENDOR="$DB_VENDOR" \
  DB_HOST_DEFAULT="$DB_HOST_DEFAULT" \
  STARTED_AT="$STARTED_AT" \
  FINISHED_AT="$FINISHED_AT" \
  php -r "$ENVELOPE_PHP")"

echo "$ENVELOPE"

if [[ -n "$REPORT" ]]; then
  mkdir -p "$(dirname "$REPORT")"
  printf '%s\n' "$ENVELOPE" >>"$REPORT"
fi

rm -f "$SCENARIO_STDOUT" "$SCENARIO_STDERR"

exit "$SCENARIO_RC"