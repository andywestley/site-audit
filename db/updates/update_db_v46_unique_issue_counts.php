<?php
// Migration v46: Add total_unique_issues tracking to snapshots
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    // 1. Add column to site_stats_history
    try {
        $pdo->exec("ALTER TABLE site_stats_history ADD COLUMN total_unique_issues INTEGER DEFAULT 0");
        echo "Added total_unique_issues to site_stats_history.\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
            echo "Column total_unique_issues already exists in site_stats_history.\n";
        } else {
            throw $e;
        }
    }

    // 2. Add column to journey_stats_history
    try {
        $pdo->exec("ALTER TABLE journey_stats_history ADD COLUMN total_unique_issues INTEGER DEFAULT 0");
        echo "Added total_unique_issues to journey_stats_history.\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
            echo "Column total_unique_issues already exists in journey_stats_history.\n";
        } else {
            throw $e;
        }
    }

    echo "Migration v46 Complete.\n";
} catch (Exception $e) {
    echo "Migration v46 Error: " . $e->getMessage() . "\n";
}
?>
