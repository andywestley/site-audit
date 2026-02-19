<?php
require_once __DIR__ . '/../boot.php';

$view = 'heuristics';
$siteIssues = $repo->getHeuristicViolations($site_id, $wcagFilter);

// Define Heuristic Master List for calculation
$heuristicMaster = [
    'Focus Management' => [
        'focus-order-visual' => ['label' => 'Visual Focus Order', 'desc' => 'Checks for significant upward jumps in focus movement.'],
        'focus-order-tabindex' => ['label' => 'Tabindex Logic', 'desc' => 'Detects illogical or inconsistent use of positive tabindex.'],
        'focus-occlusion' => ['label' => 'Focus Occlusion', 'desc' => 'Checks if the active element is obscured by sticky/fixed overlays.'],
        'focus-invisible' => ['label' => 'Focus Visibility', 'desc' => 'Detects elements that have removed the default focus ring without replacement.'],
        'focus-reset' => ['label' => 'Focus Reset', 'desc' => 'Identifies when focus is unexpectedly reset to the document body.'],
        'keyboard-trap' => ['label' => 'Keyboard Trap', 'desc' => 'Detects cyclical focus loops that prevent navigation.'],
    ],
    'Interaction Integrity' => [
        'ghost-modal' => ['label' => 'Ghost Modals', 'desc' => 'Identifies visual overlays that lack proper dialog roles or modal attributes.'],
        'aria-integrity' => ['label' => 'ARIA State Integrity', 'desc' => 'Checks for mismatches between visual states and ARIA attributes.'],
        'validation-focus-fail' => ['label' => 'Validation Focus', 'desc' => 'Ensures focus moves to error fields after a blocked form submission.'],
        'validation-association-fail' => ['label' => 'Validation Association', 'desc' => 'Checks if focused error fields are properly associated with error messages.'],
        'silent-update' => ['label' => 'Silent Updates', 'desc' => 'Detects dynamic content changes that aren\'t announced via ARIA live regions.'],
        'state-mismatch-ghost' => ['label' => 'Ghost States', 'desc' => 'Detects ARIA state changes that have no corresponding visual feedback.'],
        'state-mismatch-broken' => ['label' => 'Broken Interactions', 'desc' => 'Identifies interactive elements that fail to trigger any response.'],
        'validation-good' => ['label' => 'Positive Validation', 'desc' => 'Correctly moves focus to invalid fields with appropriate error states.'],
    ],
    'Sensory & Visual' => [
        'color-dependency' => ['label' => 'Color Dependency', 'desc' => 'Checks for elements that rely solely on color to convey information.'],
        'visual-only-captcha' => ['label' => 'Visual-Only CAPTCHA', 'desc' => 'Identifies CAPTCHAs that lack accessible alternatives.'],
        'layout-shift' => ['label' => 'Visual Stability (CLS)', 'desc' => 'Detects unexpected layout shifts during interaction.'],
    ],
    'Timing & Motion' => [
        'motion-actuation' => ['label' => 'Motion Actuation', 'desc' => 'Detects reliance on device motion without alternative inputs.'],
        'meta-refresh' => ['label' => 'Meta Refresh', 'desc' => 'Identifies time-based page refreshes that can disrupt users.'],
        'session-timeout' => ['label' => 'Session Timeout', 'desc' => 'Checks for session expiration warnings and extension mechanisms.'],
        'motion-unstoppable' => ['label' => 'Unstoppable Motion', 'desc' => 'Detects continuous animations (e.g. carousels) without a pause mechanism.'],
        'vanishing-content' => ['label' => 'Vanishing Content', 'desc' => 'Detects context changes or content that disappears too quickly.'],
    ]
];

// Calculate Metrics
$totalHeuristics = 0;
foreach ($heuristicMaster as $cat => $items) $totalHeuristics += count($items);

$failedHeuristics = count(array_unique(array_column($siteIssues, 'code')));
$passedHeuristics = $totalHeuristics - $failedHeuristics;
$passRate = $totalHeuristics > 0 ? round(($passedHeuristics / $totalHeuristics) * 100) : 100;

