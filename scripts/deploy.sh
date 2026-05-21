#!/bin/bash
# ==============================================================================
# Site Audit Production Deployment Script
# ==============================================================================
# Designed to run post-deployment on the production Linux server to install 
# dependencies, set permissions, run migrations, and recycle worker processes.
# ==============================================================================

# Exit immediately if any command fails
set -e

# Clear screen or print neat separator
echo "========================================================================"
echo "          🚀 Starting Site Audit Post-Deployment Steps..."
echo "========================================================================"

# Get the directory of the script and resolve to the project root
SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" &> /dev/null && pwd )"
PROJECT_ROOT="$( dirname "$SCRIPT_DIR" )"

cd "$PROJECT_ROOT"
echo "Working Directory: $PROJECT_ROOT"

# Auto-detect PHP binary on Plesk or VPS environments and add to PATH
echo "🔍 Locating PHP binary..."
for php_dir in /opt/plesk/php/8.3/bin /opt/plesk/php/8.2/bin /opt/plesk/php/8.1/bin /opt/plesk/php/8.0/bin /usr/local/bin /usr/bin; do
    if [ -d "$php_dir" ] && [ -x "$php_dir/php" ]; then
        echo "   - Found PHP at: $php_dir/php. Adding to PATH."
        export PATH="$php_dir:$PATH"
        break
    fi
done

# Verify php is available
if ! command -v php &> /dev/null; then
    echo "❌ Error: 'php' binary could not be found in PATH. Please ensure PHP is installed."
    exit 1
fi

# Auto-detect Node.js & NPM binaries on Plesk, NVM, or standard VPS environments and add to PATH
echo "🔍 Locating Node.js and NPM binaries..."
# Source NVM if it exists
for nvm_sh in "$HOME/.nvm/nvm.sh" "/home/$(whoami)/.nvm/nvm.sh" "/root/.nvm/nvm.sh"; do
    if [ -f "$nvm_sh" ]; then
        echo "   - Sourcing NVM from $nvm_sh"
        . "$nvm_sh" || true
        break
    fi
done

# Add common Node/NPM paths to PATH
for node_path in \
    /opt/plesk/node/22/bin \
    /opt/plesk/node/20/bin \
    /opt/plesk/node/18/bin \
    /opt/plesk/node/16/bin \
    /usr/local/bin \
    /usr/bin \
    /bin \
    "$HOME/.nvm/versions/node"/*/bin \
    "/home/$(whoami)/.nvm/versions/node"/*/bin; do
    if [ -d "$node_path" ] && [ -x "$node_path/node" ]; then
        echo "   - Found Node/NPM directory: $node_path. Adding to PATH."
        export PATH="$node_path:$PATH"
        break
    fi
done

# Verify Node.js is available
if command -v node &> /dev/null; then
    echo "   - Found Node.js: $(node -v) at $(command -v node)"
else
    echo "⚠️  Warning: 'node' binary could not be found in PATH."
fi

# 1. Install Composer PHP dependencies
if [ -f "composer.json" ]; then
    echo "📦 Installing Composer production dependencies..."
    if command -v composer &> /dev/null; then
        composer install --no-dev --optimize-autoloader --no-interaction
    else
        echo "⚠️  Warning: 'composer' command not found. Skipping PHP dependencies install."
    fi
else
    echo "ℹ️  No composer.json found. Skipping."
fi

# 2. Install Node.js NPM dependencies
if [ -f "package.json" ]; then
    echo "📦 Installing Node.js production dependencies..."
    if command -v npm &> /dev/null; then
        npm install --omit=dev --no-audit --no-fund
    else
        echo "❌ Error: 'npm' command not found! Cannot install Node dependencies."
        echo "   Please make sure Node.js and NPM are installed on the server."
        exit 1
    fi
else
    echo "ℹ️  No package.json found. Skipping."
fi

# 3. Securely verify and create critical writable folders
echo "📁 Setting up directory structures and permissions..."
WRITABLE_DIRS=("db" "logs" "temp_report_page")

for dir in "${WRITABLE_DIRS[@]}"; do
    if [ ! -d "$dir" ]; then
        echo "   - Creating directory: $dir"
        mkdir -p "$dir"
    fi
    echo "   - Securing permissions: $dir (chmod 775)"
    chmod 775 "$dir"
done

# Ensure database file itself is writable if it exists
if [ -f "db/database.sqlite" ]; then
    chmod 664 db/database.sqlite
fi

# 4. Execute database migrations headlessly
echo "🗄️  Running database migrations..."
if [ -f "scripts/migrate_cli.php" ]; then
    php scripts/migrate_cli.php
else
    echo "❌ Error: scripts/migrate_cli.php not found! Cannot run migrations."
    exit 1
fi

# 5. Gracefully recycle Node.js background workers
# Since the workers run as recurrent cron tasks, we kill the existing running instances
# so that the next cron execution starts them up with the newly deployed codebase.
echo "🔄 Recycling active background worker processes..."

# Gracefully terminate main scanner worker
if pgrep -f "node worker/index.js" > /dev/null; then
    echo "   - Terminating active scanner worker instances..."
    pkill -f "node worker/index.js" || true
else
    echo "   - No active scanner worker processes detected."
fi

# Gracefully terminate export worker
if pgrep -f "node worker/export_worker.js" > /dev/null; then
    echo "   - Terminating active export worker instances..."
    pkill -f "node worker/export_worker.js" || true
else
    echo "   - No active export worker processes detected."
fi

# 6. Syntax check verification for scanner worker
echo "🔍 Performing integrity checks..."
if [ -f "worker/index.js" ] && command -v node &> /dev/null; then
    echo "   - Verifying scanner worker dependencies and syntax..."
    node -e "try { require('./worker/index.js'); console.log('   - Worker syntax check: PASS (All modules loaded successfully)'); } catch(e) { console.error('❌ Worker load error:', e); process.exit(1); }"
else
    echo "⚠️  Warning: 'node' command not found or 'worker/index.js' missing. Skipping integrity checks."
fi

echo "========================================================================"
echo "          🎉 Deployment Complete! Site Audit is up to date."
echo "========================================================================"
exit 0
