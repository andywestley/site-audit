<?php
// Update DB v32: Add Cookie Detection Columns
// Adds 'detected_cookie_platform' and 'detected_cookie_selector' to 'sites' table

$dbFile = __DIR__ . '/../database.sqlite';
$pdo = new PDO("sqlite:$dbFile");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Checking for 'detected_cookie_platform' column in 'sites' table...\n";

try {
    $cols = $pdo->query("PRAGMA table_info(sites)")->fetchAll(PDO::FETCH_ASSOC);
    $hasPlatform = false;
    $hasSelector = false;

    foreach ($cols as $col) {
        if ($col['name'] === 'detected_cookie_platform') $hasPlatform = true;
        if ($col['name'] === 'detected_cookie_selector') $hasSelector = true;
    }

    if (!$hasPlatform) {
        echo "Adding 'detected_cookie_platform' column...\n";
        $pdo->exec("ALTER TABLE sites ADD COLUMN detected_cookie_platform TEXT DEFAULT NULL");
        echo "Column 'detected_cookie_platform' added.\n";
    } else {
        echo "Column 'detected_cookie_platform' already exists.\n";
    }

    if (!$hasSelector) {
        echo "Adding 'detected_cookie_selector' column...\n";
        $pdo->exec("ALTER TABLE sites ADD COLUMN detected_cookie_selector TEXT DEFAULT NULL");
        echo "Column 'detected_cookie_selector' added.\n";
    } else {
        echo "Column 'detected_cookie_selector' already exists.\n";
    }

    echo "Migration v32 complete.\n";

} catch (PDOException $e) {
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
