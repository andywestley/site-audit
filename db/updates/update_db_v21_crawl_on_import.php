<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v21: Run Crawl On Import Flag...\n";

try {
    $pdo->beginTransaction();

    // Add run_crawl_on_import
    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN run_crawl_on_import INTEGER DEFAULT 0");
        echo "Added 'run_crawl_on_import' column.\n";
    } catch (Exception $e) {
        echo "Column 'run_crawl_on_import' likely exists or error: " . $e->getMessage() . "\n";
    }

    $pdo->commit();
    echo "Migration v21 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
