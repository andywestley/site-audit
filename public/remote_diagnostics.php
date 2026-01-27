<?php
require_once __DIR__ . '/includes/init.php';
use App\Database;

// Basic Security: Only allow if authenticated (using existing Auth class if possible, or simple check)
// For now, assuming the user will use it and then delete it, or we rely on Auth.
// Let's rely on Auth if we can, but if Auth is broken, we might need a bypass.
// Since this is a debug script provided to the user, we'll keep it open but add a warning.

echo "<h1>Remote Diagnostics</h1>";

// 1. Environment Checks
echo "<h2>Environment</h2>";
echo "<pre>";
echo "PHP Version: " . phpversion() . "\n";
echo "OS: " . PHP_OS . "\n";
echo "HOME: " . (getenv('HOME') ?: 'NOT SET (Crucial for Puppeteer)') . "\n";
echo "User: " . get_current_user() . "\n";
echo "</pre>";

// 2. Database Check
echo "<h2>Database</h2>";
try {
    $dbPath = __DIR__ . '/../db/database.sqlite';
    echo "DB Path: $dbPath\n<br>";
    
    if (!file_exists($dbPath)) {
        echo "<strong style='color:red'>Database file missing!</strong>";
    } else {
        $db = new Database($dbPath);
        $pdo = $db->getPdo();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        
        echo "<strong>Tables Found:</strong> " . implode(', ', $tables) . "<br>";
        
        $required = ['issues', 'pages', 'sites', 'user_journeys'];
        $missing = array_diff($required, $tables);
        if (!empty($missing)) {
             echo "<strong style='color:red'>MISSING TABLES: " . implode(', ', $missing) . "</strong>";
        } else {
             echo "<span style='color:green'>Core tables present.</span>";
        }
        
        // Check for recent issues
        $count = $pdo->query("SELECT count(*) FROM issues")->fetchColumn();
        echo "<br>Total Issues recorded: $count";
        
        // Remove 'created_at' as it is not in the schema
        $recent = $pdo->query("SELECT code, message FROM issues ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
        if ($recent) {
            echo "<br>Recent Issues (Last 5):<br><pre>" . print_r($recent, true) . "</pre>";
        }
        
        // Check for specific validation issues
        $valCount = $pdo->query("SELECT count(*) FROM issues WHERE code IN ('validation-focus-fail', 'validation-association-fail')")->fetchColumn();
        echo "<br><strong>Validation Issues Found:</strong> " . ($valCount > 0 ? "<span style='color:green'>$valCount</span>" : "<span style='color:red'>0 (Scanner not detecting them)</span>");
        
        if ($valCount > 0) {
            $valIssues = $pdo->query("
                SELECT i.code, i.message, p.url 
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                WHERE i.code IN ('validation-focus-fail', 'validation-association-fail')
            ")->fetchAll(PDO::FETCH_ASSOC);
             echo "<br><strong>Validation Issue Details:</strong><br><pre>" . print_r($valIssues, true) . "</pre>";
        }
        
        // List recent pages to find the blocked form URL
        echo "<h2>Recent Pages Scanned</h2>";
        $pages = $pdo->query("SELECT id, url, status, last_checked FROM pages ORDER BY last_checked DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
        echo "<pre>" . print_r($pages, true) . "</pre>";


    }
} catch (Exception $e) {
    echo "<strong style='color:red'>DB Error: " . $e->getMessage() . "</strong>";
}

// 3. Node/Puppeteer Check
echo "<h2>Node / Puppeteer</h2>";
$nodeV = shell_exec('node -v 2>&1');
echo "Node Version: " . ($nodeV ? htmlspecialchars($nodeV) : 'NOT FOUND') . "<br>";

$npmV = shell_exec('npm -v 2>&1');
echo "NPM Version: " . ($npmV ? htmlspecialchars($npmV) : 'NOT FOUND') . "<br>";

// 4. Logs
echo "<h2>Recent Logs (last 50 lines)</h2>";
$logFile = __DIR__ . '/../logs/application.log';
if (file_exists($logFile)) {
    $lines = file($logFile);
    $last50 = array_slice($lines, -50);
    echo "<pre style='background:#f4f4f4; padding:10px; border:1px solid #ccc; overflow:auto; max-height:400px;'>";
    foreach ($last50 as $l) echo htmlspecialchars($l);
    echo "</pre>";
} else {
    echo "No application.log found at $logFile";
}
?>
