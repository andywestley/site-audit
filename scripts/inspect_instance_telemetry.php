<?php
/**
 * @file inspect_instance_telemetry.php
 * @description In-app diagnostic utility to audit scan history, crashed page jobs, worker timeouts, and queue bottlenecks.
 */

require_once __DIR__ . '/../public/includes/init.php';

use App\Database;
use App\ReportRepository;

$db = getDatabase();
$pdo = $db->getPdo();
$reportRepo = new ReportRepository($db);

echo "=================================================================\n";
echo "       SITE AUDIT IN-APP TELEMETRY & OVERNIGHT SCAN AUDIT        \n";
echo "       Execution Time: " . date('Y-m-d H:i:s') . "\n";
echo "=================================================================\n\n";

// 1. Database Connection & Storage
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
echo "--- [1] DATABASE STORAGE & ENGINE ---\n";
echo "Database Driver: {$driver}\n";

if ($driver === 'sqlite') {
    $dbFile = __DIR__ . '/../db/database.sqlite';
    if (file_exists($dbFile)) {
        $dbSizeMb = round(filesize($dbFile) / (1024 * 1024), 2);
        $walFile = $dbFile . '-wal';
        $walSizeMb = file_exists($walFile) ? round(filesize($walFile) / (1024 * 1024), 2) : 0;
        $shmFile = $dbFile . '-shm';
        $shmSizeMb = file_exists($shmFile) ? round(filesize($shmFile) / (1024 * 1024), 2) : 0;

        echo "Main DB Size   : {$dbSizeMb} MB\n";
        echo "WAL Log Size   : {$walSizeMb} MB" . ($walSizeMb > 50 ? " (⚠️ High WAL size indicates write contention)" : "") . "\n";
        echo "SHM Map Size   : {$shmSizeMb} MB\n\n";
    }
} else {
    try {
        $stmt = $pdo->query("SELECT table_schema AS 'db_name', ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS 'size_mb' FROM information_schema.tables WHERE table_schema = DATABASE() GROUP BY table_schema");
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "Database Name  : " . ($res['db_name'] ?? 'unknown') . "\n";
        echo "Database Size  : " . ($res['size_mb'] ?? 'unknown') . " MB\n\n";
    } catch (\Throwable $e) {
        echo "Database Size  : (could not query schema)\n\n";
    }
}

// 2. Page Scan Statuses across all sites
echo "--- [2] PAGE STATUS DISTRIBUTION ---\n";
$stmt = $pdo->query("SELECT status, count(*) as count FROM pages GROUP BY status ORDER BY count DESC");
$statuses = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($statuses as $st) {
    printf("  %-15s : %d\n", $st['status'], $st['count']);
}
echo "\n";

// Date filter condition based on driver
$since24hCondition = ($driver === 'sqlite')
    ? "p.last_checked >= datetime('now', '-24 hours')"
    : "p.last_checked >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";

// 3. Slowest & Longest Running Pages in Last 24 Hours
echo "--- [3] SLOWEST SCANNED PAGES IN LAST 24 HOURS (TOP 10) ---\n";
try {
    $stmt = $pdo->query("
        SELECT p.id, p.url, s.name as site_name, p.last_scan_duration, p.last_checked, p.status
        FROM pages p
        JOIN sites s ON p.site_id = s.id
        WHERE {$since24hCondition} AND p.last_scan_duration IS NOT NULL
        ORDER BY p.last_scan_duration DESC
        LIMIT 10
    ");
    $slowPages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($slowPages)) {
        echo "  No scan duration records found in the last 24 hours.\n";
    } else {
        foreach ($slowPages as $s) {
            $sec = round($s['last_scan_duration'] / 1000, 1);
            echo "  [{$s['last_checked']}] [{$s['status']}] {$sec}s - {$s['site_name']}: {$s['url']}\n";
        }
    }
} catch (\Throwable $e) {
    echo "  Could not fetch scan durations: " . $e->getMessage() . "\n";
}
echo "\n";

// 4. Recent Error Pages Summary
echo "--- [4] RECENT SCAN ERRORS / TIMEOUTS (LAST 10) ---\n";
try {
    $stmt = $pdo->query("
        SELECT p.id, p.url, s.name as site_name, p.last_checked, p.last_scan_duration
        FROM pages p
        JOIN sites s ON p.site_id = s.id
        WHERE p.status = 'error'
        ORDER BY p.last_checked DESC
        LIMIT 10
    ");
    $errorPages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($errorPages)) {
        echo "  No error pages found.\n";
    } else {
        foreach ($errorPages as $ep) {
            $sec = $ep['last_scan_duration'] ? round($ep['last_scan_duration'] / 1000, 1) . 's' : 'N/A';
            echo "  [{$ep['last_checked']}] (Duration: {$sec}) - {$ep['site_name']}: {$ep['url']}\n";
        }
    }
} catch (\Throwable $e) {
    echo "  Could not fetch error pages: " . $e->getMessage() . "\n";
}
echo "\n";

// 5. Worker Registration & Heartbeats
echo "--- [5] WORKER REGISTRATIONS & LAST HEARTBEATS ---\n";
try {
    $stmt = $pdo->query("SELECT * FROM workers ORDER BY last_heartbeat DESC");
    $workers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($workers)) {
        echo "  No registered workers in database.\n";
    } else {
        foreach ($workers as $w) {
            echo "  Worker ID: {$w['id']} | PID: {$w['pid']} | Host: {$w['hostname']} | Role: {$w['role']} | Last Heartbeat: {$w['last_heartbeat']}\n";
        }
    }
} catch (\Throwable $e) {
    echo "  Could not fetch workers: " . $e->getMessage() . "\n";
}

// 6. Concurrency & Performance Settings
echo "\n--- [6] ACTIVE SETTINGS ---\n";
try {
    $stmt = $pdo->query("SELECT `key`, `value` FROM `settings` WHERE `key` IN ('max_scanner_workers', 'max_exporter_workers', 'worker_batch_size', 'worker_memory_limit', 'crawler_page_concurrency', 'axe_timeout')");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    if (empty($settings)) {
        echo "  No explicit worker settings in database (using defaults).\n";
    } else {
        foreach ($settings as $k => $v) {
            echo "  {$k}: {$v}\n";
        }
    }
} catch (\Throwable $e) {
    echo "  Could not fetch settings: " . $e->getMessage() . "\n";
}
echo "\n=================================================================\n";


