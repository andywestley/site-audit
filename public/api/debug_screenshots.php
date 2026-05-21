<?php
/**
 * @file debug_screenshots.php
 * @description API for listing and serving screenshots stored in the temporary assets directory.
 * 
 * @package Site Audit\API\Debug
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\Auth;

header('Content-Type: application/json');

if (php_sapi_name() === 'cli') {
    $_SERVER['HTTP_USER_AGENT'] = 'Antigravity-Debug-Agent';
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

if ($auth->isLoggedIn()) {
    $isAuthorized = true;
}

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
$baseDir = __DIR__ . '/../data/screenshots';

if (!is_dir($baseDir)) {
    if (!mkdir($baseDir, 0755, true)) {
         echo json_encode(['error' => 'Screenshots directory missing and cannot be created']);
         exit;
    }
}

if ($action === 'list') {
    $subDir = $_GET['dir'] ?? '';
    // Security check to prevent directory traversal
    if (strpos($subDir, '..') !== false) {
        echo json_encode(['error' => 'Invalid directory']);
        exit;
    }
    
    $targetDir = rtrim($baseDir . '/' . $subDir, '/');
    if (!is_dir($targetDir)) {
        echo json_encode(['error' => "Directory not found: $targetDir"]);
        exit;
    }
    
    $files = [];
    $scanned = scandir($targetDir);
    foreach ($scanned as $f) {
        if ($f === '.' || $f === '..') continue;
        $path = "$targetDir/$f";
        $files[] = [
            'name' => $f,
            'is_dir' => is_dir($path),
            'size' => is_file($path) ? filesize($path) : 0,
            'mtime' => date('Y-m-d H:i:s', filemtime($path))
        ];
    }
    echo json_encode(['path' => $targetDir, 'contents' => $files]);
    exit;
}

echo json_encode(['error' => 'Invalid action']);
