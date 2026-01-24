<?php
$path = 'C:\Users\Andrew\Documents\github\accessibility-analyser\db\database.sqlite';
echo "Checking $path\n";
if (!file_exists($path)) die("File not found\n");
echo "Size: " . filesize($path) . "\n";

try {
    $db = new PDO('sqlite:' . $path);
    echo "Querying sites columns (PRAGMA table_info)...\n";
    $stm = $db->query("PRAGMA table_info(sites)");
    $cols = $stm->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        echo " - " . $c['name'] . " (" . $c['type'] . ")\n";
    }
} catch (Exception $e) {
    echo "Error querying schema: " . $e->getMessage() . "\n";
}
