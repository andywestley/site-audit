#!/usr/bin/env bash
# ==============================================================================
# Site Audit - Scheduled Exporter Worker Runner (Cron Dispatcher)
# ==============================================================================
# Usage in crontab / Plesk Scheduled Tasks:
#   /path/to/site-audit/scripts/run_cron_exporter.sh [optional_interval_e.g._2m]
# ==============================================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

NODE_BIN=""
for candidate in \
    "/opt/plesk/node/24/bin/node" \
    "/opt/plesk/node/22/bin/node" \
    "/opt/plesk/node/20/bin/node" \
    "/opt/plesk/node/18/bin/node" \
    "$(which node 2>/dev/null || true)" \
    "/usr/local/bin/node" \
    "/usr/bin/node"; do
    if [ -n "$candidate" ] && [ -x "$candidate" ]; then
        NODE_BIN="$candidate"
        break
    fi
done

if [ -z "$NODE_BIN" ]; then
    echo "ERROR: Node.js binary could not be found." >&2
    exit 1
fi

LOGS_DIR="$PROJECT_DIR/logs"
mkdir -p "$LOGS_DIR"

INTERVAL="${1:-2m}"

cd "$PROJECT_DIR"
exec "$NODE_BIN" "$PROJECT_DIR/worker/export_worker.js" "--cron=$INTERVAL" >> "$LOGS_DIR/cron-export.log" 2>&1
