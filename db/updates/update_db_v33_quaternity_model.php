<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v33: Quaternity Model & Multi-Worker...\n";

try {
    $pdo->beginTransaction();

    // 1. Add Columns to pages table
    $columns = [
        'worker_id' => 'TEXT',
        'lighthouse_perf' => 'INTEGER',
        'lighthouse_seo' => 'INTEGER',
        'lighthouse_bp' => 'INTEGER'
    ];

    foreach ($columns as $name => $type) {
        try {
            $pdo->exec("ALTER TABLE pages ADD COLUMN $name $type");
            echo "Added '$name' column to 'pages'.\n";
        } catch (Exception $e) {
            echo "Column '$name' likely exists or error: " . $e->getMessage() . "\n";
        }
    }

    // 2. Add Settings
    $settings = [
        'include_best_practices' => '1',
        'worker_limit' => '10'
    ];

    foreach ($settings as $key => $val) {
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
        $stmt->execute([$key, $val]);
        echo "Ensured setting '$key' exists.\n";
    }

    $pdo->commit();
    echo "Migration v33 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
