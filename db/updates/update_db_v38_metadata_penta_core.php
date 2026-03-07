<?php
/**
 * Migration v38: Metadata Penta-core
 * Adds 'og_score' and 'og_details' columns to the pages table.
 */

require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$dbFile = __DIR__ . '/../database.sqlite';
$db = new Database($dbFile);
$pdo = $db->getPdo();

echo "Starting Migration v38: Metadata Penta-core...\n";

try {
    $pdo->beginTransaction();

    // Check existing columns in pages
    $stmt = $pdo->query("PRAGMA table_info(pages)");
    $cols = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');

    if (!in_array('og_score', $cols)) {
        $pdo->exec("ALTER TABLE pages ADD COLUMN og_score INTEGER");
        echo "Added 'og_score' column to pages table.\n";
    } else {
        echo "'og_score' column already exists.\n";
    }

    if (!in_array('og_details', $cols)) {
        $pdo->exec("ALTER TABLE pages ADD COLUMN og_details TEXT"); // JSON string
        echo "Added 'og_details' column to pages table.\n";
    } else {
        echo "'og_details' column already exists.\n";
    }

    $pdo->commit();
    echo "\nMigration v38 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
