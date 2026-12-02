<?php
/**
 * Migration v37: Worker Performance Tracking
 * Creates the worker_performance_stats table for hourly throughput monitoring.
 */

$dbFile = __DIR__ . '/../database.sqlite';
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Starting Migration v37...\n";

// Create worker_performance_stats table
$pdo->exec("CREATE TABLE IF NOT EXISTS worker_performance_stats (
    hour_time DATETIME PRIMARY KEY,
    job_count INTEGER DEFAULT 0,
    avg_duration_ms INTEGER DEFAULT 0,
    error_count INTEGER DEFAULT 0,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("CREATE INDEX IF NOT EXISTS idx_worker_perf_hour ON worker_performance_stats(hour_time)");

echo "Created worker_performance_stats table and index.\n";

// Populate with some initial data from scan_history if possible
echo "Seeding initial data from scan_history...\n";
$seedSql = "
    INSERT OR IGNORE INTO worker_performance_stats (hour_time, job_count, avg_duration_ms, error_count)
    SELECT 
        strftime('%Y-%m-%d %H:00:00', created_at) as hour,
        COUNT(*) as cnt,
        AVG(duration_ms) as avg_dur,
        SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as err_cnt
    FROM scan_history
    GROUP BY hour
";
$pdo->exec($seedSql);

echo "\nMigration v37 Complete.\n";
