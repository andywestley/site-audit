<?php
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\Auth;

header('Content-Type: application/json');

if (php_sapi_name() === 'cli') {
    $_SERVER['HTTP_USER_AGENT'] = 'Antigravity-Debug-Agent';
    
    // Parse CLI arguments into $_GET
    // argv[0] is script name
    for ($i = 1; $i < count($argv); $i++) {
        $arg = $argv[$i];
        if (strpos($arg, '=') !== false) {
            list($key, $value) = explode('=', $arg, 2);
            $_GET[$key] = $value;
        }
    }

    // Default action for CLI if not provided
    if (!isset($_GET['action']) && !isset($_POST['action'])) {
        $_GET['action'] = 'schema';
        $_GET['table'] = 'user_journeys';
    }
}

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$auth = new Auth($db);

// This will trigger the bypass if User-Agent is 'Antigravity-Debug-Agent'
$auth->requireLogin();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    $pdo = $db->getPdo();
    $data = null;
    $message = 'Success';

    switch ($action) {
        case 'tables':
            $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name");
            $data = $stmt->fetchAll(PDO::FETCH_COLUMN);
            break;

        case 'schema':
            $table = $_GET['table'] ?? $_POST['table'] ?? '';
            if (!$table) throw new Exception("Table name required");
            // Sanitize table name somewhat, though strictly we trust the auth bypass
            $stmt = $pdo->prepare("PRAGMA table_info($table)"); 
            // Note: PRAGMA table_info doesn't support binding in older SQLite, handled carefully or assumed valid if auth passed.
            // Better to validate table existence first if strict.
            // For debug tool, we'll try direct execution but let's be safe against injection if possible or just rely on the tool nature.
            // SQLite PRAGMA usually needs direct string interpolation.
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) throw new Exception("Invalid table name format");
            
            $result = $pdo->query("PRAGMA table_info($table)");
            $data = $result->fetchAll(PDO::FETCH_ASSOC);
            break;

        case 'query':
            $sql = $_POST['sql'] ?? $_GET['sql'] ?? '';
            if (!$sql) throw new Exception("SQL required");

            // Check if it's a SELECT
            if (stripos(trim($sql), 'SELECT') === 0 || stripos(trim($sql), 'PRAGMA') === 0) {
                $stmt = $pdo->query($sql);
                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $message = "Fetched " . count($data) . " rows.";
            } else {
                // Modification query
                $affected = $pdo->exec($sql);
                $data = ['affected_rows' => $affected];
                $message = "Query executed. Affected rows: $affected";
            }
        case 'db_info':
            $dbFile = __DIR__ . '/../../db/database.sqlite';
            $data = [
                'path' => realpath($dbFile),
                'size' => file_exists($dbFile) ? filesize($dbFile) : 0,
                'permissions' => substr(sprintf('%o', fileperms($dbFile)), -4),
            ];
            break;

        case 'debug_focus_issue':
            $stmt = $pdo->query("SELECT id, page_id, context FROM issues WHERE code = 'focus-occlusion' ORDER BY id DESC LIMIT 5");
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($data as &$row) {
                 $parts = explode('|||', $row['context']);
                 $row['has_payload'] = isset($parts[1]);
                 if (isset($parts[1])) {
                     $row['payload_preview'] = $parts[1];
                     $row['json_valid'] = (json_decode($parts[1]) !== null);
                 }
            }
            break;

        default:
            throw new Exception("Invalid action: $action");
    }

    echo json_encode(['success' => true, 'message' => $message, 'data' => $data]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
