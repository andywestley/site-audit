<?php
// Migration v22: Remediation & Hashing
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE issues ADD COLUMN status TEXT DEFAULT 'active'");
    @$pdo->exec("ALTER TABLE issues ADD COLUMN match_hash TEXT");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS remediation_rules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            scope TEXT NOT NULL,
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

    @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_issues_match_hash ON issues(match_hash)");
    @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_remediation_match_hash ON remediation_rules(match_hash)");
    
    echo "Migration v22 Complete or components exist.\n";
} catch (Exception $e) {
    echo "Info: " . $e->getMessage() . "\n";
}