$totalAffectedPages = 0;
$totalInstances = 0;
foreach ($siteIssues as $issue) {
    $totalAffectedPages += $issue['page_count'];
    $totalInstances += $issue['total_count'];
}

$heuristicOverview = [
    'pages_affected' => $totalAffectedPages,
    'total_instances' => $totalInstances,
    'passed_count' => $passedHeuristics,
    'total_count' => $totalHeuristics,
    'pass_rate' => $passRate
];

$hideChart = true; // We'll show it below the table

// Dashboard data (Heuristic)
$currentStats = $heuristicStats;
$score = $heuristicStats['score'];
$scoreLabel = "Interactive Heuristic Analysis";
$scoreTooltip = "heuristicScoreModal";
$snapshot = $heuristicSnapshot;
$ubd = json_decode($snapshot['unique_breakdown'] ?? '{}', true);
$dashUnique = array_sum($ubd);
$dashInstances = $snapshot['total_issues'];
$countValue = $snapshot['total_pages'] ?? 0;
$countLabel = "Total Pages";
$historyData = $repo->getSiteHistory($site_id);

// Chart Data (Heuristic)
$chartLabels = []; $dataTotal = []; $dataSiteWide = []; $dataA = []; $dataAA = []; $dataAAA = [];
$dataBP = []; $data508 = []; $dataReview = []; $dataScore = []; $dataUnique = []; $dataPages = [];
$dataHeuristicPassRate = [];

// Extract all heuristic codes for historical lookup
$heuristicCodes = [];
foreach ($heuristicMaster as $cat => $items) {
    foreach ($items as $code => $info) $heuristicCodes[] = $code;
}
$totalPossibleHeuristics = count($heuristicCodes);

foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues']; 
    $dataPages[] = $h['total_pages'] ?? 0; 
    $dataSiteWide[] = $h['site_wide_issues'] ?? 0;
    
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score']; 
    $c = $histStats['counts'];
    $dataA[] = $c['A']; $dataAA[] = $c['AA']; $dataAAA[] = $c['AAA'];
    $dataBP[] = $c['BP']; $data508[] = $c['508']; $dataReview[] = $c['Review'];
    
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $dataUnique[] = is_array($bd) ? count($bd) : 0;
    
    // Calculate Heuristic Pass Rate for this snapshot
    $failedCount = 0;
    if (is_array($bd)) {
        foreach ($heuristicCodes as $code) {
            if (isset($bd[$code])) $failedCount++;
        }
    }
    $passedCount = $totalPossibleHeuristics - $failedCount;
    $dataHeuristicPassRate[] = $totalPossibleHeuristics > 0 ? round(($passedCount / $totalPossibleHeuristics) * 100) : 100;
}

$chartPageLabel = 'Total Pages';
if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Heuristic Pass Rate %', 'data' => $dataHeuristicPassRate, 'borderColor' => '#0d6efd', 'backgroundColor' => 'rgba(13, 110, 253, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 4, 'pointRadius' => 4, 'fill' => true],
        ['label' => 'Accessibility Score', 'data' => $dataScore, 'borderColor' => '#20c997', 'backgroundColor' => 'rgba(32, 201, 151, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 2, 'pointRadius' => 0, 'pointHoverRadius' => 6],
        ['label' => $chartPageLabel, 'data' => $dataPages, 'borderColor' => '#212529', 'backgroundColor' => '#212529', 'borderWidth' => 2, 'tension' => 0.1, 'yAxisID' => 'y1', 'pointStyle' => 'circle'],
        ['label' => 'Total Issues', 'data' => $dataTotal, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(33, 37, 41, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => false],
        ['label' => 'Level A', 'data' => $dataA, 'borderColor' => '#dc3545', 'tension' => 0.4, 'yAxisID' => 'y'],
        ['label' => 'Level AA', 'data' => $dataAA, 'borderColor' => '#ffc107', 'tension' => 0.4, 'yAxisID' => 'y']
    ];
}


require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../includes/site_header.php';
require __DIR__ . '/../../includes/site_dashboard.php';
?>
<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_heuristics.php'; ?>
</div>

<div class="mb-4">
    <?php 
    $chartTitle = 'Compliance history';
    require __DIR__ . '/../../includes/compliance_history_chart.php'; 
    ?>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

