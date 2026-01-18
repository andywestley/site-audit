<?php
require_once __DIR__ . '/public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Checking 'pages' table indices...\n";
$stmt = $pdo->query("PRAGMA index_list('pages')");
$indices = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($indices as $idx) {
    echo "Index: " . $idx['name'] . " (Unique: " . $idx['unique'] . ")\n";
    $info = $pdo->query("PRAGMA index_info('" . $idx['name'] . "')");
    $cols = $info->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        echo "  - Column: " . $c['name'] . "\n";
    }
}
echo "\nChecking 'pages' table definition...\n";
$stmt = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='pages'");
echo $stmt->fetchColumn() . "\n";
