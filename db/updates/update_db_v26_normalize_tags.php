<?php
// Migration v26: WCAG Tag Normalization
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Starting Migration v26: WCAG Tag Normalization...\n";

$mapping = [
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

try {
    $pdo->beginTransaction();
    $updateStmt = $pdo->prepare("UPDATE issues SET wcag_criteria = ? WHERE code = ?");
    foreach ($mapping as $code => $tags) {
        $updateStmt->execute([$tags, $code]);
    }
    $pdo->commit();
    echo "Migration v26 Complete.\n";
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration v26 Info: " . $e->getMessage() . "\n";
}
