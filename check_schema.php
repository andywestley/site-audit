<?php
$db = new PDO('sqlite:db/database.sqlite');
$stmt = $db->query("PRAGMA table_info(site_stats_history)");
$cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach($cols as $c) {
    echo $c['name'] . "\n";
}
