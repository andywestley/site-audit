<?php
// update_db_v8.php - Add 'scan_time' to sites table
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Migrating database to v8 (Adding scan_time)...\n";

try {
    // Check if column exists
    $cols = $pdo->query("PRAGMA table_info(sites)")->fetchAll(PDO::FETCH_ASSOC);
    $hasCol = false;
    foreach ($cols as $col) {
        if ($col['name'] === 'scan_time') {
            $hasCol = true;
            break;
        }
    }

    if (!$hasCol) {
        $pdo->exec("ALTER TABLE sites ADD COLUMN scan_time TEXT DEFAULT '00:00'");
        echo " - Added 'scan_time' column.\n";
    } else {
        echo " - 'scan_time' column already exists.\n";
    }

    echo "Migration complete.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
