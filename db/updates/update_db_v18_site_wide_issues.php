<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

echo "Migrating: Adding site_wide_issues to site_stats_history...\n";

try {
    // Check if column exists
    $stmt = $pdo->query("PRAGMA table_info(site_stats_history)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $exists = false;
    foreach ($columns as $col) {
        if ($col['name'] === 'site_wide_issues') {
            $exists = true;
            break;
        }
    }

    if (!$exists) {
        $pdo->exec("ALTER TABLE site_stats_history ADD COLUMN site_wide_issues INTEGER DEFAULT 0");
        echo "Success: Column 'site_wide_issues' added.\n";
    } else {
        echo "Info: Column 'site_wide_issues' already exists.\n";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
