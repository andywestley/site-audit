<?php
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';

use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
// $db->query returns a statement
$stmt = $db->query("SELECT * FROM issues WHERE code = 'color-contrast' LIMIT 1");
$issue = $stmt->fetch(PDO::FETCH_ASSOC);

if ($issue) {
    echo "Found Contrast Issue:\n";
    print_r($issue);
} else {
    echo "No exact 'color-contrast' found. Searching for %color%...\n";
    $stmt = $db->query("SELECT * FROM issues WHERE code LIKE '%color%' LIMIT 1");
    $issue = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($issue) {
        print_r($issue);
    } else {
        echo "No color issues found. Sample Random Issue:\n";
        $stmt = $db->query("SELECT * FROM issues LIMIT 1");
        print_r($stmt->fetch(PDO::FETCH_ASSOC));
    }
}
