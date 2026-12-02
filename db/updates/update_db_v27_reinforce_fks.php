<?php
// Migration v27: Reinforce FKs
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Starting Migration v27: Reinforcing Foreign Keys...\n";

try {
    // Check if reinforcement has already happened (check for CASCADE in schema if possible, or just re-run safely)
    // Rebuilding tables is heavy but safe if we use transactions and DROP TABLE IF EXISTS for the old table.
    
    $pdo->beginTransaction();

    // 1. Rebuild issues table
    @$pdo->exec("DROP TABLE IF EXISTS issues_old");
    $pdo->exec("ALTER TABLE issues RENAME TO issues_old");
    $pdo->exec("
        CREATE TABLE issues (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            page_id INTEGER NOT NULL,
            code TEXT,
            message TEXT,
            selector TEXT,
            type TEXT,
            context TEXT,
            wcag_criteria TEXT,
            line_number INTEGER,
            status TEXT DEFAULT 'active',
            match_hash TEXT,
            source_type TEXT DEFAULT 'static',
            FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec("
        INSERT INTO issues (id, page_id, code, message, selector, type, context, wcag_criteria, line_number, status, match_hash, source_type)
        SELECT id, page_id, code, message, selector, type, context, wcag_criteria, line_number, status, match_hash, source_type 
        FROM issues_old
        WHERE page_id IN (SELECT id FROM pages)
    ");
    $pdo->exec("DROP TABLE issues_old");
    @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_issues_match_hash ON issues(match_hash)");

    // 2. Rebuild scan_history table
    @$pdo->exec("DROP TABLE IF EXISTS scan_history_old");
    $pdo->exec("ALTER TABLE scan_history RENAME TO scan_history_old");
    $pdo->exec("
        CREATE TABLE scan_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            page_id INTEGER NOT NULL,
            status_code INTEGER,
            success BOOLEAN,
            message TEXT,
            duration_ms INTEGER,
            error_count INTEGER DEFAULT 0,
            warning_count INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec("
        INSERT INTO scan_history (id, page_id, status_code, success, message, duration_ms, error_count, warning_count, created_at)
        SELECT id, page_id, status_code, success, message, duration_ms, error_count, warning_count, created_at
        FROM scan_history_old
        WHERE page_id IN (SELECT id FROM pages)
    ");
    $pdo->exec("DROP TABLE scan_history_old");

    $pdo->commit();
    echo "Migration v27 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration v27 Info: " . $e->getMessage() . "\n";
}
