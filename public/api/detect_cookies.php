<?php
/**
 * @file detect_cookies.php
 * @description API endpoint for ad-hoc cookie consent platform detection. Orchestrates the worker/cli_detect_cookies.js script.
 * 
 * @package Site Audit\API
 * @author  Site Audit
 */
// API: Ad-hoc Cookie Detection
// Wrapper for worker/cli_detect_cookies.js

require_once __DIR__ . '/../includes/init.php';

// Register Shutdown Handler (matches queue_scan.php pattern)
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_CORE_ERROR || $error['type'] === E_COMPILE_ERROR)) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json');
        }
        // Force JSON response
        echo json_encode(['error' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}"]);
        exit;
    }
});

header('Content-Type: application/json'); // Ensure JSON header early
// Instantiate Database (init.php autoloads, but does not connect)
use App\Database;
try {
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $pdo = $db->getPdo();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}

// Check Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// Get input
$url = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $url = $input['url'] ?? '';
} else {
    $url = $_GET['url'] ?? '';
}

if (empty($url)) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing URL']);
    exit;
}

// Validate URL
if (!filter_var($url, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid URL']);
    exit;
}

// Ensure Node is available
// Ensure Node is available
$nodeBinary = 'node'; // Default

// 1. Try Configured Path from DB
// 1. Try Configured Path from DB
$configuredPath = false;
try {
    $stmt = $pdo->prepare("SELECT value FROM settings WHERE `key` = 'node_binary_path'");
    $stmt->execute();
    $configuredPath = $stmt->fetchColumn();
} catch (Exception $e) {}

if (!empty($configuredPath)) {
    // TRUST THE USER CONFIGURATION.
    // Do not check file_exists() or is_executable() as this triggers open_basedir restrictions.
    $nodeBinary = $configuredPath;
} else {
    // 2. Try to find absolute path if 'node' is not in PATH (and not configured)
    if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
        $detectedNode = shell_exec('which node');
        if ($detectedNode) {
            $nodeBinary = trim($detectedNode);
        } else {
             // Fallbacks for common Linux paths (including Plesk paths)
            $commonPaths = [
                '/usr/bin/node', 
                '/usr/local/bin/node', 
                '/bin/node', 
                '/snap/bin/node', 
                '/usr/sbin/node', 
                '/opt/plesk/node/24/bin/node',
                '/opt/plesk/node/22/bin/node',
                '/opt/plesk/node/20/bin/node',
                '/opt/plesk/node/18/bin/node',
                '/opt/plesk/node/16/bin/node'
            ];
            
            foreach ($commonPaths as $path) {
                // To bypass open_basedir restrictions on file_exists, we try to execute it.
                // If it returns a version (exit code 0), it's usable.
                $output = [];
                $returnVar = -1;
                @exec("$path -v 2>/dev/null", $output, $returnVar); // Suppress errors
                
                if ($returnVar === 0) {
                    $nodeBinary = $path;
                    break;
                }
            }
        }
    }
}

$workerScript = realpath(__DIR__ . '/../../worker/cli_detect_cookies.js');

if (!$workerScript || !file_exists($workerScript)) {
    http_response_code(500);
    echo json_encode(['error' => 'Worker script not found']);
    exit;
}

// Setup Command
// Ensure URL is safely escaped for shell
$escapedUrl = escapeshellarg($url);
$cmd = "$nodeBinary \"$workerScript\" $escapedUrl 2>&1";

debugLog("Running Detect Cookie CMD: $cmd");

// Execute
$output = [];
$returnVar = 0;
exec($cmd, $output, $returnVar);

$fullOutput = implode("\n", $output);
debugLog("Detect Cookie Output (Exit Code $returnVar): " . substr($fullOutput, 0, 500));

// Check for execution failure
if ($returnVar !== 0) {
    $errMsg = "Cookie Detection Failed (Exit Code $returnVar)";
    debugLog($errMsg);
    
    http_response_code(500);
    echo json_encode([
        'error' => $errMsg,
        'details' => $fullOutput ?: 'Unknown error (check logs)',
        'cmd' => $cmd
    ]);
    exit;
}

// Attempt to find JSON in output (Node might output other logs)
// We look for the last line that looks like JSON
$jsonResult = null;
foreach (array_reverse($output) as $line) {
    // Basic check for JSON object start/end
    if (strpos(trim($line), '{') === 0) {
        $decoded = json_decode($line, true);
        if (json_last_error() === JSON_ERROR_NONE && (isset($decoded['success']) || isset($decoded['error']))) {
            $jsonResult = $decoded;
            break;
        }
    }
}

if ($jsonResult) {
    echo json_encode($jsonResult);
} else {
    // Fallback error
    $errMsg = "Internal Server Error: No valid JSON from script.";
    debugLog($errMsg);
    
    http_response_code(500);
    echo json_encode([
        'error' => $errMsg,
        'details' => 'Raw output logged to application.log',
        'raw_output' => $fullOutput, // Keep for frontend debug if needed
        'cmd' => $cmd
    ]);
}
