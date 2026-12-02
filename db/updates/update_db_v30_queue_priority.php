<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

try {
    // 1. Add priority column to pages
    $pdo->exec("ALTER TABLE pages ADD COLUMN priority INTEGER DEFAULT 0");
    echo "✓ Added 'priority' column to pages table.\n";

    // 2. Add index for performance on job fetching
    $pdo->exec("CREATE INDEX idx_pages_priority_status ON pages(priority, status)");
    echo "✓ Created index on priority and status.\n";

    echo "Update complete.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    if (str_contains($e->getMessage(), "duplicate column name")) {
        echo "Priority column already exists, skipping.\n";
    }
}
