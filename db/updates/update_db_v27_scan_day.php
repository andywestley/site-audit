<?php
// Update DB v27: Add scan_day column to sites table

echo "Starting Update v27: Add 'scan_day' column...\n";

// $pdo is available from migrate.php include scope
// Check if column exists
$columns = $pdo->query("PRAGMA table_info(sites)")->fetchAll(PDO::FETCH_ASSOC);
$hasScanDay = false;
foreach ($columns as $col) {
    if ($col['name'] === 'scan_day') {
        $hasScanDay = true;
        break;
    }
}

if (!$hasScanDay) {
    echo "Adding 'scan_day' column to 'sites' table...\n";
    $pdo->exec("ALTER TABLE sites ADD COLUMN scan_day INTEGER DEFAULT 1");
    echo "SUCCESS: Column added.\n";
} else {
    echo "SKIPPED: Column already exists.\n";
}

echo "Update v27 Complete.\n";
