<?php
/**
 * @file debug_logs.php
 * @description API for retrieving and tailing application and worker log files.
 * 
 * @package Site Audit\API\Debug
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';

// Auth check same as debug_data.php
// We allow access IF:
// 1. User is LOGGED IN (Admin)
// 2. OR User-Agent is the specific secret key "Antigravity-Debug-Agent"
//    (This allows the AI agent to debug without login flow)

use App\Database;
use App\Auth;

header('Content-Type: application/json');

if (php_sapi_name() === 'cli') {
    $_SERVER['HTTP_USER_AGENT'] = 'Antigravity-Debug-Agent';
    
    // Parse CLI arguments into $_GET
    for ($i = 1; $i < count($argv); $i++) {
        $arg = $argv[$i];
        if (strpos($arg, '=') !== false) {
            list($key, $value) = explode('=', $arg, 2);
            $_GET[$key] = $value;
        }
    }
}

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$auth = new Auth($db);

$isAuthorized = false;

// 1. Check Login
if ($auth->isLoggedIn()) {
    $isAuthorized = true;
}

// 2. Check Secret User-Agent
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
if ($userAgent === 'Antigravity-Debug-Agent') {
    $isAuthorized = true;
}

if (!$isAuthorized) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$action = $_GET['action'] ?? 'list';
$logDir = __DIR__ . '/../../logs';

if (!is_dir($logDir)) {
    // Attempt to create? No, just list empty or error.
    if (!mkdir($logDir, 0755, true)) {
         echo json_encode(['error' => 'Log directory missing and cannot be created']);
         exit;
    }
}

if ($action === 'list') {
    $files = [];
    $scanned = scandir($logDir);
    foreach ($scanned as $f) {
        if ($f === '.' || $f === '..') continue;
        $files[] = [
            'name' => $f,
            'size' => filesize("$logDir/$f"),
            'mtime' => date('Y-m-d H:i:s', filemtime("$logDir/$f"))
        ];
    }
    echo json_encode(['files' => $files]);
    exit;
}

if ($action === 'read') {
    $file = $_GET['file'] ?? '';
    // Security: Prevent traversal
    if (!$file || strpos($file, '..') !== false || strpos($file, '/') !== false || strpos($file, '\\') !== false) {
        echo json_encode(['error' => 'Invalid filename']);
        exit;
    }

    $path = "$logDir/$file";
    if (!file_exists($path)) {
        echo json_encode(['error' => 'File not found']);
        exit;
    }

    // Default to last 1000 lines if 'lines' param is set, or full file if not? 
    // Let's support an optional lines param.

    if (isset($_GET['lines'])) {
         $lines = (int)$_GET['lines'];
         // Read into array (careful with memory, but 10MB log is ~40MB RAM, accessible)
         $content = file($path);
         if ($content !== false) {
             $chunk = array_slice($content, -$lines);
             header('Content-Type: text/plain');
             echo implode("", $chunk);
             exit;
         }
    }

    // Full read fallback
    header('Content-Type: text/plain');
    readfile($path);
    exit;
}

if ($action === 'ps') {
    header('Content-Type: text/plain');
    $allChrome = explode("\n", trim(shell_exec('pgrep -a chrome') ?? ''));
    $nodeCount = (int)shell_exec('pgrep -f node | wc -l') ?: 0;
    
    $main = [];
    $sub = [];
    foreach ($allChrome as $line) {
        if (!$line) continue;
        if (strpos($line, '--type=') !== false) {
            $sub[] = $line;
        } else {
            $main[] = $line;
        }
    }
    
    echo "Summary:\n";
    echo "Total Chrome: " . count($allChrome) . "\n";
    echo "Categorized as Main: " . count($main) . "\n";
    echo "Categorized as Sub: " . count($sub) . "\n";
    echo "Node Processes: $nodeCount\n\n";
    
    echo "List of 'Main' Chrome Processes:\n";
    foreach ($main as $m) echo "  $m\n";
    
    echo "\nProcess Tree:\n";
    echo shell_exec('ps auxf | grep -E "node|chrome" | grep -v grep');
    exit;
}

if ($action === 'db') {
    header('Content-Type: text/plain');
    $dbPath = __DIR__ . '/../../db/database.sqlite';
    if (!file_exists($dbPath)) {
        echo "Database NOT found at $dbPath\n";
        exit;
    }
    
    try {
        $pdo = new PDO("sqlite:$dbPath");
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        echo "Database Stats:\n";
        
        // Status counts
        echo "\nPage Status Counts:\n";
        $stmt = $pdo->query("SELECT status, COUNT(*) as c FROM pages GROUP BY status");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo "{$row['status']}: {$row['c']}\n";
        }
        
        // Duplicates
        echo "\nDuplicate URLs (per site):\n";
        $stmt = $pdo->query("SELECT site_id, url, COUNT(*) as c FROM pages GROUP BY site_id, url HAVING c > 1 LIMIT 20");
        $dupes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($dupes)) {
            echo "None found.\n";
        } else {
            foreach ($dupes as $d) {
                echo "Site {$d['site_id']}: {$d['url']} ({$d['c']} copies)\n";
            }
        }
        
        // Settings
        echo "\nActive Sites Frequency:\n";
        $stmt = $pdo->query("SELECT name, frequency FROM sites WHERE enabled = 1");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo "{$row['name']}: {$row['frequency']}\n";
        }

        // Schema for unique constraint
        echo "\nSchema Check (pages table):\n";
        $stmt = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='pages'");
        echo $stmt->fetchColumn() . "\n";
        
    } catch (Exception $e) {
        echo "DB Error: " . $e->getMessage();
    }
    exit;
}

if ($action === 'clear') {
    // Optional: Wipes all logs to start fresh
    $scanned = scandir($logDir);
    foreach ($scanned as $f) {
        if (strpos($f, '.log') !== false) {
            file_put_contents("$logDir/$f", "");
        }
    }
    echo json_encode(['success' => true, 'message' => 'Logs cleared']);
    exit;
}

echo json_encode(['error' => 'Invalid action']);
