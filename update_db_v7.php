<?php
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Adding 'wcag_criteria' column to 'issues' table...\n";

try {
    $pdo->exec("ALTER TABLE issues ADD COLUMN wcag_criteria TEXT DEFAULT NULL");
    echo "Column added successfully.\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'duplicate column name') !== false) {
        echo "Column already exists.\n";
    } else {
        die("Error: " . $e->getMessage() . "\n");
    }
}
