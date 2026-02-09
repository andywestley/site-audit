<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v23: Target Compliance...\n";

try {
    $pdo->beginTransaction();

    // Add target_version and target_level to sites table
    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN target_version TEXT DEFAULT '2.2'");
        echo "Added 'target_version' column to 'sites'.\n";
    } catch (Exception $e) {
        echo "Column 'target_version' likely exists: " . $e->getMessage() . "\n";
    }

    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN target_level TEXT DEFAULT 'AA'");
        echo "Added 'target_level' column to 'sites'.\n";
    } catch (Exception $e) {
        echo "Column 'target_level' likely exists: " . $e->getMessage() . "\n";
    }

    $pdo->commit();
    echo "Migration v23 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
