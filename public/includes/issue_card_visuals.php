<?php
/**
 * @file issue_card_visuals.php
 * @description REUSABLE PARTIAL: Issue Visualization Card. Handles overlays for screenshots, contrast previews, and heading maps.
 * 
 * @package FourCore\UI\Partials
 * @author  FourCore
 * 
 * @var array  $issue           The issue data
 * @var string $screenshotPath  Main screenshot for overlays
 * @var array  $extraScreenshots Optional ['mobile' => path, 'spacing' => path, 'desktop' => path]
 * @var string $url             Context URL
 * @var string $uniqueId        ID suffix for tabs/modals
 */

// 1. PARSE CONTEXT & DETAILS
$code = $issue['code'] ?? '';
$rawContext = $issue['context'] ?? '';
$parts = explode('|||', $rawContext);

// Standard Format: Snippet ||| Explanation ||| MetaJSON
$htmlSnippet = $parts[0] ?? '';
$failureDetails = $issue['message'];
$metaJson = null;

if (count($parts) === 3) {
    // Standard 3-part format
    $htmlSnippet = $parts[0];
    $failureDetails = $parts[1] ?: $issue['message'];
    $metaJson = $parts[2];
} elseif (count($parts) === 2) {
    // 2-part fallback (Snippet ||| MetaJSON OR Snippet ||| Explanation)
    $htmlSnippet = $parts[0];
    $decoded = json_decode($parts[1], true);
    if (is_array($decoded)) {
        $metaJson = $parts[1];
        $failureDetails = $issue['message'];
    } else {
        $failureDetails = $parts[1];
    }
}

// CLEAN THE SNIPPET: Remove [Step X: ...] prefix if present
$htmlSnippet = preg_replace('/^\[Step \d+:.*?\]\s*/', '', $htmlSnippet);
if (($issue['source_type'] ?? '') === 'lighthouse' && str_starts_with($htmlSnippet, 'http')) $htmlSnippet = '';

// Parse Bounding Box & Occlusion Data from MetaJSON
$boundingBox = null;
$occlusionData = null;

if ($metaJson) {
    $decoded = json_decode($metaJson, true);
    
    if (is_array($decoded)) {
        // Standard Bounding Box
        if (isset($decoded['x']) && isset($decoded['width'])) {
            $boundingBox = $decoded;
        }
        // Focus Occlusion Data
        elseif (isset($decoded['activeRect']) && isset($decoded['occludingRect'])) {
            $occlusionData = $decoded;
        }
    }
}

// ARIA Integrity Details
$ariaDetails = ($code === 'aria-integrity') ? json_decode($metaJson ?? '{}', true) : null;

// Contrast Parsing
$fgColor = null; $bgColor = null; $ratio = null; $expected = null;
if ($code === 'color-contrast' || $code === 'color-contrast-enhanced') {
    if (preg_match('/Foreground color: (#(?:[0-9a-fA-F]{3}){1,2})[^,]*, background color: (#(?:[0-9a-fA-F]{3}){1,2})/i', $failureDetails, $match)) {
        $fgColor = $match[1]; $bgColor = $match[2];
    }
    if (preg_match('/contrast (?:ratio )?of ([\d\.]+)/i', $failureDetails, $match)) $ratio = $match[1];
    if (preg_match('/expected (?:contrast ratio of )?([\d\.]+)/i', $failureDetails, $match)) $expected = $match[1];
}
?>
// 0. Engine Mapping
$engineLabels = [
    'axe' => ['label' => 'Automated (Axe)', 'class' => 'bg-primary'],
    'content' => ['label' => 'Content NLP', 'class' => 'bg-info text-dark'],
    'lighthouse' => ['label' => 'Lighthouse', 'class' => 'bg-warning text-dark'],
    'heuristic' => ['label' => 'Heuristic', 'class' => 'bg-success'],
    'static' => ['label' => 'Static Analysis', 'class' => 'bg-secondary']
];
$st = $issue['source_type'] ?? 'axe';
$engine = $engineLabels[$st] ?? ['label' => strtoupper($st), 'class' => 'bg-secondary'];
?>

