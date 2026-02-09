<?php
// Migration v25: Add Unique constraint to pages table
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v25: Page Unique Constraint & Deduplication...\n";

try {
    $pdo->beginTransaction();

    // 1. Deduplicate
    echo "Step 1: Removing existing duplicates...\n";
    $sql = "SELECT site_id, url, COUNT(*) as c, MIN(id) as keep_id, GROUP_CONCAT(id) as all_ids 
            FROM pages 
            GROUP BY site_id, url 
            HAVING c > 1";
    $dupes = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    
    $deletedCount = 0;
    foreach ($dupes as $d) {
        $keepId = $d['keep_id'];
        $allIds = explode(',', $d['all_ids']);
        $deleteIds = array_diff($allIds, [$keepId]);
        if (!empty($deleteIds)) {
            $toDelete = implode(',', $deleteIds);
            $pdo->exec("DELETE FROM issues WHERE page_id IN ($toDelete)");
            $pdo->exec("DELETE FROM pages WHERE id IN ($toDelete)");
            $deletedCount += count($deleteIds);
        }
    }
    echo "Removed $deletedCount duplicate pages.\n";

    // 2. Schema Change
    echo "Step 2: Altering table schema...\n";
    $pdo->exec("ALTER TABLE pages RENAME TO pages_old");
    
    $createSql = "
    CREATE TABLE pages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        site_id INTEGER NOT NULL,
        url TEXT NOT NULL,
        status TEXT DEFAULT 'queued',
        last_checked DATETIME,
        FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE,
        UNIQUE(site_id, url)
    );";
    $pdo->exec($createSql);
    
    echo "Step 3: Restoring data...\n";
    $pdo->exec("INSERT INTO pages (id, site_id, url, status, last_checked) 
                SELECT id, site_id, url, status, last_checked FROM pages_old");
    
    $pdo->exec("DROP TABLE pages_old");

    $pdo->commit();
    echo "Migration v25 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
