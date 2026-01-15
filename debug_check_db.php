<?php
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "--- Table Info: scan_history ---\n";
$stmt = $pdo->query("PRAGMA table_info(scan_history)");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($columns as $col) {
    echo $col['name'] . " (" . $col['type'] . ")\n";
}

echo "\n--- Pages Status Distribution ---\n";
$stats = $pdo->query("SELECT status, COUNT(*) as count FROM pages GROUP BY status")->fetchAll(PDO::FETCH_ASSOC);
print_r($stats);

echo "\n--- Last 5 Rows from scan_history ---\n";
$rows = $pdo->query("SELECT id, page_id, success, message, error_count, warning_count, duration_ms FROM scan_history ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
print_r($rows);
