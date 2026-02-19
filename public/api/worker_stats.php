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
    $stmt = $pdo->query("
        SELECT p.id, p.url, s.name as site_name, s.id as site_id,
               CASE 
                    WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                    ELSE p.url 
               END as display_url
        FROM pages p 
        JOIN sites s ON p.site_id = s.id 
        LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS INTEGER) = uj.id
        WHERE p.status = 'processing' 
        LIMIT 1
    ");
    $currentJob = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($currentJob) {
        $currentJob['link_url'] = "/site/{$currentJob['site_id']}/pages/{$currentJob['id']}/index.php";
    }
}

// 2.5 Heartbeat
$stmt = $pdo->query("SELECT value FROM settings WHERE key = 'worker_last_run'");
$lastRun = $stmt->fetchColumn();

// 2.6 Queued List
$qPage = isset($_GET['q_page']) ? (int)$_GET['q_page'] : 1;
$qLimit = isset($_GET['q_limit']) ? (int)$_GET['q_limit'] : 50;
$qOffset = ($qPage - 1) * $qLimit;

$queuedList = $pdo->prepare("
    SELECT p.id, p.url, p.priority, s.name as site_name, s.id as site_id,
           CASE 
                WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                ELSE p.url 
           END as display_url
    FROM pages p 
    JOIN sites s ON p.site_id = s.id 
    LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS INTEGER) = uj.id
    WHERE p.status IN ('queued', 'new')
    ORDER BY p.priority DESC, p.last_checked ASC, p.id ASC 
    LIMIT :limit OFFSET :offset
");
$queuedList->bindValue(':limit', $qLimit, PDO::PARAM_INT);
$queuedList->bindValue(':offset', $qOffset, PDO::PARAM_INT);
$queuedList->execute();
$queuedList = $queuedList->fetchAll(PDO::FETCH_ASSOC);

foreach ($queuedList as &$job) {
    $job['link_url'] = "/site/{$job['site_id']}/pages/{$job['id']}/index.php";
}

// 3. Recently Finished (from scan_history)
$recentJobs = $pdo->query("
    SELECT sh.status_code, sh.success, sh.duration_ms, sh.created_at, sh.message, p.id as page_id, p.url, s.name as site_name, s.id as site_id,
           CASE 
                WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                ELSE p.url 
           END as display_url
    FROM scan_history sh 
    JOIN pages p ON sh.page_id = p.id 
    JOIN sites s ON p.site_id = s.id 
    LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS INTEGER) = uj.id
    ORDER BY sh.created_at DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

foreach ($recentJobs as &$job) {
    $job['link_url'] = "/site/{$job['site_id']}/pages/{$job['page_id']}/index.php";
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
$logFile = __DIR__ . '/../../logs/discovery_crawler.log';
// removed log tail to reduce payload size
$lastActive = file_exists($logFile) ? filemtime($logFile) : 0;

// 6. System Stats
$systemStats = [
    'memory' => 'N/A',
    'load' => 'N/A',
    'node_procs' => 0,
    'chrome_procs' => 0,
    'os' => PHP_OS
];

if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
    // Linux/Unix Stats
    
    // Load
    $load = sys_getloadavg();
    if ($load) {
        $systemStats['load'] = implode(', ', array_map(fn($n) => round($n, 2), $load));
    }

    // Memory (from free -m)
    $free = shell_exec('free -m');
    if ($free) {
        $lines = explode("\n", trim($free));
        if (isset($lines[1])) {
            $parts = preg_split('/\s+/', $lines[1]);
            // parts: [Mem:, total, used, free, shared, buff/cache, available]
            if (isset($parts[1]) && isset($parts[2])) {
                $total = round($parts[1] / 1024, 1);
                $used = round($parts[2] / 1024, 1);
                $systemStats['memory'] = "{$used}GB / {$total}GB";
            }
        }
    }

    // Processes
    $systemStats['node_procs'] = (int)shell_exec('pgrep -c node') ?: 0;
    $systemStats['chrome_procs'] = (int)shell_exec('pgrep -c chrome') ?: 0;
} else {
    // Windows Fallbacks (mostly for dev)
    $systemStats['memory'] = round(memory_get_usage(true) / 1024 / 1024, 1) . "MB (PHP)";
    $systemStats['node_procs'] = (int)shell_exec('tasklist /FI "IMAGENAME eq node.exe" /NH | find /c /v ""') ?: 0;
    $systemStats['chrome_procs'] = (int)shell_exec('tasklist /FI "IMAGENAME eq chrome.exe" /NH | find /c /v ""') ?: 0;
}

echo json_encode([
    'queued' => $queued,
    'processing_count' => $processing,
    'current_job' => $currentJob,
    'recent_jobs' => $recentJobs,
    'worker_last_run' => $lastRun,
    'queued_list' => $queuedList,
    'queued_pagination' => [
        'current_page' => $qPage,
        'limit' => $qLimit,
        'total_queued' => $queued + ($stats['new'] ?? 0) // Queued + New are both in the list
    ],
    'crawler_status' => [
        'running' => $crawlerRunning,
        'last_active' => $lastActive,
        'log_file_exists' => file_exists($logFile)
    ],
    'system_stats' => $systemStats
]);
