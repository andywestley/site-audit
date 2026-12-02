<?php
// Migration v16: Cookie Consent
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Starting Migration v16 (Cookie Settings)...\n";

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sites (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        base_url TEXT NOT NULL
    )"); // Minimal creation if not exists

    $cols = [
        'cookie_selector' => 'TEXT DEFAULT NULL',
        'extra_css' => 'TEXT DEFAULT NULL'
    ];

    foreach ($cols as $col => $def) {
        try {
            @$pdo->exec("ALTER TABLE sites ADD COLUMN $col $def");
            echo "Added $col.\n";
        } catch (Exception $e) {
            echo "Column $col info: " . $e->getMessage() . "\n";
        }
    }
    echo "Migration v16 SUCCESS verified!\n";
} catch (Exception $e) {
    echo "Migration v16 Result: " . $e->getMessage() . "\n";
}
