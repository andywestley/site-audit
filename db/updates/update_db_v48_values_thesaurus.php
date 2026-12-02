<?php
// Migration v48: Add Values Engine Thesaurus column
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    // 1. Add column to sites
    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN values_thesaurus INTEGER DEFAULT 0");
        echo "Added values_thesaurus column to sites.\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
            echo "Column values_thesaurus already exists in sites.\n";
        } else {
            throw $e;
        }
    }

    echo "Migration v48 Complete.\n";
} catch (Exception $e) {
    echo "Migration v48 Error: " . $e->getMessage() . "\n";
}
?>,Complexity:1,Description:
