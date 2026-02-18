<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

try {
    // Add cookie_strategy column to sites if it doesn't already exist from a previous attempt
    $pdo->exec("ALTER TABLE sites ADD COLUMN cookie_strategy TEXT DEFAULT 'default'");
    echo "✓ Added 'cookie_strategy' column to sites table.\n";
    echo "Update complete.\n";
} catch (Exception $e) {
    if (str_contains($e->getMessage(), "duplicate column name")) {
        echo "✓ Cookie strategy column already exists, skipping.\n";
    } else {
        echo "Error: " . $e->getMessage() . "\n";
    }
}
