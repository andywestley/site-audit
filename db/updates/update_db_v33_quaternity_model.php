<?php
// Migration v33: Quaternity Model & Multi-Worker
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $cols = [
        'worker_id' => 'TEXT',
        'lighthouse_perf' => 'INTEGER',
        'lighthouse_seo' => 'INTEGER',
        'lighthouse_bp' => 'INTEGER'
    ];
    foreach ($cols as $name => $type) {
        try {
            @$pdo->exec("ALTER TABLE pages ADD COLUMN $name $type");
            echo "Added $name column.\n";
        } catch (Exception $e) {}
    }

    $settings = [
        'include_best_practices' => '1',
        'worker_limit' => '10'
    ];
    foreach ($settings as $key => $val) {
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
        $stmt->execute([$key, $val]);
    }
    echo "Migration v33 Complete.\n";
} catch (Exception $e) {
    echo "Migration v33 Info: " . $e->getMessage() . "\n";
}
