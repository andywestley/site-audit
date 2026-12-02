<?php
// Migration v41: Asynchronous Export Jobs
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $sql = "CREATE TABLE IF NOT EXISTS export_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        site_id INTEGER NOT NULL,
        engines TEXT NOT NULL, -- JSON array
        format TEXT NOT NULL,
        orientation TEXT NOT NULL,
        audience TEXT NOT NULL,
        status TEXT DEFAULT 'queued', -- queued, processing, completed, error
        output_file TEXT,
        error_message TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        started_at DATETIME,
        completed_at DATETIME,
        FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
    )";
    $pdo->exec($sql);
    echo "Migration v41 Complete (export_jobs table created).\n";
} catch (Exception $e) {
    echo "Migration v41 Error: " . $e->getMessage() . "\n";
}