<div class="mb-3 d-flex justify-content-between align-items-center">
    <div class="badge <?= $engine['class'] ?> shadow-sm px-2 py-2">
        <i class="bi bi-cpu-fill me-1"></i> Engine: <?= $engine['label'] ?>
    </div>
    <?php if (str_contains($issue['wcag_criteria'] ?? '', 'coga')): ?>
        <span class="badge bg-light text-dark border shadow-sm">COGA Rule</span>
    <?php endif; ?>
</div>

<div class="card mb-3 border-0 bg-light shadow-sm">
    <div class="card-body p-3">
        <h6 class="text-muted small fw-bold text-uppercase mb-2">Issue Description</h6>
        <p class="mb-0 fs-6"><?= htmlspecialchars($failureDetails) ?></p>
    </div>
</div>
<!-- 11. Technical Details (Raw Metadata) -->
<?php 
    $technicalDetails = [];
    if($metaJson) {
        $decoded = json_decode($metaJson, true);
        if (is_array($decoded)) {
            foreach($decoded as $key => $val) {
                // Skip positional/occlusion data as handled above
                if (in_array($key, ['x', 'y', 'width', 'height', 'activeRect', 'occludingRect', 'type', 'headings', 'items'])) continue;
                if (is_array($val)) $val = json_encode($val);
                $technicalDetails[$key] = $val;
            }
        }
    }
    
    if (!empty($technicalDetails)):
?>
<div class="card mb-3 border-0 bg-light shadow-sm">
    <div class="card-body p-3">
        <h6 class="text-muted small fw-bold text-uppercase mb-2">Technical Details</h6>
        <div class="table-responsive">
            <table class="table table-sm table-borderless mb-0 small">
                <tbody>
                    <?php foreach($technicalDetails as $k => $v): ?>
                        <tr>
                            <td class="ps-0 py-1 text-muted" style="width: 120px;"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $k))) ?>:</td>
                            <td class="py-1 fw-bold"><?= htmlspecialchars($v) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 1. Reflow Verification (1.4.10) -->
<?php 
$mobilePath = $extraScreenshots['mobile'] ?? null;
// Only show if file exists (checked by caller) or path is valid
if ($mobilePath && ($code === 'meta-viewport' || str_contains($issue['wcag_criteria'] ?? '', '1.4.10'))): 
?>
<div class="card mb-3 border-start border-4 border-success">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-muted fw-bold small mb-2">Reflow Verification (320px Viewport)</h6>
        <p class="small text-muted mb-3">Check for horizontal scrolling or cut-off content at 320px width.</p>
        <div class="text-center bg-light p-3 rounded" style="overflow-x: auto;">
            <div style="display: inline-block; border: 8px solid #333; border-radius: 16px; overflow: hidden; max-width: 100%;">
                <img src="<?= $mobilePath ?>?t=<?= time() ?>" alt="Mobile View" style="display: block; max-width: 320px; height: auto;">
            </div>
            <div class="mt-2 text-muted small"><em>If scrollbars appear, this is a failure.</em></div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 2. Text Spacing Verification (1.4.12) -->
