<?php
require_once 'includes/init.php';

use App\JourneyRepository;
use App\ReportRepository;
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);
$auth->requireLogin();

$pdo = $db->getPdo();
$repo = new JourneyRepository($pdo);

$journeyId = $_GET['id'] ?? null;
$stepIndex = (int)($_GET['step'] ?? 1); // 1-based index

if (!$journeyId) die("Journey ID required");

$journey = $repo->getById($journeyId);
if (!$journey) die("Journey not found");

$site_id = $journey['site_id'];
$steps = json_decode($journey['steps'], true);
$stepCount = is_array($steps) ? count($steps) : 0;

// Validate Step Index
if ($stepIndex < 1) $stepIndex = 1;
if ($stepIndex > $stepCount + 1) $stepIndex = $stepCount + 1; // Allow going to end? Actually step count is usually 0-indexed in array but let's stick to 1-based Loop

// Data Prep
// We need to find the specific issues for this step.
// Logic copied from report:
$stmt = $pdo->prepare("SELECT id, last_checked FROM pages WHERE url = ? AND site_id = ?");
$stmt->execute(["JOURNEY:$journeyId", $site_id]);
$pageRow = $stmt->fetch(PDO::FETCH_ASSOC);

$issues = [];
if ($pageRow) {
    $stmtIssues = $pdo->prepare("SELECT * FROM issues WHERE page_id = ? ORDER BY id ASC");
    $stmtIssues->execute([$pageRow['id']]);
    $issues = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);
}

// Filter issues for THIS step
// Context format: [Step X: ...] where X is 0-indexed usually?
// In report loop: $i starts at 0.
// Let's normalize. Step 1 (Index 1) means Array Index 0?
// Wait, the report loop was: for($i=0; $i <= $stepCount; $i++).
// Step 0 = Initial Load.
// Step 1 = First Interaction.
// So if URL param step=1, does user mean Initial Load (0) or First Interaction (1)?
// UI usually shows "Step 1" as 1-based.
// Let's map URL step=0 to Initial Load. URL step=1 to First Interaction.
// Actually, usually easier if URL step param matches the loop index $i.
// Let's assume input 'step' matches the $i valid range [0 ... stepCount].
$currentStepIdx = isset($_GET['step']) ? (int)$_GET['step'] : 0;
if ($currentStepIdx < 0) $currentStepIdx = 0;
if ($currentStepIdx > $stepCount) $currentStepIdx = $stepCount;

// Filter Issues
$stepIssues = [];
foreach ($issues as $issue) {
    if (preg_match('/^\[Step (\d+)[:\]]/', $issue['context'], $m)) {
        if ((int)$m[1] === $currentStepIdx) {
            $stepIssues[] = $issue;
        }
    } else {
        // Step 0 issues often don't have [Step 0] prefix, they just have normal context?
        // Or if context doesn't match pattern, detailed report put them in Step 0.
        if ($currentStepIdx === 0) {
            $stepIssues[] = $issue;
        }
    }
}

// Calculate URL for THIS step
$stepUrl = $journey['start_url'] ?? '';

// If no start_url in DB, try to find first navigate step
if (empty($stepUrl) && is_array($steps)) {
    foreach ($steps as $s) {
        if (($s['type'] ?? '') === 'navigate') {
            $stepUrl = $s['url'] ?? $s['value'] ?? '';
            if ($stepUrl) break;
        }
    }
}
if (empty($stepUrl)) $stepUrl = 'about:blank';

for($k=0; $k < $currentStepIdx; $k++) {
    if (($steps[$k]['type'] ?? '') === 'navigate') {
            $stepUrl = $steps[$k]['url'] ?? $steps[$k]['value'] ?? $stepUrl;
    }
}

// Step Description
$stepDesc = $currentStepIdx === 0 ? "Initial Load" : ($steps[$currentStepIdx-1]['type'] . " " . ($steps[$currentStepIdx-1]['selector'] ?? ''));

// Navigation Links
$prevUrl = ($currentStepIdx > 0) ? "journey_step.php?id=$journeyId&step=" . ($currentStepIdx - 1) : null;
$nextUrl = ($currentStepIdx < $stepCount) ? "journey_step.php?id=$journeyId&step=" . ($currentStepIdx + 1) : null;

