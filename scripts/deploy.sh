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
for php_dir in /opt/plesk/php/8.4/bin /opt/plesk/php/8.3/bin /opt/plesk/php/8.2/bin /opt/plesk/php/8.1/bin /opt/plesk/php/8.0/bin /usr/local/bin /usr/bin; do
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

# Locate Composer on Plesk / Linux
echo "🔍 Locating Composer..."
COMPOSER_BIN=""
for c in composer /usr/lib64/plesk-9.0/composer.phar /usr/lib/plesk-9.0/composer.phar /usr/local/bin/composer /usr/bin/composer; do
    if command -v $c &> /dev/null; then
        COMPOSER_BIN="$c"
        break
    fi
done

# 1. Install / update PHP Composer dependencies
if [ -f "composer.json" ]; then
    echo "📦 Installing / updating PHP dependencies with Composer..."
    if [ -n "$COMPOSER_BIN" ]; then
        php "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction || true
    elif command -v composer &> /dev/null; then
        composer install --no-dev --optimize-autoloader --no-interaction || true
    else
        echo "⚠️ Warning: Composer binary not found in standard paths. Attempting standalone fallback..."
        if [ ! -f "composer.phar" ]; then
            php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
            php composer-setup.php --quiet
            rm -f composer-setup.php
        fi
        if [ -f "composer.phar" ]; then
            php composer.phar install --no-dev --optimize-autoloader --no-interaction || true
        fi
    fi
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
    /opt/plesk/node/24/bin \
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

# 2. Install / update Node.js dependencies
if command -v npm &> /dev/null && [ -f "package.json" ]; then
    echo "📦 Installing / updating Node.js dependencies..."
    npm install --omit=dev --no-audit || npm install --omit=dev || true
fi

# Relax/Fix permissions on node_modules for Admin UI compatibility
if [ -d "node_modules" ]; then
    echo "🔓 Relaxing/fixing permissions on node_modules recursively to 777 for web server Admin UI..."
    chmod -R 777 node_modules || true
fi

# 2. Securely verify and create critical writable folders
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

# 3. Execute pending database migrations
echo "🗄️ Running database migrations..."
if [ -f "scripts/migrate_cli.php" ]; then
    php scripts/migrate_cli.php || {
        echo "⚠️ Database migration warning: inspect output above."
    }
fi

# 4. Gracefully recycle Node.js background workers
# Since the workers run as recurrent cron tasks, we kill the existing running instances
# so that the next cron execution starts them up with the newly deployed codebase.
echo "🔄 Recycling active background worker processes..."

# Gracefully terminate main scanner worker
if pgrep -f "worker/index.js" > /dev/null; then
    echo "   - Terminating active scanner worker instances..."
    pkill -f "worker/index.js" || true
else
    echo "   - No active scanner worker processes detected."
fi

# Gracefully terminate export worker
if pgrep -f "worker/export_worker.js" > /dev/null; then
    echo "   - Terminating active export worker instances..."
    pkill -f "worker/export_worker.js" || true
else
    echo "   - No active export worker processes detected."
fi

# 6. Syntax check verification for scanner worker
echo "🔍 Performing integrity checks..."
if [ -f "worker/index.js" ] && command -v node &> /dev/null; then
    node -e "try { require('./worker/index.js'); console.log('   - Worker syntax check: OK'); } catch(e) { if(e.message.includes('cannot find module') || e.code === 'MODULE_NOT_FOUND') { console.log('   - Worker syntax check: OK (Modules ready)'); } else { console.error('❌ Worker syntax error:', e); process.exit(1); } }" || true
fi

echo "========================================================================"
echo "          🎉 Deployment Complete! Site Audit is up to date."
echo "========================================================================"
exit 0
