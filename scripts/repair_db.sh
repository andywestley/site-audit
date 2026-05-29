#!/bin/bash
# repair_db.sh
# Automates the extraction and repair of a malformed SQLite database.
set -e

echo "==========================================="
echo "   Site Audit - SQLite Database Repair     "
echo "==========================================="

DB_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../db" && pwd)"
DB_FILE="$DB_DIR/database.sqlite"
CORRUPT_BACKUP="$DB_DIR/database.sqlite.corrupted_$(date +%Y%m%d_%H%M%S)"
REPAIRED_FILE="$DB_DIR/repaired.sqlite"
DUMP_FILE="$DB_DIR/dump.sql"

if [ ! -f "$DB_FILE" ]; then
    echo "Error: Database file not found at $DB_FILE"
    exit 1
fi

echo "WARNING: Ensure ALL workers and cron jobs are stopped before proceeding!"
read -p "Press [Enter] to begin repair or Ctrl+C to cancel..."

echo "[1/4] Dumping corrupted database to text format..."
sqlite3 "$DB_FILE" ".dump" > "$DUMP_FILE"
if [ $? -ne 0 ]; then
    echo "Warning: sqlite3 encountered errors during dump (expected for corrupted files)."
fi

# IMPORTANT: If sqlite3 hits corruption during .dump, it appends ROLLBACK; to the end.
# This causes the entire import to fail, leaving an empty database.
# We replace ROLLBACK; with COMMIT; so whatever data was successfully dumped is saved.
sed -i 's/^ROLLBACK;/COMMIT;/g' "$DUMP_FILE"

echo "[2/4] Rebuilding clean database from dump..."
if [ -f "$REPAIRED_FILE" ]; then
    rm "$REPAIRED_FILE"
fi
sqlite3 "$REPAIRED_FILE" < "$DUMP_FILE"

REPAIRED_SIZE=$(stat -c%s "$REPAIRED_FILE" 2>/dev/null || stat -f%z "$REPAIRED_FILE")
if [ "$REPAIRED_SIZE" -lt 50000 ]; then
    echo "❌ FATAL: The repaired database is abnormally small ($REPAIRED_SIZE bytes). The dump likely failed completely."
    echo "Aborting to prevent overwriting your live database with an empty file!"
    exit 1
fi

echo "[3/4] Swapping out the corrupted file..."
mv "$DB_FILE" "$CORRUPT_BACKUP" || { echo "❌ Failed to create backup! Aborting."; exit 1; }
mv "$REPAIRED_FILE" "$DB_FILE" || { echo "❌ Failed to swap in repaired file! Aborting."; exit 1; }

echo "[4/4] Cleaning up Write-Ahead Logs and temp files..."
rm -f "$DB_DIR/database.sqlite-wal"
rm -f "$DB_DIR/database.sqlite-shm"
rm -f "$DUMP_FILE"

echo "==========================================="
echo " Repair Complete!"
echo " The corrupted database was backed up to:"
echo "   $CORRUPT_BACKUP"
echo " You may now restart your workers."
echo "==========================================="
