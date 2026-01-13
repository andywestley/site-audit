<?php
if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.");
}

require_once __DIR__ . '/vendor/autoload.php';
use App\Database;
use App\Scanner;
use App\Logger;

$dbFile = __DIR__ . '/db/database.sqlite';
if (!file_exists($dbFile)) {
    // If not found, try looking one level up just in case, but __DIR__ should work if worker.php is in root.
    // Actually, init_db.php creates it in db/database.sqlite relative to root.
    // The previous error might have been due to how I ran it or where the file is.
    // Let's verify location.
}
$db = new Database($dbFile);
$logger = new Logger('worker.log');
$scanner = new Scanner($db, $logger);

echo "Worker started. Checking schedule...\n";

// --- Scheduler Logic ---
$sites = $db->getPdo()->query("SELECT * FROM sites WHERE enabled = 1")->fetchAll(PDO::FETCH_ASSOC);
foreach ($sites as $site) {
    $shouldScan = false;
    $lastScan = $site['last_scan_date'] ? strtotime($site['last_scan_date']) : 0;
    $freq = $site['frequency'] ?? 'hourly';
    $now = time();
    $diff = $now - $lastScan;

    if ($freq === 'cron') {
        // Continuous: Scan if we haven't scanned in the last 5 minutes (to prevent rapid looping)
        // or just scan always if the queue is empty? 
        // Let's say if last scan was > 5 mins ago.
        if ($diff > 300) $shouldScan = true; 
    } elseif ($freq === 'hourly') {
        if ($diff > 3600) $shouldScan = true;
    } elseif ($freq === 'daily') {
        if ($diff > 86400) $shouldScan = true;
    } elseif ($freq === 'weekly') {
        if ($diff > 604800) $shouldScan = true;
    }

    if ($shouldScan) {
        // Check if already queued to avoid duplicate queueing
        // Actually, we want to reset ALL pages to 'queued' if they are 'scanned'
        echo "Scheduling scan for site: {$site['name']} ($freq)\n";
        
        // Reset pages that are not currently queued or processing
        $stmt = $db->getPdo()->prepare("UPDATE pages SET status = 'queued' WHERE site_id = ? AND status != 'queued' AND status != 'processing'");
        $stmt->execute([$site['id']]);
        
        // Update last_scan_date to now
        // This marks when we *started* queueing the new batch
        $stmt = $db->getPdo()->prepare("UPDATE sites SET last_scan_date = DATETIME('now') WHERE id = ?");
        $stmt->execute([$site['id']]);
    }
}
// -----------------------

echo "Checking for queued pages...\n";

// Limit processing to prevent memory leaks or timeout issues
// Fetch settings
$settings = [];
try {
    $rows = $db->getPdo()->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    $settings = array_merge(['worker_limit' => 10, 'scan_delay' => 1], $rows);
} catch (Exception $e) {
    // Fallback if settings table doesn't exist yet
    $settings = ['worker_limit' => 10, 'scan_delay' => 1];
}

$limit = (int)$settings['worker_limit'];
$delay = (int)$settings['scan_delay'];
$count = 0;

echo "Config: Limit=$limit, Delay=$delay\n";

while ($count < $limit) {
    $pdo = $db->getPdo();
    // Use transaction/locking logic if needed, but for SQLite simple fetch is fine for now
    // Fetch one queued page
    $stmt = $pdo->query("SELECT * FROM pages WHERE status = 'queued' LIMIT 1");
    $page = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$page) {
        echo "No more queued pages.\n";
        break;
    }

    echo "Scanning ID {$page['id']}: {$page['url']} ... ";
    
    // Mark as processing immediately to avoid race conditions (basic)
    $updateStmt = $pdo->prepare("UPDATE pages SET status = 'processing' WHERE id = ?");
    $updateStmt->execute([$page['id']]);

    try {
        $scanner->scanPage($page['id'], $page['url']);
        echo "Done.\n";
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }

    $count++;
    // Configured Sleep
    if ($delay > 0) {
        sleep($delay);
    }
}

echo "Worker finished. Processed $count pages.\n";

// Update Heartbeat
$db->getPdo()->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_last_run', ?)")->execute([time()]);

