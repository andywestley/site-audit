<?php
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Checking for 'frequency' column in 'sites' table...\n";

try {
    $pdo->query("SELECT frequency FROM sites LIMIT 1");
    echo "Column 'frequency' already exists.\n";
} catch (Exception $e) {
    echo "Adding 'frequency' column...\n";
    // Check if index exists first to avoid error (though adding column is safe)
    // SQLite add column
    $pdo->exec("ALTER TABLE sites ADD COLUMN frequency TEXT DEFAULT 'hourly'");
    echo "Column 'frequency' added.\n";
}
echo "Migration V6 complete.\n";
