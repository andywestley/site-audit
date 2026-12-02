<?php
// Migration v19: Add cookie_strategy
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $cols = $pdo->query("PRAGMA table_info(user_journeys)")->fetchAll(PDO::FETCH_ASSOC);
    $hasCol = false;
    foreach ($cols as $c) {
        if ($c['name'] === 'cookie_strategy') {
            $hasCol = true;
            break;
        }
    }

    if (!$hasCol) {
        @$pdo->exec("ALTER TABLE user_journeys ADD COLUMN cookie_strategy TEXT DEFAULT 'default'");
        echo "Column 'cookie_strategy' added to user_journeys.\n";
    } else {
        echo "Column 'cookie_strategy' already exists. Skipping.\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