<?php 
$spacingPath = $extraScreenshots['spacing'] ?? null;
$desktopPath = $extraScreenshots['desktop'] ?? $screenshotPath;
if ($spacingPath && $desktopPath && ($code === 'text-spacing' || str_contains($issue['wcag_criteria'] ?? '', '1.4.12'))): 
?>
<div class="card mb-3 border-start border-4 border-info">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-muted fw-bold small mb-2">Text Spacing Verification</h6>
        <div class="row">
            <div class="col-6">
                <strong class="d-block small text-muted text-uppercase mb-2">Before</strong>
                <a href="<?= $desktopPath ?>?t=<?= time() ?>" target="_blank" class="d-block border rounded overflow-hidden">
                    <img src="<?= $desktopPath ?>?t=<?= time() ?>" class="img-fluid" alt="Standard">
                </a>
            </div>
            <div class="col-6">
                <strong class="d-block small text-muted text-uppercase mb-2">After (Forced)</strong>
                <a href="<?= $spacingPath ?>?t=<?= time() ?>" target="_blank" class="d-block border rounded overflow-hidden">
                    <img src="<?= $spacingPath ?>?t=<?= time() ?>" class="img-fluid" alt="Spaced">
                </a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 3a. Focus Occlusion Visualization -->
<?php if ($occlusionData && isset($screenshotPath)): ?>
<div class="card mb-3 border-start border-4 border-danger">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-layers-fill me-1"></i> Focus Occlusion Visualization</h6>
        <p class="small text-muted mb-2">
            The <span class="text-primary fw-bold">Active Element (Blue)</span> is covered by an <span class="text-danger fw-bold">Occluding Element (Red)</span>.
        </p>
        <div class="position-relative d-inline-block border rounded overflow-hidden shadow-sm" style="max-width: 100%;">
            <img src="<?= $screenshotPath ?>" alt="Screenshot" style="display: block; max-width: 100%; height: auto;">
            <?php
                // Calculate Percentages (assuming 1280x1024 viewport capture)
                $vpW = 1280; $vpH = 1024;
                
                // Active Element (Blue)
                $a = $occlusionData['activeRect'];
                $ax = ($a['x'] / $vpW) * 100;
                $ay = ($a['y'] / $vpH) * 100;
                $aw = ($a['width'] / $vpW) * 100;
                $ah = ($a['height'] / $vpH) * 100;

                // Occluding Element (Red)
                $o = $occlusionData['occludingRect'];
                $ox = ($o['x'] / $vpW) * 100;
                $oy = ($o['y'] / $vpH) * 100;
                $ow = ($o['width'] / $vpW) * 100;
                $oh = ($o['height'] / $vpH) * 100;
            ?>
            
            <!-- Active Element -->
            <?php if ($aw <= 0 || $ah <= 0): ?>
                <div style="
                    position: absolute;
                    top: 50%; left: 50%; transform: translate(-50%, -50%);
                    background: rgba(255, 193, 7, 0.9); border: 2px solid #ffc107; color: #000;
                    padding: 5px 10px; border-radius: 4px; font-size: 0.8rem; font-weight: bold;
                    z-index: 30; white-space: nowrap; box-shadow: 0 2px 5px rgba(0,0,0,0.2);
                ">
                    <i class="bi bi-eye-slash-fill me-1"></i> Active Element Hidden (0x0)
                </div>
            <?php else: ?>
                <div style="
                    position: absolute;
                    left: <?= $ax ?>%; top: <?= $ay ?>%; width: <?= $aw ?>%; height: <?= $ah ?>%;
                    border: 3px solid #0d6efd; background-color: rgba(13, 110, 253, 0.4);
                    z-index: 10; pointer-events: none;
                " title="Active Element (Obscured)"></div>
            <?php endif; ?>

            <!-- Occluding Element -->
            <div style="
                position: absolute;
                left: <?= $ox ?>%; top: <?= $oy ?>%; width: <?= $ow ?>%; height: <?= $oh ?>%;
                border: 2px dashed #dc3545; 
                background: repeating-linear-gradient(45deg, rgba(220, 53, 69, 0.3), rgba(220, 53, 69, 0.3) 10px, rgba(220, 53, 69, 0.5) 10px, rgba(220, 53, 69, 0.5) 20px);
                z-index: 20; pointer-events: none;
            " title="Occluding Element (Blocker)"></div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 3b. Element Highlight (Focused Viewport) -->
