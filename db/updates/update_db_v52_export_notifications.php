<?php
/**
 * Migration v52: Add 'is_seen' column to 'export_jobs' to support asynchronous notifications.
 */
try {
    // $pdo is provided by migrate.php
    $pdo->exec("ALTER TABLE export_jobs ADD COLUMN is_seen INTEGER DEFAULT 0");
    echo "Successfully added 'is_seen' column to 'export_jobs'.\n";
} catch (Exception $e) {
    if (str_contains($e->getMessage(), 'duplicate column name')) {
        echo "Column 'is_seen' already exists.\n";
    } else {
        throw $e;
    }
}
