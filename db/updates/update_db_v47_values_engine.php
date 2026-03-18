<?php
// Migration v47: Add Values Engine columns
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    // 1. Add columns to sites
    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN values_dictionary TEXT");
        $pdo->exec("ALTER TABLE sites ADD COLUMN values_enabled INTEGER DEFAULT 1");
        echo "Added values columns to sites.\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
            echo "Column values_dictionary/values_enabled already exists in sites.\n";
        } else {
            throw $e;
        }
    }

    // 2. Add column to pages
    try {
        $pdo->exec("ALTER TABLE pages ADD COLUMN values_metrics TEXT");
        echo "Added values_metrics to pages.\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
            echo "Column values_metrics already exists in pages.\n";
        } else {
            throw $e;
        }
    }

    echo "Migration v47 Complete.\n";
} catch (Exception $e) {
    echo "Migration v47 Error: " . $e->getMessage() . "\n";
}
?>