<?php if ($boundingBox && isset($screenshotPath)): ?>
<div class="card mb-3 border-start border-4 border-danger">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-muted fw-bold small mb-2">Visual Context (Focused)</h6>
        <?php
            // Zoom Logic (Assuming 1280x1024 viewport capture)
            $vpW = 1280; $vpH = 1024;
            
            // Calculate scale: if element is small, zoom in more.
            // Target a display window of roughly 400px wide.
            $targetDisplayW = 600; 
            $zoom = 1.0;
            if ($boundingBox['width'] > 0 && $boundingBox['width'] < ($vpW * 0.5)) {
                $zoom = min(2.5, $targetDisplayW / ($boundingBox['width'] * 1.5));
            }
            
            // Center element in viewport
            $centerX = $boundingBox['x'] + ($boundingBox['width'] / 2);
            $centerY = $boundingBox['y'] + ($boundingBox['height'] / 2);
            
            // Calculate background offsets (percentages)
            $offX = ($centerX / $vpW) * 100;
            $offY = ($centerY / $vpH) * 100;
            
            // Percentage based bounding box for the overlay
            $l = ($boundingBox['x'] / $vpW) * 100;
            $t = ($boundingBox['y'] / $vpH) * 100;
            $w = ($boundingBox['width'] / $vpW) * 100;
            $h = ($boundingBox['height'] / $vpH) * 100;
        ?>
        <div class="issue-viewport-container border rounded overflow-hidden shadow-sm" 
             style="height: 300px; position: relative; background: #f8f9fa;">
            
            <!-- The Zoomed Image -->
            <div class="issue-pan-zoom-target" style="
                position: absolute;
                width: <?= 100 * $zoom ?>%;
                height: auto;
                left: 50%; top: 50%;
                transform: translate(-<?= $offX ?>%, -<?= $offY ?>%);
                transition: transform 0.3s ease;
            ">
                <img src="<?= $screenshotPath ?>" alt="Issue Context" style="width: 100%; display: block;">
                
                <!-- The Highlight Overlay (needs to be relative to the image inside the scaled container) -->
                 <div style="
                    position: absolute;
                    left: <?= $l ?>%; top: <?= $t ?>%; width: <?= $w ?>%; height: <?= $h ?>%;
                    border: 4px solid #dc3545; background-color: rgba(220, 53, 69, 0.15);
                    box-shadow: 0 0 0 10000px rgba(0,0,0,0.4); pointer-events: none;
                    box-sizing: border-box;
                "></div>
            </div>

            <!-- Labels / Scale Indicator -->
            <div class="position-absolute bottom-0 start-0 p-2 m-2 bg-dark text-white rounded small opacity-75" style="font-size: 0.7rem;">
                Zoom: <?= round($zoom, 1) ?>x | Coordinates: <?= round($boundingBox['x']) ?>, <?= round($boundingBox['y']) ?>
            </div>
            
            <a href="<?= $screenshotPath ?>" target="_blank" class="btn btn-sm btn-light position-absolute top-0 end-0 m-2 shadow-sm">
                <i class="bi bi-fullscreen"></i>
            </a>
        </div>
        <div class="mt-2 small text-muted">
            <i class="bi bi-info-circle me-1"></i> Auto-focused on the affected element. Click the expand icon to view full page scan.
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 4. Contrast Preview -->
<?php if ($fgColor && $bgColor): ?>
<div class="card mb-3 border-start border-4 border-warning">
    <div class="card-body p-3">
        <div class="row align-items-center">
            <div class="col-md-5">
                <label class="text-muted small fw-bold text-uppercase mb-1">Visual Preview</label>
                <div class="p-3 border rounded d-flex align-items-center justify-content-center" 
                        style="background-color: <?= $bgColor ?>; color: <?= $fgColor ?>; min-height: 80px;">
                    <span class="fs-5 fw-bold">Sample Text</span>
                </div>
            </div>
            <div class="col-md-7 mt-2 mt-md-0">
                    <div class="d-flex align-items-baseline mb-1">
                    <span class="h4 fw-bold mb-0 <?= ($ratio < $expected) ? 'text-danger' : 'text-success' ?>">
                        <?= $ratio ? $ratio . ':1' : '?' ?>
                    </span>
                    <?php if ($expected): ?>
                        <span class="text-muted ms-2 small">(Target: <?= $expected ?>:1)</span>
                    <?php endif; ?>
                </div>
                <div class="font-monospace small text-muted" style="font-size: 0.8rem;">
                    FG: <span class="fw-bold text-dark"><?= $fgColor ?></span> | BG: <span class="fw-bold text-dark"><?= $bgColor ?></span>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 5. Heading Hierarchy Map -->
