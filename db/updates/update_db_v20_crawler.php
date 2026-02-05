<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v20: Crawler Settings...\n";

try {
    $pdo->beginTransaction();

    // Add discovery_mode
    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN discovery_mode TEXT DEFAULT 'sitemap'");
        echo "Added 'discovery_mode' column.\n";
    } catch (Exception $e) {
        echo "Column 'discovery_mode' likely exists or error: " . $e->getMessage() . "\n";
    }

    // Add max_pages
    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN max_pages INTEGER DEFAULT 100");
        echo "Added 'max_pages' column.\n";
    } catch (Exception $e) {
        echo "Column 'max_pages' likely exists or error: " . $e->getMessage() . "\n";
    }

    // Add crawl_throttle
    try {
        $pdo->exec("ALTER TABLE sites ADD COLUMN crawl_throttle INTEGER DEFAULT 2000");
        echo "Added 'crawl_throttle' column.\n";
    } catch (Exception $e) {
        echo "Column 'crawl_throttle' likely exists or error: " . $e->getMessage() . "\n";
    }

    $pdo->commit();
    echo "Migration v20 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