// Screenshot
$screenshotPath = "data/screenshots/$journeyId/step_$currentStepIdx.jpg";

$pageTitle = "Journey Step $currentStepIdx: " . htmlspecialchars($journey['name']);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Journeys and interactivity', 'url' => "journeys.php?site_id=$site_id"],
    ['label' => $journey['name'], 'url' => "journey_report.php?id=$journeyId"],
    ['label' => "Step $currentStepIdx"]
];

include 'includes/header.php';

// Helper for WCAG Mapping
function getWcagTitle($code, $wcagRaw) {
    if ($code === 'interaction-log') return 'Interaction Log';
    
    $tags = explode(',', $wcagRaw);
    $scTags = [];
    
    $map = [
        'wcag331' => ['3.3.1', 'Error Identification'],
        'wcag333' => ['3.3.3', 'Error Suggestion'],
        'wcag413' => ['4.1.3', 'Status Messages'],
        'wcag412' => ['4.1.2', 'Name, Role, Value'],
        'wcag243' => ['2.4.3', 'Focus Order'],
        'wcag111' => ['1.1.1', 'Non-text Content'],
        'wcag131' => ['1.3.1', 'Info and Relationships'],
        'wcag143' => ['1.4.3', 'Contrast (Minimum)'],
        'wcag141' => ['1.4.1', 'Use of Color'],
        'wcag247' => ['2.4.7', 'Focus Visible'],
        'wcag211' => ['2.1.1', 'Keyboard'],
        // Add common ones (or fallback to regex)
    ];

    foreach ($tags as $t) {
        $t = trim($t);
        if (isset($map[$t])) {
            $scTags[] = $map[$t];
        } elseif (preg_match('/^wcag(\d)(\d)(\d)$/', $t, $m)) {
            $scTags[] = ["{$m[1]}.{$m[2]}.{$m[3]}", 'Criteria ' . "{$m[1]}.{$m[2]}.{$m[3]}"];
        }
    }
    
    if (empty($scTags)) {
        if (str_contains($wcagRaw, 'best-practice')) return "Best Practice - " . ucfirst(str_replace('-', ' ', $code));
        return $code; // Fallback
    }
    
    // Pick the first one or join? Usually one primary SC per rule in Axe, but sometimes multiple.
    // User asked for "WCAG X.X.X - Label".
    $first = $scTags[0];
    return "WCAG {$first[0]} - {$first[1]}";
}
?>

