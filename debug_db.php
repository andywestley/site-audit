<?php
$path = 'C:\Users\Andrew\Documents\github\accessibility-analyser\db\database.sqlite';
echo "Checking $path\n";
if (!file_exists($path)) die("File not found\n");
echo "Size: " . filesize($path) . "\n";

try {
    $db = new PDO('sqlite:' . $path);
    echo "Querying sites count...\n";
    $count = $db->query("SELECT count(*) FROM sites")->fetchColumn();
    echo "Sites count: $count\n";
} catch (Exception $e) {
    echo "Error querying sites: " . $e->getMessage() . "\n";
}

try {
    $rows = $db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_ASSOC);
    echo "Tables found:\n";
    foreach ($rows as $r) {
        echo " - " . $r['name'] . "\n";
    }
} catch (Exception $e) {
    echo "Error listing tables: " . $e->getMessage() . "\n";
}
