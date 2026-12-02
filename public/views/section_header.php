<?php
/**
 * Section Header Component.
 *
 * Standardized header branding and navigation for all site sections, 
 * including contextual colors and action buttons.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 * 
 * @var string      $view          (overview, issues, pages, journeys, heuristics, insights)
 * @var array       $site
 * @var string|null $title         (optional override)
 * @var string|null $subtitle      (optional override)
 * @var string|null $btnStyle      (light/dark)
 * @var string|null $rightContent  (HTML for the top right section next to branding)
 */

$engineBranding = [
    'overview' => [
        'bg' => 'bg-purple',
        'text' => 'text-white',
        'icon' => 'bi-speedometer2',
        'label' => 'Overview',
        'desc' => "A high-level summary of your site's accessibility health and progress over time."
    ],
    'pages' => [
        'bg' => 'bg-success',
        'text' => 'text-white',
        'icon' => 'bi-collection',
        'label' => 'Site Catalog',
        'desc' => 'A comprehensive list of all scanned pages and their multi-engine issue breakdown.'
    ],
    'issues' => [
        'bg' => 'bg-orange',
        'text' => 'text-dark',
        'icon' => 'bi-exclamation-triangle',
        'label' => 'Issues',
        'desc' => 'Detailed breakdown of accessibility failures grouped by WCAG criteria.'
    ],
    'journeys' => [
        'bg' => 'bg-teal',
        'text' => 'text-white',
        'icon' => 'bi-diagram-3-fill',
        'label' => 'Journey accessibility',
        'desc' => 'Interactive flow analysis ensuring complex user tasks remain accessible.'
    ],
    'heuristics' => [
        'bg' => 'bg-warning',
        'text' => 'text-dark',
        'icon' => 'bi-robot',
        'label' => 'Heuristic accessibility',
        'desc' => 'Advanced interaction testing that identifies user experience friction and pattern failures.'
    ],
    'insights' => [
        'bg' => 'bg-dark',
        'text' => 'text-white',
        'icon' => 'bi-lightbulb',
        'label' => 'Lighthouse insights',
        'desc' => 'Optimisation, SEO, and performance audits that improve overall interaction hygiene.'
    ],
    'metadata' => [
        'bg' => 'bg-indigo',
        'text' => 'text-white',
        'icon' => 'bi-share',
        'label' => 'Metadata and social insights',
        'desc' => 'Analysis of Open Graph, Twitter cards, and semantic metadata for search and social sharing.'
    ],
    'content' => [
        'bg' => 'bg-purple',
        'text' => 'text-white',
        'icon' => 'bi-file-text',
        'label' => 'Content insights',
        'desc' => 'NLP-driven analysis of readability, sentiment, and language complexity across your site.'
    ],
    'static' => [
        'bg' => 'bg-danger',
        'text' => 'text-white',
        'icon' => 'bi-lightning-fill',
        'label' => 'Static accessibility',
        'desc' => 'Automated compliance scanning against static WCAG rules and accessibility best practices.'
    ],
    'settings' => [
        'bg' => 'bg-secondary',
        'text' => 'text-white',
        'icon' => 'bi-gear',
        'label' => 'Site Settings',
        'desc' => 'Configure site-wide parameters, compliance targets, and scan scheduling.'
    ],
    'values' => [
        'bg' => 'bg-pink',
        'text' => 'text-white',
        'icon' => 'bi-heart-fill',
        'label' => 'Brand Values',
        'desc' => 'NLP-driven analysis of how well your content aligns with defined brand values and personality.'
    ],
    'neurodivergence' => [
        'bg' => 'bg-info',
        'text' => 'text-dark',
        'icon' => 'bi-puzzle-fill',
        'label' => 'Neurodivergent accessibility',
        'desc' => 'Scans for obstacles that impact users with cognitive, sensory, reading, and learning impairments (e.g. dyslexia, ADHD, autism).'
    ],
    'coga' => [
        'bg' => 'bg-purple',
        'text' => 'text-white',
        'icon' => 'bi-brain',
        'label' => 'Cognitive accessibility (COGA)',
        'desc' => 'NLP-driven analysis of readability, sentence structure, and cognitive clarity across your site.'
    ]
];

$b = $engineBranding[$view] ?? $engineBranding['overview'];
$headerTitle = $title ?? $b['label'];
$headerDesc = $subtitle ?? $b['desc'];
$headerBtnStyle = $btnStyle ?? ($b['text'] === 'text-white' ? 'light' : 'dark');

// Ensure site_id is available for site_header_buttons.php
$site_id = (int)$site['id'];

