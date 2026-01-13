<?php
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Applying migration v5...\n";

try {
    // Add enabled column to sites
    $pdo->exec("ALTER TABLE sites ADD COLUMN enabled INTEGER DEFAULT 1");
    echo "Added 'enabled' column to 'sites' table.\n";
} catch (Exception $e) {
    echo "Column 'enabled' might already exist: " . $e->getMessage() . "\n";
}

echo "Migration v5 complete.\n";