<!-- PrismJS for inline snippet (Coy theme) -->
<link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-coy.min.css" rel="stylesheet" />
<style> 
    pre[class*="language-"] { margin: 0; border-radius: 4px; box-shadow: none !important; border: 1px solid #e9ecef !important; background-color: #f8f9fa !important; } 
    code[class*="language-"] { box-shadow: none !important; } 
    .sticky-sidebar {
        position: -webkit-sticky;
        position: sticky;
        top: 20px;
        max-height: calc(100vh - 40px);
        overflow-y: auto;
    }
</style>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Step <?= $currentStepIdx ?>: <span class="text-muted fw-normal"><?= htmlspecialchars($stepDesc) ?></span></h1>
            <div class="text-muted small mt-1">
                <i class="bi bi-globe me-1"></i> <a href="<?= htmlspecialchars($stepUrl) ?>" target="_blank" class="text-muted"><?= htmlspecialchars($stepUrl) ?></a>
            </div>
        </div>
        <div>
            <div class="btn-group">
                <a href="<?= $prevUrl ? $prevUrl : '#' ?>" class="btn btn-outline-secondary <?= !$prevUrl ? 'disabled' : '' ?>">
                    <i class="bi bi-chevron-left"></i> Previous
                </a>
                <a href="journey_report.php?id=<?= $journeyId ?>" class="btn btn-outline-secondary">
                    Dashboard
                </a>
                <a href="<?= $nextUrl ? $nextUrl : '#' ?>" class="btn btn-outline-secondary <?= !$nextUrl ? 'disabled' : '' ?>">
                    Next <i class="bi bi-chevron-right"></i>
                </a>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- LEFT SIDEBAR -->
        <div class="col-lg-4">
            <div class="sticky-sidebar pe-lg-3 mb-4">
                
                <!-- Metadata Card -->
                <div class="card mb-3 border-0 bg-light">
                    <div class="card-body">
                        <h6 class="text-uppercase text-muted fw-bold small mb-2">Step Details</h6>
                        <table class="table table-sm table-borderless small mb-0">
                            <tr>
                                <td class="text-muted">Type:</td>
                                <td class="fw-bold"><?= $currentStepIdx === 0 ? 'Load' : htmlspecialchars($steps[$currentStepIdx-1]['type']) ?></td>
                            </tr>
                            <?php if ($currentStepIdx > 0 && !empty($steps[$currentStepIdx-1]['selector'])): ?>
                            <tr>
                                <td class="text-muted">Selector:</td>
                                <td><code class="text-break"><?= htmlspecialchars($steps[$currentStepIdx-1]['selector']) ?></code></td>
                            </tr>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>

                <!-- Screenshot -->
                <div class="card mb-3">
                    <div class="card-header bg-white py-2">
                        <small class="fw-bold text-uppercase text-muted">Screenshot</small>
                    </div>
                    <div class="card-body p-0">
                         <a href="<?= $screenshotPath ?>" target="_blank" title="View Full Screenshot">
                            <img src="<?= $screenshotPath ?>" class="img-fluid" onerror="this.src='https://placehold.co/400x300?text=No+Screenshot'">
                        </a>
                    </div>
                </div>

                <!-- Focus Path Timeline -->
                <?php
                    // Find interaction log for this step
                    $focusLogs = [];
                    foreach ($stepIssues as $i) {
                        if ($i['code'] === 'interaction-log' && $i['wcag'] === 'interaction-dynamics') {
                            $parts = explode('|||', $i['context']);
                            if (isset($parts[1])) {
                                $focusLogs = json_decode($parts[1], true);
                            }
                            break;
                        }
                    }
                ?>
                
                <?php if (!empty($focusLogs)): ?>
                <div class="card mb-3 border-0">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <small class="fw-bold text-uppercase text-muted">Focus Path</small>
                        <span class="badge bg-info text-dark"><?= count($focusLogs) ?> Events</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush small">
                            <?php foreach ($focusLogs as $idx => $log): 
                                $timeOffset = $idx === 0 ? 0 : ($log['timestamp'] - $focusLogs[0]['timestamp']);
                                $isBody = strtolower($log['target']['tagName']) === 'body';
                                $icon = $isBody ? 'bi-exclamation-triangle-fill text-warning' : 'bi-bullseye';
                            ?>
                            <div class="list-group-item d-flex align-items-start">
                                <div class="me-2 text-muted" style="min-width: 40px; font-size: 0.7rem;">+<?= $timeOffset ?>ms</div>
                                <div class="me-2"><i class="bi <?= $icon ?>"></i></div>
                                <div class="text-break">
                                    <div class="fw-bold <?= $isBody ? 'text-danger' : '' ?>">
                                        <?= htmlspecialchars($log['target']['tagName']) ?> 
                                        <?= $log['target']['id'] ? '#' . htmlspecialchars($log['target']['id']) : '' ?>
                                    </div>
                                    <div class="text-muted font-monospace super-small" style="font-size: 0.7rem;">
                                        <?= htmlspecialchars($log['target']['selector']) ?>
                                    </div>
                                    <?php if($log['target']['text']): ?>
                                        <div class="fst-italic text-secondary" style="font-size: 0.75rem;">"<?= htmlspecialchars($log['target']['text']) ?>"</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>



                <!-- Live Region Logs -->
                <?php
                    // Extract live region events
                    $liveLogs = array_filter($focusLogs ?? [], fn($l) => $l['type'] === 'live-region');
                ?>
                <?php if (!empty($liveLogs)): ?>
                <div class="card mb-3 border-0 border-start border-4 border-success">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <small class="fw-bold text-uppercase text-muted">Speech Log</small>
                        <span class="badge bg-success text-white"><?= count($liveLogs) ?> Announcements</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush small">
                             <?php foreach ($liveLogs as $log): ?>
                                <div class="list-group-item bg-light border-0 mb-1 rounded position-relative" style="margin: 5px;">
                                    <div class="position-absolute top-0 start-0 translate-middle p-1 bg-success border border-light rounded-circle" style="transform: translate(50%, -50%) !important;">
                                        <span class="visually-hidden">New Alert</span>
                                    </div>
                                    <div class="d-flex w-100 justify-content-between text-muted mb-1">
                                        <small><?= htmlspecialchars($log['target']['selector']) ?></small>
                                        <small><i class="bi bi-volume-up-fill"></i></small>
                                    </div>
                                    <p class="mb-1 text-dark fw-bold">"<?= htmlspecialchars($log['target']['text']) ?>"</p>
                                </div>
                             <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Issue Summary -->
                <div class="list-group small">
                    <div class="list-group-item bg-dark text-white d-flex justify-content-between align-items-center">
                        <span class="fw-bold">Issues Found</span>
                        <span class="badge bg-danger"><?= count($stepIssues) ?></span>
                    </div>
                    <?php if (empty($stepIssues)): ?>
                        <div class="list-group-item text-center text-muted py-3">No issues.</div>
                    <?php else: ?>
                        <?php 
                            $toc = [];
                            foreach ($stepIssues as $i) {
                                // Extract WCAG Number for prefix (e.g. "3.3.1")
                                $scTitle = getWcagTitle($i['code'], $i['wcag_criteria'] ?? '');
                                $wcagPrefix = '';
                                if (preg_match('/WCAG ([\d\.]+)/', $scTitle, $m)) {
                                    $wcagPrefix = $m[1] . ' - ';
                                }
                                
                                $sidebarTitle = $wcagPrefix . $i['message'];
                                $key = md5($i['code']);
                                $toc[$i['code']] = ['count' => ($toc[$i['code']]['count'] ?? 0) + 1, 'title' => $sidebarTitle];
                            }
                            foreach ($toc as $code => $data):
                        ?>
                            <a href="#group-<?= md5($code) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span class="me-2"><?= htmlspecialchars($data['title']) ?></span>
                                <span class="badge bg-secondary rounded-pill"><?= $data['count'] ?></span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            </div>
        </div>

        <!-- MAIN CONTENT -->
        <div class="col-lg-8">
            
            <?php if (empty($stepIssues)): ?>
                <div class="alert alert-success text-center py-5">
                    <i class="bi bi-check-circle-fill display-1 text-success mb-3"></i>
                    <h4 class="alert-heading">No Issues Found</h4>
                    <p>This step passed all accessibility checks.</p>
                </div>
            <?php else: ?>
                
                <?php 
                    // Group logic
                    $groupedStepIssues = [];
                    foreach ($stepIssues as $issue) {
                        $k = $issue['code'];
                        if (!isset($groupedStepIssues[$k])) {
                            $groupedStepIssues[$k] = [
                                'code' => $issue['code'],
                                'message' => $issue['message'],
                                'type' => $issue['type'],
                                'instances' => []
                            ];
                        }
                        $groupedStepIssues[$k]['instances'][] = $issue;
                    }
                ?>

                <?php foreach ($groupedStepIssues as $groupKey => $group): 
                    $uniqueGroupId = "group-" . md5($group['code']);
                    $badgeClass = $group['type'] === 'error' ? 'bg-danger' : 'bg-warning text-dark';
                    
                    // Logic from site.php to combine WCAG SC and Message
                    $scTitle = getWcagTitle($group['code'], $group['instances'][0]['wcag_criteria'] ?? '');
                    $wcagPrefix = '';
                    $cleanScTitle = $scTitle;
                    
                    if (preg_match('/WCAG ([\d\.]+)/', $scTitle, $m)) {
                        $wcagPrefix = "WCAG {$m[1]} - ";
                        // If scTitle was just "WCAG X.X.X - Label", we might want to drop the label from the prefix if the message covers it?
                        // But site.php does: "WCAG 1.1.1 - [Message]"
                        // Let's stick to the prefix "WCAG X.X.X - "
                    }
                    
                    // Display Title: "WCAG X.X.X - Message"
                    // If no WCAG number, just Message.
                    $displayTitle = $wcagPrefix . $group['message'];
                    
                    // Extract Level Tags for Badges (A, AA, AAA)
                    $wcagTagsRaw = $group['instances'][0]['wcag_criteria'] ?? '';
                    $tags = explode(',', $wcagTagsRaw);
                    $levelBadges = [];
                    foreach($tags as $t) {
                        $t = trim($t);
                        if (str_ends_with($t, 'aaa')) $levelBadges[] = ['label' => 'Level AAA', 'class' => 'bg-primary'];
                        elseif (str_ends_with($t, 'aa')) $levelBadges[] = ['label' => 'Level AA', 'class' => 'bg-warning text-dark'];
                        elseif (str_ends_with($t, 'a') && !is_numeric(substr($t, -2, 1))) $levelBadges[] = ['label' => 'Level A', 'class' => 'bg-danger']; // Avoid specific SCs ending in a?
                        // Actually our specific regex usually handles SCs. "wcag2a", "wcag21a" match this.
                        elseif ($t === 'best-practice') $levelBadges[] = ['label' => 'Best Practice', 'class' => 'bg-success'];
                    }
                ?>
                    <div class="card mb-4 border-0" id="<?= $uniqueGroupId ?>">
                        <div class="card-header bg-white border-bottom py-3">
                             <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h5 class="mb-1 text-break fw-bold text-dark">
                                        <?= htmlspecialchars($displayTitle) ?>
                                    </h5>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge <?= $badgeClass ?>"><?= count($group['instances']) ?> instances</span>
                                        <small class="text-muted font-monospace"><?= htmlspecialchars($group['code']) ?></small>
                                    </div>
                                </div>
                                <div>
                                     <?php foreach($levelBadges as $lb): ?>
                                        <span class="badge <?= $lb['class'] ?> ms-1"><?= $lb['label'] ?></span>
                                     <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div class="card-body bg-light">
                            <!-- Instance Loop -->
                            <?php foreach ($group['instances'] as $instIdx => $issue): 
                                $uniqueInstId = $uniqueGroupId . '_inst' . $instIdx;
                            ?>
                                <div class="card mb-3 border" id="<?= $uniqueInstId ?>">
                                    <div class="card-header d-flex justify-content-between align-items-center bg-white px-3 py-2">
                                        <span class="fw-bold small text-uppercase text-muted">Instance #<?= $instIdx + 1 ?></span>
                                        <?php if (!empty($issue['line_number'])): ?>
                                            <span class="badge bg-light text-dark border">Line <?= $issue['line_number'] ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-body p-3">
                                        
                                        <?php 
                                        // Visual Logic (Contrast / Heading / Snippet)
                                        $code = $issue['code'];
                                        $fgColor = null; $bgColor = null; $ratio = null; $expected = null;
                                        $rawContext = $issue['context'];
                                        $parts = explode('|||', $rawContext);
                                        // CLEAN THE SNIPPET: Remove [Step X: ...] prefix
                                        $htmlSnippet = preg_replace('/^\[Step \d+:.*?\]\s*/', '', $parts[0] ?? '');
                                        
                                        $failureDetails = $parts[1] ?? $issue['message'];

                                        if ($code === 'color-contrast' || $code === 'color-contrast-enhanced') {
                                            if (preg_match('/Foreground color: (#(?:[0-9a-fA-F]{3}){1,2})[^,]*, background color: (#(?:[0-9a-fA-F]{3}){1,2})/i', $failureDetails, $match)) {
                                                $fgColor = $match[1]; $bgColor = $match[2];
                                            }
                                            if (preg_match('/contrast (?:ratio )?of ([\d\.]+)/i', $failureDetails, $match)) $ratio = $match[1];
                                            if (preg_match('/expected (?:contrast ratio of )?([\d\.]+)/i', $failureDetails, $match)) $expected = $match[1];
                                        }
                                        ?>

                                        <!-- Contrast Preview -->
                                        <?php if ($fgColor && $bgColor): ?>
                                        <div class="card mb-3 border-start border-4 border-warning">
                                            <div class="card-body p-3">
                                                <div class="row align-items-center">
                                                    <div class="col-md-6">
                                                        <label class="text-muted small fw-bold text-uppercase mb-1">Visual Preview</label>
                                                        <div class="p-3 border rounded d-flex align-items-center justify-content-center" 
                                                                style="background-color: <?= $bgColor ?>; color: <?= $fgColor ?>; min-height: 80px;">
                                                            <span class="fs-5 fw-bold">Sample Text</span>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6 mt-2 mt-md-0">
                                                         <div class="d-flex align-items-baseline mb-1">
                                                            <span class="h4 fw-bold mb-0 <?= ($ratio < $expected) ? 'text-danger' : 'text-success' ?>">
                                                                <?= $ratio ? $ratio . ':1' : '?' ?>
                                                            </span>
                                                            <?php if ($expected): ?>
                                                                <span class="text-muted ms-2 small">(Target: <?= $expected ?>:1)</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="font-monospace super-small text-muted" style="font-size: 0.75rem;">
                                                            FG: <span class="fw-bold text-dark"><?= $fgColor ?></span> | BG: <span class="fw-bold text-dark"><?= $bgColor ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <!-- Heading Map -->
                                        <?php if ($code === 'heading-order'): 
                                            $hierarchy = \App\HeadingMap::getHierarchy($stepUrl, $htmlSnippet);
                                            if ($hierarchy):
                                        ?>
                                        <div class="card mb-3 border-start border-4 border-info">
                                            <div class="card-body p-3">
                                                <h6 class="text-uppercase text-muted fw-bold small mb-2">Heading Map</h6>
                                                <div class="bg-light p-2 rounded font-monospace" style="font-size: 0.8rem;">
                                                    <?php foreach ($hierarchy as $h): 
                                                        $indent = ($h['level'] - 1) * 15; 
                                                        $isTarget = $h['is_target'];
                                                        $cClass = $isTarget ? 'text-danger fw-bold' : 'text-dark';
                                                        $bClass = $isTarget ? 'bg-white border rounded px-1' : '';
                                                    ?>
                                                        <div class="mb-1 text-truncate" style="margin-left: <?= $indent ?>px;">
                                                            <span class="badge bg-secondary me-1" style="font-size: 0.65rem;">H<?= $h['level'] ?></span>
                                                            <span class="<?= $cClass ?> <?= $bClass ?>"><?= htmlspecialchars($h['text']) ?></span>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; endif; ?>

                                        <!-- ARIA Integrity Card -->
                                        <?php if ($code === 'aria-integrity'): 
                                            $details = json_decode($parts[1] ?? '{}', true);
                                        ?>
                                        <div class="card mb-3 border-start border-4 border-danger">
                                            <div class="card-body p-3">
                                                <h6 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-diagram-3-fill me-1"></i> ARIA State Mismatch</h6>
                                                <p class="small mb-2"><?= htmlspecialchars($issue['message']) ?></p>
                                                <div class="bg-light p-2 rounded small font-monospace text-muted">
                                                    <div class="mb-1"><strong>Trigger:</strong> <span class="text-dark"><?= htmlspecialchars($details['trigger'] ?? 'Unknown') ?></span></div>
                                                    <div class="mb-1"><strong>Controlled:</strong> <span class="text-dark"><?= htmlspecialchars($details['controlled'] ?? 'Unknown') ?></span></div>
                                                    <div class="d-flex justify-content-between mt-2 pt-2 border-top">
                                                        <span>aria-expanded: <strong><?= ($details['expanded'] ?? false) ? 'true' : 'false' ?></strong></span>
                                                        <span>Visible: <strong><?= ($details['visible'] ?? false) ? 'Yes' : 'No' ?></strong></span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <!-- Focus Reset Visualization -->
                                        <?php if ($code === 'focus-reset'): ?>
                                        <div class="card mb-3 border-start border-4 border-danger">
                                            <div class="card-body p-3">
                                                <h6 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-bullseye me-1"></i> Focus Management Failure</h6>
                                                <p class="small mb-2">Focus was unexpectedly reset to the top of the document (<code>&lt;body&gt;</code>) after this interaction.</p>
                                                
                                                <div class="bg-light p-2 rounded small font-monospace text-muted">
                                                    <div class="mb-1">
                                                        <strong>Interaction Trigger:</strong> 
                                                        <span class="text-dark">Button / Input</span>
                                                    </div>
                                                    <div class="mb-1">
                                                        <strong>New Focus State:</strong> 
                                                        <span class="text-danger fw-bold">&lt;body&gt;</span>
                                                    </div>
                                                    <div class="mt-2 pt-2 border-top text-secondary fst-italic">
                                                        Result: User loses navigation context.
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Silent Update Visualization -->
                                        <?php if ($code === 'silent-update'): ?>
                                        <div class="card mb-3 border-start border-4 border-danger">
                                            <div class="card-body p-3">
                                                <h6 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-volume-mute-fill me-1"></i> Silent Dynamic Update</h6>
                                                <p class="small mb-2">Content on the page changed dynamically, but no screen reader announcement was made (missing <code>aria-live</code> region).</p>
                                                
                                                <div class="bg-light p-2 rounded small font-monospace text-muted">
                                                    <div class="mb-1">
                                                        <strong>Changed Element:</strong> 
                                                        <span class="text-danger fw-bold"><?= htmlspecialchars($issue['selector']) ?></span>
                                                    </div>
                                                    <div class="mt-2 pt-2 border-top text-secondary fst-italic">
                                                        Result: Screen reader users are unaware of the change.
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <!-- Snippet -->
                                        <?php if($htmlSnippet && $code !== 'aria-integrity'): ?>
                                        <div class="mb-3">
                                            <label class="form-label text-muted small text-uppercase fw-bold mb-1">Code Snippet</label>
                                            <pre><code class="language-html"><?= htmlspecialchars($htmlSnippet) ?></code></pre>
                                        </div>
                                        <?php endif; ?>

                                        <!-- Selector -->
                                        <div class="mb-3">
                                            <label class="form-label text-muted small text-uppercase fw-bold mb-1">Selector</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" class="form-control font-monospace text-muted" value="<?= htmlspecialchars($issue['selector']) ?>" readonly>
                                            </div>
                                        </div>

                                        <!-- Inspector Button -->
                                        <div class="d-grid mb-2">
                                            <button class="btn btn-sm btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#inspect-<?= $uniqueInstId ?>" 
                                                aria-expanded="false" 
                                                onclick="loadSource('<?= $uniqueInstId ?>', '<?= urlencode($stepUrl) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
                                                <i class="bi bi-search me-1"></i> Inspect (Source & Visual)
                                            </button>
                                        </div>

                                        <!-- Inspector Body -->
                                        <div class="collapse" id="inspect-<?= $uniqueInstId ?>">
                                            <div class="card card-body p-0 border-0">
                                                <div class="px-3 pt-2">
                                                    <div class="small text-muted text-truncate" title="<?= htmlspecialchars($stepUrl) ?>">
                                                        <i class="bi bi-globe me-1"></i> <?= htmlspecialchars($stepUrl) ?>
                                                    </div>
                                                </div>
                                                <ul class="nav nav-tabs nav-justified" id="tab-<?= $uniqueInstId ?>" role="tablist">
                                                    <li class="nav-item">
                                                        <button class="nav-link active small py-1" id="source-tab-<?= $uniqueInstId ?>" data-bs-toggle="tab" data-bs-target="#source-<?= $uniqueInstId ?>" type="button" 
                                                            onclick="loadSource('<?= $uniqueInstId ?>', '<?= urlencode($stepUrl) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
                                                            <i class="bi bi-code-slash"></i> Source
                                                        </button>
                                                    </li>
                                                    <li class="nav-item">
                                                        <button class="nav-link small py-1" id="visual-tab-<?= $uniqueInstId ?>" data-bs-toggle="tab" data-bs-target="#visual-<?= $uniqueInstId ?>" type="button" 
                                                            onclick="loadIframe('<?= $uniqueInstId ?>', '<?= urlencode($stepUrl) ?>', '<?= urlencode($issue['selector']) ?>', '<?= $issue['code'] ?>')">
                                                            <i class="bi bi-eye"></i> Visual
                                                        </button>
                                                    </li>
                                                </ul>
                                                <div class="tab-content border-start border-end border-bottom p-2 bg-white" id="tabContent-<?= $uniqueInstId ?>">
                                                    <div class="tab-pane fade show active" id="source-<?= $uniqueInstId ?>" style="position: relative; min-height: 200px;">
                                                        <div id="loader-source-<?= $uniqueInstId ?>" class="position-absolute top-50 start-50 translate-middle d-none">
                                                            <div class="spinner-border spinner-border-sm text-primary"></div>
                                                        </div>
                                                        <div class="ratio ratio-16x9">
                                                            <iframe id="iframe-source-<?= $uniqueInstId ?>" src="about:blank" class="border w-100 h-100" onload="hideLoader('source', '<?= $uniqueInstId ?>')"></iframe>
                                                        </div>
                                                    </div>
                                                    <div class="tab-pane fade" id="visual-<?= $uniqueInstId ?>" style="position: relative; min-height: 200px;">
                                                        <div id="loader-visual-<?= $uniqueInstId ?>" class="position-absolute top-50 start-50 translate-middle d-none">
                                                            <div class="spinner-border spinner-border-sm text-primary"></div>
                                                        </div>
                                                        <div class="ratio ratio-16x9">
                                                            <iframe id="iframe-<?= $uniqueInstId ?>" src="about:blank" class="border w-100 h-100" onload="hideLoader('visual', '<?= $uniqueInstId ?>')"></iframe>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Advice -->
                                        <div class="mt-2 text-end">
                                             <a href="https://dequeuniversity.com/rules/axe/4.8/<?= $issue['code'] ?>" target="_blank" class="text-decoration-none small text-info">
                                                <i class="bi bi-info-circle me-1"></i> Fix Advice (Deque)
                                             </a>
                                        </div>

                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

            <?php endif; ?>
            
            <!-- Navigation Footer -->
            <div class="d-flex justify-content-between my-4">
                 <a href="<?= $prevUrl ? $prevUrl : '#' ?>" class="btn btn-secondary <?= !$prevUrl ? 'disabled' : '' ?>">
                    <i class="bi bi-chevron-left"></i> Previous Step
                </a>
                <a href="<?= $nextUrl ? $nextUrl : '#' ?>" class="btn btn-primary <?= !$nextUrl ? 'disabled' : '' ?>">
                    Next Step <i class="bi bi-chevron-right"></i>
                </a>
            </div>

        </div>
    </div>
</div>

<script>
    window.showLoader = function(type, index) {
        const loader = document.getElementById('loader-' + type + '-' + index);
        if (loader) loader.classList.remove('d-none');
    };
    window.hideLoader = function(type, index) {
        const loader = document.getElementById('loader-' + type + '-' + index);
        if (loader) loader.classList.add('d-none');
    };
    window.loadIframe = function(index, urlEncoded, selectorEncoded, code) {
        console.log('loadIframe', {index, url: decodeURIComponent(urlEncoded), selector: decodeURIComponent(selectorEncoded), code});
        const iframe = document.getElementById('iframe-' + index);
        if (iframe && iframe.src === 'about:blank') {
            showLoader('visual', index);
            iframe.src = 'view_in_context.php?url=' + urlEncoded + '&selector=' + selectorEncoded + '&code=' + code;
        }
    };
    window.loadSource = function(index, urlEncoded, lineNumber, snippetEncoded) {
        console.log('loadSource', {index, url: decodeURIComponent(urlEncoded), lineNumber});
        const iframe = document.getElementById('iframe-source-' + index);
        if (iframe && iframe.src === 'about:blank') {
            showLoader('source', index);
            iframe.src = 'view_in_context.php?mode=source&url=' + urlEncoded + '&line=' + lineNumber + '&snippet=' + snippetEncoded;
        }
    };
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>

<?php include 'includes/footer.php'; ?>
