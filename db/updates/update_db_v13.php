<?php
// Migration v13: Dynamic columns helper
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

$cols = [
    'statement_contact_email' => 'TEXT',
    'statement_contact_phone' => 'TEXT',
    'statement_response_days' => 'TEXT',
    'statement_feedback_contact' => 'TEXT',
    'statement_fix_date' => 'TEXT'
];

foreach ($cols as $col => $type) {
    try {
        @$pdo->exec("ALTER TABLE sites ADD COLUMN $col $type DEFAULT ''");
        echo "Added column $col.\n";
    } catch (Exception $e) {
        echo "Column $col info: " . $e->getMessage() . "\n";
    }
}

echo "Migration v13 complete.\n";
