<?php
// Migration v26: Normalize WCAG Tags for Scoring Engine
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v26: WCAG Tag Normalization...\n";

$mapping = [
    // Image Accessibility
    'NO_ALT' => 'wcag2a,wcag111',
    'EMPTY_ALT' => 'wcag2a,wcag111',
    'FILENAME_ALT' => 'wcag2a,wcag111',
    
    // Color Contrast
    'LOW_CONTRAST' => 'wcag2aa,wcag143',
    'INVALID_COLOR' => 'best-practice',
    'INVALID_SIZE' => 'best-practice',
    
    // Link Accessibility - Text
    'EMPTY_LINK' => 'wcag2a,wcag244',
    'POOR_LINK_TEXT' => 'wcag2a,wcag244',
    'URL_LINK_TEXT' => 'wcag2a,wcag244',
    
    // Link Accessibility - Quality/Best Practice
    'DEAD' => 'best-practice',
    'SLOW_CONNECTION' => 'best-practice',
    'REDIRECT' => 'best-practice',
    'DOMAIN_OVERLAP' => 'best-practice',
    'BAD_TEXT_LENGTH' => 'best-practice',
    'UNCLEAR_PDF_LINK' => 'wcag2aa,wcag324',
    'UNCLEAR_DOWNLOAD_LINK' => 'wcag2aa,wcag324',
    
    // Heading Structure
    'HEADING_SKIPPED' => 'wcag2a,wcag131',
    'NO_HEADING' => 'wcag2a,wcag131',

    // Best Practices (Custom codes)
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
