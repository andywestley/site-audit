<?php
require_once __DIR__ . '/../src/Database.php';

$db = new App\Database(__DIR__ . '/../db/database.sqlite');
$stmt = $db->getPdo()->query("SELECT id, code, selector, context FROM issues LIMIT 30");
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($issues as $issue) {
    echo "ID: {$issue['id']} | Code: {$issue['code']} | Selector: {$issue['selector']}\n";
    echo "Context: " . substr($issue['context'], 0, 100) . "\n";
    echo "----------------------------------------\n";
}
