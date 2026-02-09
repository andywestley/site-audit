<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v24: Trinity Model Source Types...\n";

try {
    $pdo->beginTransaction();

    // Add source_type to issues table
    try {
        $pdo->exec("ALTER TABLE issues ADD COLUMN source_type TEXT DEFAULT 'static'");
        echo "Added 'source_type' column to 'issues'.\n";
    } catch (Exception $e) {
        echo "Column 'source_type' likely exists: " . $e->getMessage() . "\n";
    }

    $pdo->commit();
    echo "Migration v24 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
