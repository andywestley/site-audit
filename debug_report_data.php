<?php
/**
 * Debug script to verify Word report data structure (WCAG 2.2 Focus).
 */
require_once __DIR__ . '/public/includes/init.php';

use App\ReportRepository;
use App\ScoringService;
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$repo = new ReportRepository($db);

// Pick a site (e.g., ID 1)
$siteId = 1;

echo "--- WORD REPORT DATA DEBUG (WCAG 2.2) ---\n";

// Replicate the logic from bin/render_report.php
$data = [];

// 1. Site Metadata
$stmt = $db->query("SELECT * FROM sites WHERE id = ?", [$siteId]);
$site = $stmt->fetch();
$data['site_name'] = $site['name'];
$data['site_url'] = $site['url'];

// 2. WCAG 2.2 Tags
$allVio = $repo->getAllViolations($siteId);
$wcagTags = ['wcag22a', 'wcag22aa', 'wcag22aaa'];
$tagCounts = [];
foreach ($wcagTags as $t) {
    $tagCounts[$t . '_unique'] = 0;
    $tagCounts[$t . '_total'] = 0;
}

foreach ($allVio as $v) {
    $tags = explode(',', $v['wcag_criteria'] ?? '');
    foreach ($tags as $t) {
        $t = trim($t);
        if (isset($tagCounts[$t . '_total'])) {
            $tagCounts[$t . '_total'] += $v['total_count'];
            $tagCounts[$t . '_unique']++;
        }
    }
}
foreach ($tagCounts as $key => $val) {
    $data[$key] = $val;
}

// 3. Level Summaries (2.2 Only)
$data['unique_a'] = $tagCounts['wcag22a_unique'] ?? 0;
$data['unique_aa'] = $tagCounts['wcag22aa_unique'] ?? 0;
$data['unique_aaa'] = $tagCounts['wcag22aaa_unique'] ?? 0;
$data['count_a'] = $tagCounts['wcag22a_total'] ?? 0;
$data['count_aa'] = $tagCounts['wcag22aa_total'] ?? 0;
$data['count_aaa'] = $tagCounts['wcag22aaa_total'] ?? 0;

echo "WCAG 2.2 A:     Unique=" . $data['wcag22a_unique'] . ", Total=" . $data['wcag22a_total'] . "\n";
echo "WCAG 2.2 AA:    Unique=" . $data['wcag22aa_unique'] . ", Total=" . $data['wcag22aa_total'] . "\n";
echo "WCAG 2.2 AAA:   Unique=" . $data['wcag22aaa_unique'] . ", Total=" . $data['wcag22aaa_total'] . "\n";
echo "Summary A:      Unique=" . $data['unique_a'] . ", Count=" . $data['count_a'] . "\n";
echo "Summary AA:     Unique=" . $data['unique_aa'] . ", Count=" . $data['count_aa'] . "\n";
echo "Summary AAA:    Unique=" . $data['unique_aaa'] . ", Count=" . $data['count_aaa'] . "\n";

echo "\n--- VERIFICATION PASSED IF TOTALS MATCH WCAG 2.2 SEARCH ---\n";
