<?php
/**
 * @file update_db_v71_worker_batch_progress.php
 * @description Migration to add jobs_processed and batch_limit to the workers table.
 */

if (!isset($pdo)) {
    require_once __DIR__ . '/../../public/includes/init.php';
    $db = getDatabase();
    $pdo = $db->getPdo();
}

echo "Starting Migration v71 (Worker Batch Progress Columns)...\n";

try {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'mysql') {
        // MySQL column check
        $stmt = $pdo->query("SHOW COLUMNS FROM workers LIKE 'jobs_processed'");
        $hasProcessed = (bool)$stmt->fetch();
        if (!$hasProcessed) {
            echo "Adding 'jobs_processed' column to 'workers'...\n";
            $pdo->exec("ALTER TABLE workers ADD COLUMN jobs_processed INT DEFAULT 0");
        } else {
            echo "'jobs_processed' already exists in 'workers'.\n";
        }

        $stmt = $pdo->query("SHOW COLUMNS FROM workers LIKE 'batch_limit'");
        $hasLimit = (bool)$stmt->fetch();
        if (!$hasLimit) {
            echo "Adding 'batch_limit' column to 'workers'...\n";
            $pdo->exec("ALTER TABLE workers ADD COLUMN batch_limit INT DEFAULT 0");
        } else {
            echo "'batch_limit' already exists in 'workers'.\n";
        }
    } else {
        // SQLite column check
        $stmt = $pdo->query("PRAGMA table_info(workers)");
        $cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasProcessed = false;
        $hasLimit = false;

        foreach ($cols as $col) {
            if ($col['name'] === 'jobs_processed') $hasProcessed = true;
            if ($col['name'] === 'batch_limit') $hasLimit = true;
        }

        if (!$hasProcessed) {
            echo "Adding 'jobs_processed' column to 'workers'...\n";
            $pdo->exec("ALTER TABLE workers ADD COLUMN jobs_processed INTEGER DEFAULT 0");
        } else {
            echo "'jobs_processed' already exists in 'workers'.\n";
        }

        if (!$hasLimit) {
            echo "Adding 'batch_limit' column to 'workers'...\n";
            $pdo->exec("ALTER TABLE workers ADD COLUMN batch_limit INTEGER DEFAULT 0");
        } else {
            echo "'batch_limit' already exists in 'workers'.\n";
        }
    }

    echo "Migration v71 completed successfully.\n";
} catch (Exception $e) {
    echo "Migration v71 failed: " . $e->getMessage() . "\n";
    exit(1);
}
