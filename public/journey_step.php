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

// Standardize Titles (Match site.php format)
$reportRepo = new ReportRepository($db);
foreach ($stepIssues as &$issue) {
    // Standardize Title (Prefix + Fallback logic via ReportRepo->ViolationRepo)
    $issue['message'] = $reportRepo->formatIssueTitle(
        $issue['message'], 
        $issue['wcag_criteria'] ?? '', 
        $issue['code'] ?? ''
    );
}
unset($issue);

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
    <!-- DEBUG HEADER -->
    <div class="alert alert-info small">
        <strong>Debug Diagnostics:</strong><br>
        Journey ID: <?= $journeyId ?> | Site ID: <?= $site_id ?><br>
        Page Lookup: <?= $pageRow ? "Found (ID: {$pageRow['id']})" : "NOT FOUND (Url: JOURNEY:$journeyId)" ?><br>
        Total Issues on Page: <?= count($issues) ?><br>
        Step Index Request: <?= $currentStepIdx ?><br>
        Filtered Issues for Step: <?= count($stepIssues) ?><br>
        <?php if (!empty($issues) && empty($stepIssues)): ?>
            <strong>First 3 available contexts:</strong><br>
            <?php 
            for($i=0; $i<min(3, count($issues)); $i++) {
                echo htmlspecialchars($issues[$i]['context']) . "<br>";
            }
            ?>
        <?php endif; ?>
    </div>
    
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
                    <div class="card-body p-0 position-relative">
                         <a href="<?= $screenshotPath ?>" target="_blank" title="View Full Screenshot" style="display: block;">
                            <img src="<?= $screenshotPath ?>" class="img-fluid w-100" style="object-fit: contain;" onerror="this.src='https://placehold.co/1280x1024?text=No+Screenshot'">
                        </a>

                        <!-- Occlusion Overlay Debug -->
                        <!-- Step Index: <?= $currentStepIdx ?> -->
                        <!-- Issues Count: <?= count($stepIssues) ?> -->
                        <?php 
                        foreach ($stepIssues as $issue) {
                            // echo "<!-- Issue Code: {$issue['code']} -->\n";
                            if ($issue['code'] === 'focus-occlusion') {
                                // context format: ... ||| json
                                $parts = explode('|||', $issue['context']);
                                // echo "<!-- Context Parsed. Parts: " . count($parts) . " -->\n";
                                if (isset($parts[1])) {
                                    $data = json_decode($parts[1], true);
                                    // echo "<!-- JSON Decode: " . ($data ? 'Success' : 'Fail') . " -->\n";
                                    if ($data && isset($data['activeRect'])) {
                                        $a = $data['activeRect'];
                                        $o = $data['occludingRect'] ?? null;
                                        
                                        // Standard Viewport 1280x1024
                                        $vpW = 1280; $vpH = 1024;
                                        
                                        // Render Active Element (Target)
                                        $ax = ($a['x'] / $vpW) * 100;
                                        $ay = ($a['y'] / $vpH) * 100;
                                        $aw = ($a['width'] / $vpW) * 100;
                                        $ah = ($a['height'] / $vpH) * 100;
                                        
                                        // DEBUG: Output coords to HTML comment
                                        echo "<!-- Active: L{$ax}% T{$ay}% W{$aw}% H{$ah}% -->";

                                        echo "<div style='position:absolute; left:{$ax}%; top:{$ay}%; width:{$aw}%; height:{$ah}%; border: 3px solid #0d6efd; background: rgba(13, 110, 253, 0.2); z-index: 100; pointer-events: none;' title='Active Element'></div>";

                                        // Render Occluder (Blocker)
                                        if ($o) {
                                            $ox = ($o['x'] / $vpW) * 100;
                                            $oy = ($o['y'] / $vpH) * 100;
                                            $ow = ($o['width'] / $vpW) * 100;
                                            $oh = ($o['height'] / $vpH) * 100;
                                            
                                            // DEBUG
                                            echo "<!-- Occluder: L{$ox}% T{$oy}% -->";
                                            
                                            echo "<div style='position:absolute; left:{$ox}%; top:{$oy}%; width:{$ow}%; height:{$oh}%; border: 2px dashed #dc3545; background: repeating-linear-gradient(45deg, rgba(220, 53, 69, 0.3), rgba(220, 53, 69, 0.3) 10px, rgba(220, 53, 69, 0.5) 10px, rgba(220, 53, 69, 0.5) 20px); z-index: 200; pointer-events: none;' title='Occluding Element'></div>";
                                        }
                                    }
                                }
                            }
                        }
                        ?>
                    </div>
                    <?php if(!empty($stepIssues)): ?>
                         <div class="card-footer small text-muted">
                            <strong>Debug Info:</strong> Found <?= count($stepIssues) ?> issues on this step.
                            <?php foreach($stepIssues as $i): 
                                if($i['code'] === 'focus-occlusion') echo "<br>Focus Occlusion at " . htmlspecialchars(substr($i['context'], 0, 50)) . "..."; 
                            endforeach; ?>
                         </div>
                    <?php endif; ?>
                </div>

                <!-- Debug Table of Parsed Data -->
                <div class="card mt-3 border-danger">
                    <div class="card-header bg-danger text-white">Advanced Debug Data</div>
                    <div class="card-body small">
                        <?php foreach($stepIssues as $idx => $issue): ?>
                            <hr>
                            <strong>Issue #<?= $idx ?>: <?= htmlspecialchars($issue['code']) ?></strong><br>
                            Raw Context Length: <?= strlen($issue['context']) ?><br>
                            <?php 
                                $parts = explode('|||', $issue['context']);
                                echo "Parts count: " . count($parts) . "<br>";
                                if (isset($parts[1])) {
                                    echo "Payload present. Length: " . strlen($parts[1]) . "<br>";
                                    $json = json_decode($parts[1], true);
                                    echo "JSON Decode: " . ($json ? "OK" : "FAILED (Error: " . json_last_error_msg() . ")") . "<br>";
                                    if ($json) {
                                        echo "ActiveRect: " . print_r($json['activeRect'] ?? 'MISSING', true) . "<br>";
                                    }
                                } else {
                                    echo "No Payload found in context.<br>";
                                }
                            ?>
                        <?php endforeach; ?>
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
                                // Title is already system-prefixed (ReportRepository)
                                $sidebarTitle = $i['message'];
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
                    // Removed local prefix logic; rely on system-wide Prefix from ReportRepository.
                    
                    // Display Title: Messsage already has "WCAG X.X.X: ..."
                    $displayTitle = $group['message'];
                    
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
                                        // Prepare Variables for Partial
                                        $url = $stepUrl;
                                        // $screenshotPath is already defined in journey_step.php (the step screenshot)
                                        // Journeys might support other screenshots later, but for now we pass the main one
                                        $extraScreenshots = [
                                            'desktop' => $screenshotPath // Use step screenshot as desktop fallback
                                        ];
                                        $uniqueId = $uniqueInstId;
                                        
                                        // Render Partial
                                        require __DIR__ . '/includes/issue_card_visuals.php';
                                        ?>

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
