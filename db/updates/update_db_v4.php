<?php
// Migration v4: Add some indices
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_issues_page_id ON issues(page_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pages_status ON pages(status)");
    echo "Migration v4 successful or indices already exist.\n";
} catch (Exception $e) {
    echo "Migration v4 info: " . $e->getMessage() . "\n";
}
