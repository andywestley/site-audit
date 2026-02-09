<?php
// Migration v26: Normalize WCAG Tags for Scoring Engine
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v26: WCAG Tag Normalization...\n";

$mapping = [
    // Axe-core style codes (as seen in user diagnostics)
    'color-contrast' => 'wcag2aa,wcag143',
    'region' => 'wcag2a,wcag131',
    'color-contrast-enhanced' => 'wcag2aaa,wcag146',
    'landmark-one-main' => 'wcag2a,wcag131',
    'tabindex' => 'wcag2a,wcag211',
    'label' => 'wcag2a,wcag412',
    'frame-title' => 'wcag2a,wcag241',
    'frame-tested' => 'best-practice',
    'image-alt' => 'wcag2a,wcag111',
    'identical-links-same-purpose' => 'wcag2aaa,wcag249',

    // Standard internal codes (normalized)
    'NO_ALT' => 'wcag2a,wcag111',
    'EMPTY_ALT' => 'wcag2a,wcag111',
    'FILENAME_ALT' => 'wcag2a,wcag111',
    'LOW_CONTRAST' => 'wcag2aa,wcag143',
    'EMPTY_LINK' => 'wcag2a,wcag244',
    'POOR_LINK_TEXT' => 'wcag2a,wcag244',
    'URL_LINK_TEXT' => 'wcag2a,wcag244',
    'HEADING_SKIPPED' => 'wcag2a,wcag131',
    'NO_HEADING' => 'wcag2a,wcag131',
    'BP.ARIA.BROKENREF' => 'wcag2a,wcag131',
    'BP.LINK.SUSPICIOUSTEXT' => 'wcag2a,wcag244',
    'BP.NAV.NOSKIPLINK' => 'wcag2a,wcag241',
    'BP.ARIA.REDUNDANTROLE' => 'wcag2a,wcag411'
];

$stringMapping = [
    '1.1.1 Non-text Content' => 'wcag2a,wcag111',
    '1.4.3 Contrast (Minimum)' => 'wcag2aa,wcag143',
    '2.4.4 Link Purpose (In Context)' => 'wcag2a,wcag244',
    '1.3.1 Info and Relationships' => 'wcag2a,wcag131',
    '3.2.4 Consistent Identification' => 'wcag2aa,wcag324',
    '2.4.1 Bypass Blocks' => 'wcag2a,wcag241',
    '4.1.1 Parsing' => 'wcag2a,wcag411'
];

try {
    $pdo->beginTransaction();
    
    $totalAffected = 0;
    
    // 1. Update by Code
    $updateStmt = $pdo->prepare("UPDATE issues SET wcag_criteria = ? WHERE code = ?");
    foreach ($mapping as $code => $tags) {
        $updateStmt->execute([$tags, $code]);
        $totalAffected += $updateStmt->rowCount();
    }
    
    // 2. Update by String Fallback
    $updateStringStmt = $pdo->prepare("UPDATE issues SET wcag_criteria = ? WHERE wcag_criteria = ?");
    foreach ($stringMapping as $str => $tags) {
        $updateStringStmt->execute([$tags, $str]);
        $totalAffected += $updateStringStmt->rowCount();
    }
    
    // 3. Cleanup remaining
    $pdo->exec("UPDATE issues SET wcag_criteria = 'best-practice' WHERE (wcag_criteria IS NULL OR wcag_criteria = '' OR wcag_criteria LIKE '%.%') AND wcag_criteria NOT LIKE 'wcag%'");

    $pdo->commit();
    echo "Migration v26 Complete. Total issues updated: $totalAffected\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