<?php if ($code === 'heading-order'): 
    $hierarchy = \App\HeadingMap::getHierarchy($url, $htmlSnippet);
    if ($hierarchy):
?>
<div class="card mb-3 border-start border-4 border-info">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-muted fw-bold small mb-2">Heading Hierarchy Map</h6>
        <div class="bg-light p-2 rounded font-monospace" style="font-size: 0.8rem;">
            <?php foreach ($hierarchy as $h): 
                $indent = ($h['level'] - 1) * 15; 
                $isTarget = $h['is_target'];
                $cClass = $isTarget ? 'text-danger fw-bold' : 'text-dark';
                $bClass = $isTarget ? 'bg-white border rounded px-1 shadow-sm' : '';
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

<!-- Lighthouse Details -->
<?php if (($issue['source_type'] ?? '') === 'lighthouse'): 
    $lhDisplayValue = $parts[0] ?? '';
    // Standard 3rd part is MetaJSON/Table JSON
    $lhDetails = json_decode($metaJson ?? '{}', true);
    // Standard 2nd part is Explanation
    $lhDescription = $failureDetails;
?>
<div class="card mb-3 border-start border-4 border-primary">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-muted fw-bold small mb-2">Lighthouse Observation</h6>
        
        <?php if ($lhDisplayValue): ?>
            <div class="h3 fw-bold mb-2 text-primary"><?= htmlspecialchars($lhDisplayValue) ?></div>
        <?php endif; ?>

        <p class="text-muted mb-3"><?= htmlspecialchars($lhDescription) ?></p>

        <?php if (!empty($lhDetails) && isset($lhDetails['type']) && $lhDetails['type'] === 'table'): ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered small">
                    <thead class="table-light">
                        <tr>
                            <?php foreach ($lhDetails['headings'] as $h): ?>
                                <th><?= htmlspecialchars($h['text'] ?? $h['label'] ?? $h['key'] ?? '') ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lhDetails['items'] as $item): ?>
                            <tr>
                                <?php foreach ($lhDetails['headings'] as $h): 
                                    $key = $h['key'];
                                    $val = $item[$key] ?? '';
                                    
                                    // Handle Complex LH types
                                    if (is_array($val)) {
                                        if (isset($val['type']) && $val['type'] === 'url') {
                                            $val = '<div class="text-truncate" style="max-width: 300px;" title="'.htmlspecialchars($val['value']).'">'.htmlspecialchars($val['value']).'</div>';
                                        } elseif (isset($val['type']) && $val['type'] === 'ms') {
                                            $val = number_format($val['value'], 0) . ' ms';
                                        } elseif (isset($val['type']) && $val['type'] === 'bytes') {
                                            $val = number_format($val['value'] / 1024, 1) . ' KiB';
                                        } elseif (isset($val['text'])) {
                                            $val = htmlspecialchars($val['text']);
                                        } else {
                                            $val = '<span class="text-muted">...</span>';
                                        }
                                    } else {
                                        // Simple scalar values
                                        if (is_numeric($val)) {
                                            if (str_contains(strtolower($key), 'ms')) $val = number_format($val, 0) . ' ms';
                                            elseif (str_contains(strtolower($key), 'bytes')) $val = number_format($val / 1024, 1) . ' KiB';
                                            else $val = htmlspecialchars($val);
                                        } else {
                                            $val = htmlspecialchars($val);
                                        }
                                    }
                                ?>
                                    <td class="align-middle"><?= $val ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- 6. ARIA Integrity (Journey) -->
