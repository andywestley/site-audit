<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v22: Remediation & Hashing...\n";

try {
    $pdo->beginTransaction();

    // 1. Add columns to issues table
    try {
        $pdo->exec("ALTER TABLE issues ADD COLUMN status TEXT DEFAULT 'active'");
        echo "Added 'status' column to 'issues'.\n";
    } catch (Exception $e) {
        echo "Column 'status' likely exists: " . $e->getMessage() . "\n";
    }

    try {
        $pdo->exec("ALTER TABLE issues ADD COLUMN match_hash TEXT");
        echo "Added 'match_hash' column to 'issues'.\n";
    } catch (Exception $e) {
        echo "Column 'match_hash' likely exists: " . $e->getMessage() . "\n";
    }

    // 2. Create remediation_rules table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS remediation_rules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            scope TEXT NOT NULL, -- instance, page, site
            match_hash TEXT NOT NULL,
            page_url TEXT,
            issue_code TEXT,
            new_status TEXT NOT NULL,
            justification TEXT,
            user_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
        )
    ");
    echo "Created 'remediation_rules' table.\n";

    // 3. Add Indexes
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_issues_match_hash ON issues(match_hash)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_remediation_match_hash ON remediation_rules(match_hash)");
    echo "Created indexes for hashing.\n";

    $pdo->commit();
    echo "Migration v22 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
