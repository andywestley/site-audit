<?php
require_once 'public/includes/init.php';
use App\Database;

try {
    $dbPath = __DIR__ . '/db/database.sqlite';
    echo "Connecting to DB at: $dbPath\n";
    if (!file_exists($dbPath)) {
        echo "ERROR: DB file not found!\n";
        exit(1);
    }
    
    $db = new Database($dbPath);
    $pdo = $db->getPdo();

    // List tables
    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
    echo "Tables found: " . implode(', ', $tables) . "\n";

    echo "Checking for validation issues...\n";

    // Check for the specific codes we added in scanner.js
    $codes = ['validation-focus-fail', 'validation-association-fail', 'focus-reset'];
    $placeholders = implode(',', array_fill(0, count($codes), '?'));

    $stmt = $pdo->prepare("SELECT id, page_id, code, wcag_criteria, message, context, created_at FROM issues WHERE code IN ($placeholders) ORDER BY id DESC LIMIT 10");
    $stmt->execute($codes);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        echo "No validation issues found in the database.\n";
    } else {
        foreach ($rows as $r) {
            echo "[ID: {$r['id']}] Code: {$r['code']}\n";
            echo "  Tags: {$r['wcag_criteria']}\n";
            echo "  Msg:  {$r['message']}\n";
            echo "  Ctx:  " . substr($r['context'], 0, 100) . "...\n";
            echo "------------------------------------------------\n";
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}

// Also just check recent journey issues
echo "\nRecent Journey Issues (Last 10):\n";
$stmt = $pdo->prepare("SELECT i.code, i.wcag_criteria, p.url FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.url LIKE 'JOURNEY:%' ORDER BY i.id DESC LIMIT 10");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    echo "{$r['code']} ({$r['wcag_criteria']}) - {$r['url']}\n";
}