<?php if ($code === 'aria-integrity' && $ariaDetails): ?>
<div class="card mb-3 border-start border-4 border-danger">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-diagram-3-fill me-1"></i> ARIA State Mismatch</h6>
        <p class="small mb-2"><?= htmlspecialchars($issue['message']) ?></p>
        <div class="bg-light p-2 rounded small font-monospace text-muted">
            <div class="d-flex justify-content-between">
                <span>Trigger: <strong class="text-dark"><?= htmlspecialchars($ariaDetails['trigger'] ?? 'Unknown') ?></strong></span>
                <span>Controlled: <strong class="text-dark"><?= htmlspecialchars($ariaDetails['controlled'] ?? 'Unknown') ?></strong></span>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 7. Focus Reset (Journey) -->
<?php if ($code === 'focus-reset'): ?>
<div class="card mb-3 border-start border-4 border-danger">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-bullseye me-1"></i> Focus Management Failure</h6>
        <p class="small mb-2">Focus reset to <code>&lt;body&gt;</code> after interaction.</p>
    </div>
</div>
<?php endif; ?>

<!-- 8. Silent Update (Journey) -->
<?php if ($code === 'silent-update'): ?>
<div class="card mb-3 border-start border-4 border-danger">
    <div class="card-body p-3">
        <h6 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-volume-mute-fill me-1"></i> Silent Dynamic Update</h6>
        <p class="small mb-2">Content changed without <code>aria-live</code> announcement.</p>
    </div>
</div>
<?php endif; ?>

<!-- 9. Snippet & Selector -->
<?php if($htmlSnippet && $code !== 'aria-integrity' && $code !== 'focus-occlusion'): ?>
<div class="mb-3">
    <label class="form-label text-muted small text-uppercase fw-bold mb-1">
        <?= $st === 'content' ? 'Affected Text' : 'Source Snippet' ?>
    </label>
    <pre><code class="language-html"><?= htmlspecialchars($htmlSnippet) ?></code></pre>
</div>
<?php endif; ?>

<div class="mb-3">
    <label class="form-label text-muted small text-uppercase fw-bold mb-1">Selector</label>
    <div class="input-group input-group-sm">
        <input type="text" class="form-control font-monospace text-muted" value="<?= htmlspecialchars($issue['selector']) ?>" readonly>
    </div>
</div>

<!-- 10. Inspection Tools (Source Only) -->
<div class="d-grid mb-2">
    <button class="btn btn-sm btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#inspect-<?= $uniqueId ?>" 
        aria-expanded="false" 
        onclick="loadSource('<?= $uniqueId ?>', '<?= urlencode($url) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
        <i class="bi bi-code-slash me-1"></i> Inspect Source
    </button>
</div>

<div class="collapse" id="inspect-<?= $uniqueId ?>">
    <div class="card card-body p-0 border-0">
        <div class="p-3 bg-white border rounded-bottom">
            <div style="position: relative;">
                 <div id="loader-source-<?= $uniqueId ?>" class="position-absolute top-50 start-50 translate-middle d-none">
                    <div class="spinner-border text-primary spinner-border-sm" role="status"></div>
                </div>
                <div class="ratio ratio-16x9">
                    <iframe id="iframe-source-<?= $uniqueId ?>" src="about:blank" title="Source" class="border" onload="hideLoader('source', '<?= $uniqueId ?>')"></iframe>
                </div>
            </div>
        </div>
    </div>
</div>
