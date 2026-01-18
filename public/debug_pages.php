<?php
require_once __DIR__ . '/../src/Database.php';

use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

echo "Checking for duplicate pages...\n";
$sql = "SELECT site_id, url, count(*) as c FROM pages GROUP BY site_id, url HAVING c > 1";
$duplicates = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

if (count($duplicates) > 0) {
    echo "FOUND DUPLICATES IN DB:\n";
    print_r($duplicates);
} else {
    echo "No DB duplicates found. Data is clean.\n";
}

echo "\nChecking total pages per site:\n";
$counts = $pdo->query("SELECT site_id, count(*) as total FROM pages GROUP BY site_id")->fetchAll(PDO::FETCH_ASSOC);
print_r($counts);