$pageScanInfoHtml = '';
if (isset($page) && (!isset($isJourney) || !$isJourney)) {
    $lastScannedHtml = !empty($page['last_checked']) 
        ? '<span class="utc-time" data-format="friendly" data-utc="' . htmlspecialchars($page['last_checked']) . '">' . htmlspecialchars(date('M d, Y H:i', strtotime($page['last_checked']))) . '</span>' 
        : 'Never';
    
    // Check if queued
    $isQueued = false;
    $estTimeStr = '';
    $globalIndex = 0;
    
    if (in_array($page['status'] ?? '', ['queued', 'new'])) {
        $isQueued = true;
        // Count how many pages are ahead in the queue
        $queuedIdsStmt = $db->getPdo()->query("SELECT id FROM pages WHERE status IN ('queued', 'new') ORDER BY priority DESC, last_checked ASC, id ASC");
        $queuedIds = $queuedIdsStmt->fetchAll(PDO::FETCH_COLUMN);
        $queueIndex = array_search($page['id'], $queuedIds);
        
        if ($queueIndex !== false) {
            $globalIndex = $queueIndex + 1;
            
            // Get average duration of successful scans
            $avgDurationStmt = $db->getPdo()->query("SELECT AVG(duration_ms) FROM scan_history WHERE success = 1 AND duration_ms > 0");
            $avgDurationMs = $avgDurationStmt->fetchColumn() ?: 30000; // default 30s
            
            // Get active workers count
            $thresholdTime = date('Y-m-d H:i:s', strtotime('-30 seconds'));
            $workersStmt = $db->getPdo()->prepare("SELECT COUNT(*) FROM workers WHERE role = 'scanner' AND last_heartbeat >= ?");
            $workersStmt->execute([$thresholdTime]);
            $activeWorkersCount = $workersStmt->fetchColumn() ?: 0;
            
            if ($activeWorkersCount > 0) {
                $msFromNow = ($globalIndex / $activeWorkersCount) * $avgDurationMs;
                $secondsFromNow = ceil($msFromNow / 1000);
                
                if ($secondsFromNow < 60) {
                    $estTimeStr = "Ready in ~{$secondsFromNow}s";
                } else {
                    $mins = ceil($secondsFromNow / 60);
                    $estTimeStr = "Ready in ~{$mins} min" . ($mins !== 1 ? 's' : '');
                }
            } else {
                $estTimeStr = "Paused (No workers active)";
            }
        } else {
            $estTimeStr = "Estimating...";
        }
    }
    
    // Build the status block HTML
    $pageScanInfoHtml = '<div class="mt-2 extra-small opacity-90 d-flex flex-wrap gap-2 align-items-center" id="page-scan-badge-container">';
    $pageScanInfoHtml .= '<span class="badge bg-white bg-opacity-25 text-white fw-normal">';
    $pageScanInfoHtml .= '<i class="bi bi-clock-history me-1"></i>Last Scanned: ' . $lastScannedHtml;
    $pageScanInfoHtml .= '</span>';
    
    if ($isQueued) {
        $pageScanInfoHtml .= '<span class="badge bg-warning text-dark fw-bold" id="page-queue-badge" title="Position: ' . $globalIndex . ' in queue">';
        $pageScanInfoHtml .= '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" style="width: 0.7rem; height: 0.7rem;"></span>';
        $pageScanInfoHtml .= 'Queued (' . htmlspecialchars($estTimeStr) . ')';
        $pageScanInfoHtml .= '</span>';
    }
    $pageScanInfoHtml .= '</div>';
}
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm <?= $b['bg'] ?> <?= $b['text'] ?>">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-3">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3 flex-shrink-0">
                            <i class="bi <?= $b['icon'] ?> fs-3"></i>
                        </div>
                        <div>
                            <h1 class="h3 mb-0"><?= htmlspecialchars($site['name'] ?? 'Site') ?></h1>
                            <div class="small opacity-75 mb-1"><?= htmlspecialchars(getDisplayHostname($site['base_url'] ?? '')) ?></div>
                            <span class="badge bg-white bg-opacity-25 fw-normal <?= $b['text'] ?>">
                                Target: WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?>
                            </span>
                            <?= $pageScanInfoHtml ?>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <?php if (isset($rightContent)): ?>
                            <?= $rightContent ?>
                        <?php else: ?>
                            <?php 
                            $btnStyle = $headerBtnStyle;
                            require __DIR__ . '/../includes/site_header_buttons.php'; 
                            ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-end gap-3 mt-3">
                    <div>
                        <h2 class="h5 mb-1"><?= htmlspecialchars($headerTitle) ?></h2>
                        <p class="mb-0 opacity-75"><?= htmlspecialchars($headerDesc) ?></p>
                    </div>
                    <?php if (isset($bottomContent)): ?>
                        <div class="ms-0 ms-md-3">
                            <?= $bottomContent ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
