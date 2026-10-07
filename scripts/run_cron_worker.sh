#!/usr/bin/env bash
# ==============================================================================
# Site Audit - Scheduled Scan Worker Runner (Cron Dispatcher)
# ==============================================================================
# Usage in crontab / Plesk Scheduled Tasks:
#   /path/to/site-audit/scripts/run_cron_worker.sh [optional_interval_e.g._5m]
# ==============================================================================

set -e

# Resolve project root directory dynamically
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

# Auto-discover Node.js binary (supports Plesk node paths and system binaries)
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

# Ensure logs directory exists
LOGS_DIR="$PROJECT_DIR/logs"
mkdir -p "$LOGS_DIR"

# Parse interval parameter (default 5m)
INTERVAL="${1:-5m}"

# Change to project root and run worker with --cron flag
cd "$PROJECT_DIR"
exec "$NODE_BIN" "$PROJECT_DIR/worker/index.js" "--cron=$INTERVAL" >> "$LOGS_DIR/cron-scanner.log" 2>&1
