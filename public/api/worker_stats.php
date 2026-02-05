<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

// 1. Queue Status & Counts
$stmt = $pdo->query("SELECT status, COUNT(*) as count FROM pages GROUP BY status");
$stats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$queued = $stats['queued'] ?? 0;
$processing = $stats['processing'] ?? 0;

// 2. Currently Processing
$currentJob = null;
if ($processing > 0) {
    $stmt = $pdo->query("SELECT p.id, p.url, s.name as site_name FROM pages p JOIN sites s ON p.site_id = s.id WHERE p.status = 'processing' LIMIT 1");
    $currentJob = $stmt->fetch(PDO::FETCH_ASSOC);
}

// 2.5 Heartbeat
$stmt = $pdo->query("SELECT value FROM settings WHERE key = 'worker_last_run'");
$lastRun = $stmt->fetchColumn();

// 2.6 Queued List
$queuedList = $pdo->query("
    SELECT p.id, p.url, s.name as site_name 
    FROM pages p 
    JOIN sites s ON p.site_id = s.id 
    WHERE p.status = 'queued' 
    ORDER BY p.id ASC 
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);



// 3. Recently Finished (from scan_history)
$recentJobs = $pdo->query("
    SELECT sh.status_code, sh.success, sh.duration_ms, sh.created_at, sh.message, p.id as page_id, p.url, s.name as site_name 
    FROM scan_history sh 
    JOIN pages p ON sh.page_id = p.id 
    JOIN sites s ON p.site_id = s.id 
    ORDER BY sh.created_at DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// --- Resolve Journey Names ---
// Collect all items that might be journeys
$journeyIds = [];
$itemsToResolve = []; // references

// Helper to collect IDs from a list
$collector = function(&$list) use (&$journeyIds, &$itemsToResolve) {
    if (empty($list)) return;
    
    // Check if it's a single item (assoc array with 'id') or a list
    // Note: $list could be $currentJob (assoc) or $queuedList (array of assoc)
    
    if (isset($list['id'])) {
        // Single Item
        if (str_starts_with($list['url'], 'JOURNEY:')) {
            $parts = explode(':', $list['url']);
            if (isset($parts[1])) {
                $jid = $parts[1];
                $journeyIds[$jid] = true;
                $itemsToResolve[] = &$list;
            }
        }
    } else {
        // Array of Items
        foreach ($list as &$item) {
            if (str_starts_with($item['url'], 'JOURNEY:')) {
                $parts = explode(':', $item['url']);
                if (isset($parts[1])) {
                    $jid = $parts[1];
                    $journeyIds[$jid] = true;
                    $itemsToResolve[] = &$item;
                }
            }
        }
    }
};

$collector($currentJob);
$collector($queuedList);
$collector($recentJobs);

if (!empty($journeyIds)) {
    $ids = array_keys($journeyIds);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, name FROM user_journeys WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $names = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // [id => name]

    foreach ($itemsToResolve as &$item) {
        $parts = explode(':', $item['url']);
        $jid = $parts[1];
        if (isset($names[$jid])) {
            // Update the display URL to be the nice Name
            // We can optionally keep the ID hidden or visible.
            // User requested: "use the title capture".
            $item['url'] = $names[$jid]; 
            // Also adding a type flag might be nice for frontend, but keeping it simple for now implies just changing the text.
            // Let's make it distinctive so it's clear it's a Journey.
            // $item['url'] = "Journey: " . $names[$jid]; // Optional prefix? User said "use the title capture".
            // Looking at screenshot "JOURNEY:3", replacing with "My Journey" is cleanest.
            // Let's add a small icon/prefix if possible, but the frontend just displays text.
            // Let's stick to just the Name for cleanliness, or "Journey: Name" if ambiguity is a risk.
            // Given the context is mixed with URLs, "Journey: Name" is safer.
            $item['url'] = "Journey: " . $names[$jid];
        }
    }
}
// 4. Crawler Status (Manual/Discovery)
$crawlerRunning = false;
if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    $output = [];
    exec("tasklist /FI \"IMAGENAME eq node.exe\"", $output);
    // Simplified check: scanning all output for run_crawler is hard with tasklist without verbose.
    // Better: Rely on log file timestamp or lock? 
    // Actually, widespread practice: `tasklist` usually just shows `node.exe`. 
    // Let's assume on Windows dev env checking node.exe is a proxy, or skip process check and rely on "Recent Activity" in logs.
    // However, for Production (Linux), `pgrep` works.
    $crawlerRunning = false; // hard to detect specific script on windows without wmic
} else {
    // Linux/Unix
    $output = [];
    exec("pgrep -f run_crawler.js", $output);
    $crawlerRunning = !empty($output);
}

// 5. Crawler Logs
$logFile = __DIR__ . '/../../logs/cli_debug.txt';
$crawlerLog = [];
if (file_exists($logFile)) {
    // Read last 20 lines
    $lines = file($logFile);
    if ($lines !== false) {
        $crawlerLog = array_slice($lines, -20);
    }
}

echo json_encode([
    'queued' => $queued,
    'processing_count' => $processing,
    'current_job' => $currentJob,
    'recent_jobs' => $recentJobs,
    'worker_last_run' => $lastRun,
    'queued_list' => $queuedList,
    'crawler_status' => [
        'running' => $crawlerRunning,
        'log_tail' => $crawlerLog,
        'log_file_exists' => file_exists($logFile)
    ]
]);
