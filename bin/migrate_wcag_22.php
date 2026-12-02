<?php
/**
 * @file migrate_wcag_22.php
 * @description Migration script to unify WCAG 2.0/2.1 tags into WCAG 2.2.
 * This script updates the 'issues' table 'wcag_criteria' column and the 'wcag_definitions' table.
 */

require_once __DIR__ . '/../public/includes/init.php';
require_once __DIR__ . '/../src/Database.php';

$dbFile = __DIR__ . '/../db/database.sqlite';
if (!file_exists($dbFile)) {
    die("Database not found: $dbFile\n");
}

$db = new \App\Database($dbFile);
$pdo = $db->getPdo();

echo "Starting WCAG 2.2 Migration...\n";

try {
    $pdo->beginTransaction();

    // 1. Update wcag_definitions table IDs
    echo "Updating wcag_definitions IDs...\n";
    $defsToUpdate = [
        'wcag2a' => 'wcag22a',
        'wcag2aa' => 'wcag22aa',
        'wcag2aaa' => 'wcag22aaa'
    ];
    
    foreach ($defsToUpdate as $oldId => $newId) {
        $stmt = $pdo->prepare("UPDATE wcag_definitions SET id = ? WHERE id = ?");
        $stmt->execute([$newId, $oldId]);
        echo "  - Renamed definition ID: $oldId -> $newId\n";
    }

    // 2. Update issues table wcag_criteria tags
    echo "Migrating issues tags in 'wcag_criteria' column...\n";
    $stmt = $pdo->query("SELECT id, wcag_criteria FROM issues WHERE wcag_criteria LIKE '%wcag2%'");
    $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $updateStmt = $pdo->prepare("UPDATE issues SET wcag_criteria = ? WHERE id = ?");
    $count = 0;

    $map = [
        'wcag2a'  => 'wcag22a',
        'wcag2aa' => 'wcag22aa',
        'wcag2aaa' => 'wcag22aaa',
        'wcag21a' => 'wcag22a',
        'wcag21aa' => 'wcag22aa',
        'wcag21aaa' => 'wcag22aaa'
    ];

    foreach ($issues as $issue) {
        $tags = explode(',', $issue['wcag_criteria'] ?? '');
        $newTags = [];
        $changed = false;

        foreach ($tags as $tag) {
            $tag = trim($tag);
            if (isset($map[$tag])) {
                $newTags[] = $map[$tag];
                $changed = true;
            } else {
                $newTags[] = $tag;
            }
        }

        if ($changed) {
            $newCriteria = implode(',', array_unique($newTags));
            if ($newCriteria !== $issue['wcag_criteria']) {
                $updateStmt->execute([$newCriteria, $issue['id']]);
                $count++;
            }
        }
    }

    echo "Successfully updated $count issues.\n";

    $pdo->commit();
    echo "Migration completed successfully.\n";

} catch (Exception $e) {
    $pdo->rollBack();
    die("Migration failed: " . $e->getMessage() . "\n");
}
