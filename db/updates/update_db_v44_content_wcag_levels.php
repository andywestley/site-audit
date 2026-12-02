<?php
// Migration v44: Assign Level Suffixes to Content Engine Issues
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $updates = [
        ['from' => 'wcag312', 'to' => 'wcag312aa'],
        ['from' => 'wcag313', 'to' => 'wcag313aaa'],
        ['from' => 'wcag315', 'to' => 'wcag315aaa']
    ];

    $pdo->beginTransaction();

    foreach ($updates as $u) {
        $stmt = $pdo->prepare("UPDATE issues SET wcag_criteria = REPLACE(wcag_criteria, ?, ?) WHERE source_type = 'content' AND wcag_criteria LIKE ?");
        $stmt->execute([$u['from'], $u['to'], "%{$u['from']}%"]);
        echo "Updated '{$u['from']}' to '{$u['to']}' for content issues. Affected: " . $stmt->rowCount() . "\n";
    }

    $pdo->commit();
    echo "Migration v44 Complete.\n";
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "Migration v44 Error: " . $e->getMessage() . "\n";
}
