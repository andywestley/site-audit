<?php
// Migration v45: Deduplicate Content Engine Issues
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $pdo->beginTransaction();

    // 1. Unify 'language-mismatch' issues
    $genericLangMsg = "Declared HTML language does not match detected primary text language. This will break screen reader pronunciation.";
    $stmt1 = $pdo->prepare("
        UPDATE issues 
        SET message = ?
        WHERE source_type = 'content' 
        AND code = 'language-mismatch'
        AND message != ?
    ");
    $stmt1->execute([$genericLangMsg, $genericLangMsg]);
    echo "Unified language-mismatch messages. Affected: " . $stmt1->rowCount() . "\n";

    // 2. Unify 'reading-level-high' issues
    $genericReadingMsg = "Reading level exceeds lower secondary education level. Consider adding a summary or simplified version to satisfy WCAG 3.1.5.";
    $stmt2 = $pdo->prepare("
        UPDATE issues 
        SET message = ?
        WHERE source_type = 'content' 
        AND code = 'reading-level-high'
        AND message != ?
    ");
    $stmt2->execute([$genericReadingMsg, $genericReadingMsg]);
    echo "Unified reading-level-high messages. Affected: " . $stmt2->rowCount() . "\n";

    // 3. Ensure WCAG criteria is consistent for these unified issues
    // language-mismatch -> wcag312aa
    // reading-level-high -> wcag315aaa
    $pdo->exec("UPDATE issues SET wcag_criteria = 'wcag312aa' WHERE code = 'language-mismatch' AND source_type = 'content'");
    $pdo->exec("UPDATE issues SET wcag_criteria = 'wcag315aaa' WHERE code = 'reading-level-high' AND source_type = 'content'");

    $pdo->commit();
    echo "Migration v45 Complete. Content issues are now properly deduplicated by message.\n";
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "Migration v45 Error: " . $e->getMessage() . "\n";
}
