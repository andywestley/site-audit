<?php
/**
 * Migration v57: Page-Level Issue History Tracking
 * Creates the page_issue_stats_history table and index, and backfills current issues.
 */

if (!isset($pdo)) {
    require_once __DIR__ . '/../../public/includes/init.php';
    $db = new \App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

echo "Starting Migration v57...\n";

try {
    if ($driver === 'mysql') {
        $sql = "CREATE TABLE IF NOT EXISTS page_issue_stats_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            page_id INT NOT NULL,
            issue_code VARCHAR(255) NOT NULL,
            instance_count INT NOT NULL,
            recorded_at DATETIME NOT NULL,
            FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
        )";
        $pdo->exec($sql);
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_page_issue_history_page_code ON page_issue_stats_history(page_id, issue_code)");
    } else {
        $sql = "CREATE TABLE IF NOT EXISTS page_issue_stats_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            page_id INTEGER NOT NULL,
            issue_code TEXT NOT NULL,
            instance_count INTEGER NOT NULL,
            recorded_at DATETIME NOT NULL,
            FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
        )";
        $pdo->exec($sql);
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_page_issue_history_page_code ON page_issue_stats_history(page_id, issue_code)");
    }
    echo "Created table page_issue_stats_history and its index.\n";

    // Backfill from currently active issues in issues table
    $stmt = $pdo->query("SELECT page_id, code, COUNT(*) as cnt FROM issues GROUP BY page_id, code");
    $activeIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Found " . count($activeIssues) . " page-level issue groupings to backfill.\n";

    if (count($activeIssues) > 0) {
        $pdo->beginTransaction();
        
        $insertSql = "INSERT INTO page_issue_stats_history (page_id, issue_code, instance_count, recorded_at) VALUES (?, ?, ?, ?)";
        $insertStmt = $pdo->prepare($insertSql);
        
        $now = date('Y-m-d H:i:s');
        $insertedCount = 0;
        foreach ($activeIssues as $row) {
            $insertStmt->execute([
                (int)$row['page_id'],
                $row['code'],
                (int)$row['cnt'],
                $now
            ]);
            $insertedCount++;
        }
        
        $pdo->commit();
        echo "Successfully backfilled {$insertedCount} records into page_issue_stats_history.\n";
    } else {
        echo "No active issues to backfill.\n";
    }

    echo "Migration v57 Complete.\n";
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "Migration v57 Error: " . $e->getMessage() . "\n";
    throw $e;
}
