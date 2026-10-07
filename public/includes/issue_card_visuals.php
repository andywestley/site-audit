<?php
/**
 * @file issue_card_visuals.php
 * @description REUSABLE PARTIAL: Issue Visualization Card. Handles overlays for screenshots, contrast previews, and heading maps.
 * 
 * @package Site Audit\UI\Partials
 * @author  Site Audit
 * 
 * @var array  $issue           The issue data
 * @var string $screenshotPath  Main screenshot for overlays
 * @var array  $extraScreenshots Optional ['mobile' => path, 'spacing' => path, 'desktop' => path]
 * @var string $url             Context URL
 * @var string $uniqueId        ID suffix for tabs/modals
 */

// 1. PARSE CONTEXT & DETAILS
$contentService = new \App\ContentInsightService();
$valuesService = new \App\BrandValuesService();

$code = $issue['code'] ?? '';
$rawContext = $issue['context'] ?? '';
$parts = explode('|||', $rawContext);

// Standard Format: Snippet ||| Explanation ||| MetaJSON
$htmlSnippet = $parts[0] ?? '';
$failureDetails = $issue['message']; // Default to top-level message
$metaJson = null;

if (count($parts) === 3) {
    // Standard 3-part format: Snippet ||| Explanation ||| MetaJSON
    $htmlSnippet = $parts[0];
    $failureDetails = $parts[1] ?: $issue['message'];
    $metaJson = $parts[2];
    
    // Safety check: if failureDetails is JSON, fall back to issue message
    if (str_starts_with(trim($failureDetails), '{')) {
        $metaJson = $failureDetails; // Treat the "explanation" part as metadata if it's JSON
        $failureDetails = $issue['message'];
    }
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

// Ensure failureDetails is NEVER raw JSON
if (str_starts_with(trim($failureDetails), '{')) {
    $failureDetails = $issue['message'];
}

$st = $issue['source_type'] ?? 'axe';
$decodedMeta = $metaJson ? (json_decode($metaJson, true) ?: []) : [];

$remediationService = new \App\RemediationService();

if ($st === 'content') {
    $failureDetails = $contentService->getExplanation($code, $decodedMeta, $failureDetails);
} elseif ($st === 'values') {
    $failureDetails = $valuesService->getExplanation($decodedMeta);
}

// Universal fallback if failureDetails is missing, generic, or matches rule code
$isGenericFailure = empty($failureDetails) 
    || strcasecmp(trim($failureDetails), 'COGA Guideline Failure') === 0 
    || strcasecmp(trim($failureDetails), $code) === 0
    || strcasecmp(trim($failureDetails), 'Issue') === 0;

if ($isGenericFailure) {
    $rem = $remediationService->getRemediation($st, $code);
    $rawMsg = $issue['message'] ?? '';
    if (!empty($rawMsg) && strcasecmp(trim($rawMsg), 'COGA Guideline Failure') !== 0 && strcasecmp(trim($rawMsg), $code) !== 0) {
        $failureDetails = $rawMsg;
    } elseif ($rem && !empty($rem['description'])) {
        $failureDetails = $rem['description'];
    }
}

// 2. PRE-STRIP PARSING (Contrast, ARIA, etc.)
// We must parse these technical details BEFORE we strip "noise" or links from failureDetails
$fgColor = null; $bgColor = null; $ratio = null; $expected = null;
if (str_contains($code, 'color-contrast')) {
    // Robust parsing for Colors (HEX, RGB, RGBA)
    // We check failureDetails, issue['message'], AND the rawContext (for legacy records)
    $searchString = $failureDetails . " " . ($issue['message'] ?? '') . " " . $rawContext;
    
    if (preg_match('/foreground color: (#[0-9a-fA-F]{3,6}|rgba?\([^)]+\))/i', $searchString, $match)) $fgColor = $match[1];
    if (preg_match('/background color: (#[0-9a-fA-F]{3,6}|rgba?\([^)]+\))/i', $searchString, $match)) $bgColor = $match[1];
    
    // Expected Target Ratio (e.g. "Expected contrast ratio of 4.5:1")
    if (preg_match('/expected (?:contrast ratio of |contrast of )?([\d\.]+)/i', $searchString, $match)) {
        $expected = (float)$match[1];
    }
    
    // Actual Measured Ratio (avoiding matching "expected contrast ratio of...")
    if (preg_match('/(?:insufficient|has|actual|measured)?\s*color contrast of\s*([\d\.]+)/i', $searchString, $match)) {
        $ratio = (float)$match[1];
    } elseif (preg_match('/(?<!expected )contrast of\s*([\d\.]+)/i', $searchString, $match)) {
        $ratio = (float)$match[1];
    } elseif (preg_match('/(?<!expected )contrast ratio of\s*([\d\.]+)/i', $searchString, $match)) {
        $ratio = (float)$match[1];
    }

    // Mathematical calculation fallback when colors are hex
    if ($fgColor && $bgColor && str_starts_with($fgColor, '#') && str_starts_with($bgColor, '#')) {
        $hexToRgb = function($hex) {
            $hex = ltrim($hex, '#');
            if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        };
        $getLum = function($rgb) {
            $a = array_map(function($v) {
                $v = $v / 255;
                return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
            }, $rgb);
            return $a[0] * 0.2126 + $a[1] * 0.7152 + $a[2] * 0.0722;
        };
        $calculatedRatio = round((max($getLum($hexToRgb($fgColor)), $getLum($hexToRgb($bgColor))) + 0.05) / (min($getLum($hexToRgb($fgColor)), $getLum($hexToRgb($bgColor))) + 0.05), 2);
        
        if (!$ratio || ($expected && $ratio == $expected && $calculatedRatio != $expected)) {
            $ratio = $calculatedRatio;
        }
    }
}

// ARIA Integrity Details
$ariaDetails = ($code === 'aria-integrity') ? json_decode($metaJson ?? '{}', true) : null;

// 3. STRIP LINK NOISE: Remove Deque/Axe links if they leaked into the message
$patterns = [
    '/\s*\(\s*https?:\/\/(?:www\.)?(?:dequeuniversity\.com|deque\.com)\/.*?\)\s*/i',
    '/Learn more:.*?dequeuniversity\.com.*?/i'
];
$failureDetails = preg_replace($patterns, '', $failureDetails);
$failureDetails = trim($failureDetails, " \t\n\r\0\x0B-:");

// 4. SNIPPET & METADATA CLEANUP
// CLEAN THE SNIPPET: Remove [Step X: ...] prefix if present
$htmlSnippet = preg_replace('/^\[Step \d+:.*?\]\s*/', '', $htmlSnippet);

// For Lighthouse, handled specially later
if (($issue['source_type'] ?? '') === 'lighthouse' && !str_contains($htmlSnippet, '<')) {
    $lhDisplayValue = $htmlSnippet;
    $htmlSnippet = ''; // Hide from "Affected Text" area
} else {
    $lhDisplayValue = '';
}

// Parse Bounding Box & Occlusion Data from MetaJSON
$boundingBox = null;
$occlusionData = null;

if ($metaJson) {
    $decoded = json_decode($metaJson, true);
    if (is_array($decoded)) {
        if (isset($decoded['x']) && isset($decoded['width'])) {
            $boundingBox = $decoded;
        } elseif (isset($decoded['activeRect']) && isset($decoded['occludingRect'])) {
            $occlusionData = $decoded;
        }
    }
}

// 0. Engine Mapping
$engineLabels = [
    'axe' => ['label' => 'Static Accessibility', 'class' => 'bg-danger'],
    'static' => ['label' => 'Static Accessibility', 'class' => 'bg-danger'],
    'journey' => ['label' => 'Journey Accessibility', 'class' => 'bg-teal text-dark'],
    'heuristic' => ['label' => 'Heuristic Accessibility', 'class' => 'bg-warning text-dark'],
    'lighthouse' => ['label' => 'Lighthouse Insights', 'class' => 'bg-dark text-white'],
    'insight' => ['label' => 'Lighthouse Insights', 'class' => 'bg-dark text-white'],
    'metadata' => ['label' => 'Metadata Insights', 'class' => 'bg-indigo text-white'],
    'content' => ['label' => 'Content Insights', 'class' => 'bg-purple text-white'],
    'values' => ['label' => 'Brand Values', 'class' => 'bg-pink text-white'],
    'neurodivergence' => ['label' => 'Neurodivergence', 'class' => 'bg-info text-dark'],
    'coga' => ['label' => 'Cognitive & COGA', 'class' => 'bg-info text-dark']
];
$st = $issue['source_type'] ?? 'axe';
$code = $issue['code'] ?? '';
if (!isset($engineLabels[$st])) {
    if (str_starts_with($code, 'brand-') || str_starts_with($code, 'brand_') || str_starts_with($code, 'VAL_')) $st = 'values';
    elseif (str_starts_with($code, 'COGA_') || str_starts_with($code, 'COG_') || str_starts_with($code, 'coga-')) $st = 'coga';
    elseif (str_starts_with($code, 'neuro-') || str_starts_with($code, 'NEURO_') || str_starts_with($code, 'ADHD_') || str_starts_with($code, 'ASD_') || str_starts_with($code, 'DYS_')) $st = 'neurodivergence';
    elseif (str_starts_with($code, 'BP.')) $st = 'lighthouse';
    elseif (str_starts_with($code, 'og-') || str_starts_with($code, 'twitter-') || str_starts_with($code, 'seo-')) $st = 'metadata';
    elseif (str_starts_with($code, 'nlp-') || str_starts_with($code, 'readability-')) $st = 'content';
}
$engine = $engineLabels[$st] ?? ['label' => strtoupper($st), 'class' => 'bg-secondary'];

// Determine if the snippet is HTML or Plain Text
$isHtmlSnippet = (str_contains($htmlSnippet, '<') && str_contains($htmlSnippet, '>'));
?>

<div class="mb-3 d-flex justify-content-between align-items-center">
    <div class="badge <?= $engine['class'] ?> shadow-sm px-2 py-2">
        <i class="bi bi-cpu-fill me-1"></i> Engine: <?= $engine['label'] ?>
    </div>
    <?php if (str_contains($issue['wcag_criteria'] ?? '', 'coga')): ?>
        <span class="badge bg-light text-dark border shadow-sm">COGA Rule</span>
    <?php endif; ?>
</div>

<?php 
$sharedPageCount = (int)($issue['shared_page_count'] ?? 0);
$sharedInstanceCount = (int)($issue['shared_instance_count'] ?? $sharedPageCount);

$auditScope = \App\ViolationRepository::getAuditScope($code, $issue['selector'] ?? '', $st);
$isInfra = ($auditScope === 'infrastructure');
$isAsset = ($auditScope === 'asset_pipeline');
$isLh = ($st === 'lighthouse' || $isInfra || $isAsset || str_ends_with(strtolower($code), '-insight'));

if ($sharedPageCount >= 2): 
?>
    <?php if ($isInfra): ?>
        <div class="alert alert-info d-flex align-items-center justify-content-between mb-3 border-info border-opacity-25 bg-info bg-opacity-10 py-2.5 px-3 rounded shadow-sm">
            <div class="d-flex align-items-center">
                <i class="bi bi-hdd-network text-info fs-4 me-3"></i>
                <div>
                    <div class="fw-bold text-info">Site-Wide Infrastructure Issue &bull; High Remediation Leverage</div>
                    <div class="small text-muted">
                        This issue is caused by web server configuration, HTTP headers, compression, caching, or hosting infrastructure affecting all <strong><?= $sharedPageCount ?> pages</strong>. Resolving it in your web server (<code class="text-dark">.htaccess</code>, Nginx, or hosting panel) will fix all <?= $sharedPageCount ?> pages at once without modifying page HTML.
                    </div>
                </div>
            </div>
            <span class="badge bg-info text-dark fs-6 px-2.5 py-1.5 ms-3 d-none d-sm-inline-block text-nowrap">
                <?= $sharedPageCount ?> Pages Affected
            </span>
        </div>
    <?php elseif ($isAsset): ?>
        <div class="alert alert-primary d-flex align-items-center justify-content-between mb-3 border-primary border-opacity-25 bg-primary bg-opacity-10 py-2.5 px-3 rounded shadow-sm">
            <div class="d-flex align-items-center">
                <i class="bi bi-diagram-3 text-primary fs-4 me-3"></i>
                <div>
                    <div class="fw-bold text-primary">Global Asset / Build Pipeline Issue &bull; High Remediation Leverage</div>
                    <div class="small text-muted">
                        This finding originates in shared CSS/JS bundles, fonts, or network asset chains loaded across <strong><?= $sharedPageCount ?> pages</strong> (<?= $sharedInstanceCount ?> occurrences). Resolving this in your build pipeline, bundler, or asset preloading will resolve the issue across all <?= $sharedPageCount ?> pages.
                    </div>
                </div>
            </div>
            <span class="badge bg-primary fs-6 px-2.5 py-1.5 ms-3 d-none d-sm-inline-block text-nowrap">
                <?= $sharedPageCount ?> Pages Shared
            </span>
        </div>
    <?php else: ?>
        <div class="alert alert-primary d-flex align-items-center justify-content-between mb-3 border-primary border-opacity-25 bg-primary bg-opacity-10 py-2.5 px-3 rounded shadow-sm">
            <div class="d-flex align-items-center">
                <i class="bi bi-grid-1x2-fill text-primary fs-4 me-3"></i>
                <div>
                    <div class="fw-bold text-primary">Template Element &bull; High Remediation Leverage</div>
                    <div class="small text-muted">
                        This exact element / DOM path appears on <strong><?= $sharedPageCount ?> pages</strong> (<?= $sharedInstanceCount ?> total instances) across this site. Resolving it in the layout template or master component will fix all <?= $sharedPageCount ?> pages at once.
                    </div>
                </div>
            </div>
            <span class="badge bg-primary fs-6 px-2.5 py-1.5 ms-3 d-none d-sm-inline-block text-nowrap">
                <?= $sharedPageCount ?> Pages Shared
            </span>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- 1. Primary Issue Column -->
<div class="mb-3">
    <h4 class="text-muted small fw-bold text-uppercase mb-2">Issue</h4>
    <?= renderFormattedFailureDetails($failureDetails) ?>
    
    <?php if ($htmlSnippet && !$isHtmlSnippet): 
        $limit = null;
        $actual = null;
        $passivePhrase = null;
        if (is_array($decodedMeta)) {
            $limit = $decodedMeta['limit'] ?? null;
            $actual = $decodedMeta['actual'] ?? null;
            $passivePhrase = $decodedMeta['passivePhrase'] ?? null;
        }
        
        $suggestionsList = [];
        if ($st === 'content') {
            $suggestionsList = $contentService->getSuggestions($code, $decodedMeta, $htmlSnippet);
            // Fall back to legacy activeSuggestion if present
            if (empty($suggestionsList) && isset($decodedMeta['activeSuggestion'])) {
                $activeSuggestion = $decodedMeta['activeSuggestion'];
                if (is_array($activeSuggestion)) {
                    $suggestionsList = $activeSuggestion;
                } elseif (is_string($activeSuggestion)) {
                    if (preg_match('/^"(.+?)"\s+or\s+"(.+?)"$/i', trim($activeSuggestion), $matches)) {
                        $suggestionsList = ['"' . $matches[1] . '"', '"' . $matches[2] . '"'];
                    } else {
                        $suggestionsList = [$activeSuggestion];
                    }
                }
            }
        } elseif ($st === 'values') {
            $suggestionsList = $valuesService->getSuggestions($decodedMeta);
        }
        
        $displayText = htmlspecialchars($htmlSnippet);
        $targetToHighlight = $passivePhrase ?: $actual;
        
        if ($targetToHighlight) {
            $escapedTarget = htmlspecialchars($targetToHighlight);
            $escapedText = htmlspecialchars($htmlSnippet);
            
            // Strict word-boundary regex prevents subword matching (e.g., 'his' inside 'this', 'he' inside 'the', 'ass' inside 'class')
            $pattern = '/(?<![\p{L}\p{N}_])(' . preg_quote($escapedTarget, '/') . ')(?![\p{L}\p{N}_])/iu';
            if (preg_match($pattern, $escapedText)) {
                $highlightSpan = '<span class="bg-warning bg-opacity-75 px-1 rounded border border-warning text-dark fw-bold" style="box-shadow: 0 0 5px rgba(255,193,7,0.4);">$1</span>';
                $displayText = preg_replace($pattern, $highlightSpan, $escapedText, 1);
            } else {
                // Fallback for phrases or non-word symbols
                $pos = mb_stripos($escapedText, $escapedTarget);
                if ($pos !== false) {
                    $originalCasing = mb_substr($escapedText, $pos, mb_strlen($escapedTarget));
                    $highlightSpan = '<span class="bg-warning bg-opacity-75 px-1 rounded border border-warning text-dark fw-bold" style="box-shadow: 0 0 5px rgba(255,193,7,0.4);">' . $originalCasing . '</span>';
                    $displayText = mb_substr($escapedText, 0, $pos) . $highlightSpan . mb_substr($escapedText, $pos + mb_strlen($escapedTarget));
                }
            }
        }
    ?>
        <div class="p-3 border rounded bg-white shadow-sm mb-3">
            <label class="text-muted small fw-bold text-uppercase d-block mb-1">Affected Text</label>
            <div class="fs-6">
                <?php if ($limit && mb_strlen($htmlSnippet) > $limit): 
                    $allowed = mb_substr($htmlSnippet, 0, $limit);
                    $excess = mb_substr($htmlSnippet, $limit);
                ?>
                    <span class="bg-success bg-opacity-10 text-success px-1 rounded border border-success border-opacity-25" title="Recommended Length"><?= nl2br(htmlspecialchars($allowed)) ?></span><span class="bg-danger bg-opacity-10 text-danger px-1 rounded border border-danger border-opacity-25" title="Excessive Length"><?= nl2br(htmlspecialchars($excess)) ?></span>
                <?php else: ?>
                    <?= nl2br($displayText) ?>
                <?php endif; ?>
            </div>
            <?php if ($limit): ?>
                <div class="mt-2 small text-muted">
                    <i class="bi bi-info-circle me-1"></i> 
                    Highlighted up to the recommended <span class="fw-bold"><?= $limit ?></span> character limit.
                </div>
            <?php endif; ?>

            <?php if (!empty($suggestionsList)): ?>
                <?php
                $suggestionTitle = 'Suggested Alternative';
                if (str_contains($code, 'passive')) {
                    $suggestionTitle = 'Active Voice Suggestion';
                } elseif (str_contains($code, 'simplify')) {
                    $suggestionTitle = 'Plain Language Alternative';
                } elseif (str_contains($code, 'equality') || str_contains($code, 'profane')) {
                    $suggestionTitle = 'Inclusive Language Alternative';
                } elseif (str_contains($code, 'cliche')) {
                    $suggestionTitle = 'Clarity Suggestion';
                }
                ?>
                <div class="mt-3 p-3 bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded d-flex align-items-start">
                    <i class="bi bi-magic fs-4 me-3 mt-1"></i>
                    <div>
                        <strong class="d-block small text-uppercase fw-bold text-success text-opacity-75 mb-1"><?= $suggestionTitle ?></strong>
                        <div class="fs-6 fw-medium">
                            <?php if (count($suggestionsList) > 1): ?>
                                <ul class="mb-0 ps-3">
                                    <?php foreach ($suggestionsList as $sug): ?>
                                        <li><?= htmlspecialchars($sug) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <span><?= htmlspecialchars($suggestionsList[0]) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Multi-Item / Aggregate Rule Breakdowns -->
    <?php if ($code === 'COGA_HEURISTIC_EXCESSIVE_NAV' && !empty($decodedMeta['items'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="text-muted small fw-bold text-uppercase mb-0">Identified Navigation Landmarks (<?= count($decodedMeta['items']) ?>)</label>
                    <span class="badge bg-secondary">Threshold: Max 3</span>
                </div>
                <div class="list-group list-group-flush rounded border bg-white small mb-0">
                    <?php foreach ($decodedMeta['items'] as $idx => $item): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between p-2 flex-wrap gap-1">
                            <div>
                                <span class="badge bg-dark me-1">&lt;<?= htmlspecialchars($item['tag'] ?? 'nav') ?>&gt;</span>
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($item['label'] ?: 'Navigation') ?></span>
                            </div>
                            <code class="text-muted small text-truncate" style="max-width: 55%;" title="<?= htmlspecialchars($item['selector'] ?? '') ?>">
                                <?= htmlspecialchars($item['selector'] ?? '') ?>
                            </code>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'COGA_G2_MULTIPLE_H1' && !empty($decodedMeta['items'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="text-muted small fw-bold text-uppercase mb-0">Identified &lt;h1&gt; Headings (<?= count($decodedMeta['items']) ?>)</label>
                    <span class="badge bg-secondary">Target: 1 per page</span>
                </div>
                <div class="list-group list-group-flush rounded border bg-white small mb-0">
                    <?php foreach ($decodedMeta['items'] as $idx => $item): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between p-2 flex-wrap gap-1">
                            <div class="text-dark fw-medium">
                                <span class="badge bg-primary me-1">H1 #<?= $idx + 1 ?></span>
                                &ldquo;<?= htmlspecialchars($item['text'] ?? '') ?>&rdquo;
                            </div>
                            <code class="text-muted small text-truncate" style="max-width: 50%;" title="<?= htmlspecialchars($item['selector'] ?? '') ?>">
                                <?= htmlspecialchars($item['selector'] ?? '') ?>
                            </code>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'COGA_G2_HEADING_SKIP' && !empty($decodedMeta['previous'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-2">Heading Hierarchy Skip</label>
                <div class="d-flex align-items-center gap-2 flex-wrap bg-white p-2.5 rounded border small">
                    <span class="badge bg-secondary"><?= htmlspecialchars($decodedMeta['previous']['tag']) ?></span>
                    <span class="text-muted">&ldquo;<?= htmlspecialchars($decodedMeta['previous']['text']) ?>&rdquo;</span>
                    <i class="bi bi-arrow-right text-danger mx-1"></i>
                    <span class="badge bg-danger"><?= htmlspecialchars($decodedMeta['current']['tag']) ?></span>
                    <span class="text-dark fw-bold">&ldquo;<?= htmlspecialchars($decodedMeta['current']['text']) ?>&rdquo;</span>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'COGA_HEURISTIC_AMBIGUOUS_LINK' && !empty($decodedMeta['destinations'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-2">Conflicting Destinations for &ldquo;<?= htmlspecialchars($decodedMeta['text'] ?? '') ?>&rdquo;</label>
                <div class="list-group list-group-flush rounded border bg-white small mb-0">
                    <?php foreach ($decodedMeta['destinations'] as $dest): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between p-2 flex-wrap gap-1">
                            <span class="text-primary font-monospace text-truncate" style="max-width: 50%;"><?= htmlspecialchars($dest['href']) ?></span>
                            <code class="text-muted small text-truncate" style="max-width: 45%;" title="<?= htmlspecialchars($dest['selector']) ?>"><?= htmlspecialchars($dest['selector']) ?></code>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'COGA_HEURISTIC_OVERLOADED_MENU' && !empty($decodedMeta['sampleLinks'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="text-muted small fw-bold text-uppercase mb-0">Navigation Links (<?= (int)($decodedMeta['count'] ?? 0) ?>)</label>
                    <span class="badge bg-secondary">Threshold: Max 9</span>
                </div>
                <div class="bg-white p-2.5 rounded border small d-flex flex-wrap gap-1.5">
                    <?php foreach ($decodedMeta['sampleLinks'] as $sLink): ?>
                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($sLink) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'COGA_HEURISTIC_COMPLEX_FORM' && !empty($decodedMeta['fieldNames'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="text-muted small fw-bold text-uppercase mb-0">Ungrouped Inputs (<?= (int)($decodedMeta['inputCount'] ?? 0) ?>)</label>
                    <span class="badge bg-secondary">Threshold: Max 7</span>
                </div>
                <div class="bg-white p-2.5 rounded border small d-flex flex-wrap gap-1.5">
                    <?php foreach ($decodedMeta['fieldNames'] as $fName): ?>
                        <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($fName) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'keyboard-trap' && !empty($decodedMeta['cycle'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-2"><i class="bi bi-arrow-repeat text-danger me-1"></i> Focus Loop Path</label>
                <div class="list-group list-group-flush rounded border bg-white small mb-0">
                    <?php foreach ($decodedMeta['cycle'] as $idx => $cycleSel): ?>
                        <div class="list-group-item d-flex align-items-center justify-content-between p-2">
                            <div>
                                <span class="badge bg-danger me-2">Step <?= $idx + 1 ?></span>
                                <code class="text-dark font-monospace"><?= htmlspecialchars($cycleSel) ?></code>
                            </div>
                            <i class="bi bi-arrow-down text-danger"></i>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'focus-order-visual' && !empty($decodedMeta['prevY'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-2">Visual Coordinate Jump</label>
                <div class="d-flex align-items-center gap-2 flex-wrap bg-white p-2.5 rounded border small">
                    <div>
                        <span class="badge bg-secondary me-1">Previous Element</span>
                        <code class="text-muted"><?= htmlspecialchars($decodedMeta['prevSelector'] ?? 'Previous') ?></code>
                        <span class="badge bg-light text-dark border ms-1">Y: <?= (int)$decodedMeta['prevY'] ?>px</span>
                    </div>
                    <i class="bi bi-arrow-up-right text-warning mx-1"></i>
                    <div>
                        <span class="badge bg-warning text-dark me-1">Jumped To</span>
                        <code class="text-dark fw-bold"><?= htmlspecialchars($decodedMeta['currSelector'] ?? $issue['selector']) ?></code>
                        <span class="badge bg-danger ms-1">Y: <?= (int)$decodedMeta['currY'] ?>px</span>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($code === 'focus-order-tabindex' && isset($decodedMeta['prevIndex'])): ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-2">Tabindex Sequence Discontinuity</label>
                <div class="d-flex align-items-center gap-2 flex-wrap bg-white p-2.5 rounded border small">
                    <div>
                        <span class="badge bg-secondary me-1">Previous Focus</span>
                        <code class="text-muted"><?= htmlspecialchars($decodedMeta['prevSelector'] ?? 'Previous') ?></code>
                        <span class="badge bg-dark ms-1">tabindex="<?= (int)$decodedMeta['prevIndex'] ?>"</span>
                    </div>
                    <i class="bi bi-arrow-right text-danger mx-1"></i>
                    <div>
                        <span class="badge bg-danger me-1">Current Focus</span>
                        <code class="text-dark fw-bold"><?= htmlspecialchars($decodedMeta['currSelector'] ?? $issue['selector']) ?></code>
                        <span class="badge bg-danger ms-1">tabindex="<?= (int)$decodedMeta['currIndex'] ?>"</span>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif (!empty($issue['selector']) && !$isHtmlSnippet): ?>
        <div class="mb-3 small text-muted">
            <span class="fw-semibold">DOM Path:</span> <code class="text-break"><?= htmlspecialchars($issue['selector']) ?></code>
        </div>
    <?php endif; ?>

    <?php 
    $instanceRem = $remediationService->getRemediation($st, $code);
    if ($instanceRem && !empty($instanceRem['remediation'])): 
    ?>
        <div class="alert alert-info border-0 shadow-sm d-flex align-items-start mb-3">
            <i class="bi bi-lightbulb-fill text-info fs-5 me-2 mt-0.5"></i>
            <div>
                <strong class="d-block small text-uppercase fw-bold text-dark mb-1">Recommended Solution:</strong>
                <div class="text-dark small"><?= htmlspecialchars($instanceRem['remediation']) ?></div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- 2. Visual Evidence (Screenshots, Maps, Contrast) -->
<!-- These remain prominent as they provide immediate visual proof -->

<!-- Reflow Verification (1.4.10) -->
<?php 
$mobilePath = $extraScreenshots['mobile'] ?? null;
if ($mobilePath && ($code === 'meta-viewport' || str_contains($issue['wcag_criteria'] ?? '', '1.4.10'))): 
?>
<div class="card mb-3 border-start border-4 border-success shadow-sm">
    <div class="card-body p-3">
        <h4 class="text-uppercase text-muted fw-bold small mb-2">Reflow Verification (320px Viewport)</h4>
        <p class="small text-muted mb-3">Check for horizontal scrolling or cut-off content at 320px width.</p>
        <div class="text-center bg-light p-3 rounded" style="overflow-x: auto;">
            <div style="display: inline-block; border: 8px solid #333; border-radius: 16px; overflow: hidden; max-width: 100%;">
                <img src="<?= $mobilePath ?>?t=<?= time() ?>" alt="Mobile View" style="display: block; max-width: 320px; height: auto;">
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Text Spacing Verification (1.4.12) -->
<?php 
$spacingPath = $extraScreenshots['spacing'] ?? null;
$desktopPath = $extraScreenshots['desktop'] ?? $screenshotPath;
if ($spacingPath && $desktopPath && ($code === 'text-spacing' || str_contains($issue['wcag_criteria'] ?? '', '1.4.12'))): 
?>
<div class="card mb-3 border-start border-4 border-info shadow-sm">
    <div class="card-body p-3">
        <h4 class="text-uppercase text-muted fw-bold small mb-2">Text Spacing Verification</h4>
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

<!-- Focus Occlusion -->
<?php if ($occlusionData && isset($screenshotPath)): ?>
<div class="card mb-3 border-start border-4 border-danger shadow-sm">
    <div class="card-body p-3">
        <h4 class="text-uppercase text-danger fw-bold small mb-2"><i class="bi bi-layers-fill me-1"></i> Focus Occlusion Visualization</h4>
        <div class="position-relative d-inline-block border rounded overflow-hidden shadow-sm" style="max-width: 100%;">
            <img src="<?= $screenshotPath ?>" alt="Screenshot" style="display: block; max-width: 100%; height: auto;">
            <?php
                $vpW = $occlusionData['activeRect']['docW'] ?? 1280; 
                $vpH = $occlusionData['activeRect']['docH'] ?? 1024;
                $a = $occlusionData['activeRect'];
                $ax = ($a['x'] / $vpW) * 100;
                $ay = ($a['y'] / $vpH) * 100;
                $aw = ($a['width'] / $vpW) * 100;
                $ah = ($a['height'] / $vpH) * 100;
                $o = $occlusionData['occludingRect'];
                $ox = ($o['x'] / $vpW) * 100;
                $oy = ($o['y'] / $vpH) * 100;
                $ow = ($o['width'] / $vpW) * 100;
                $oh = ($o['height'] / $vpH) * 100;
            ?>
            <?php if ($aw > 0 && $ah > 0): ?>
                <div style="position: absolute; left: <?= $ax ?>%; top: <?= $ay ?>%; width: <?= $aw ?>%; height: <?= $ah ?>%; border: 3px solid #0d6efd; background-color: rgba(13, 110, 253, 0.4); z-index: 10; pointer-events: none;"></div>
            <?php endif; ?>
            <div style="position: absolute; left: <?= $ox ?>%; top: <?= $oy ?>%; width: <?= $ow ?>%; height: <?= $oh ?>%; border: 2px dashed #dc3545; background: repeating-linear-gradient(45deg, rgba(220, 53, 69, 0.3), rgba(220, 53, 69, 0.3) 10px, rgba(220, 53, 69, 0.5) 10px, rgba(220, 53, 69, 0.5) 20px); z-index: 20; pointer-events: none;"></div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Contrast Preview & Verification Tool -->
<?php if ($code === 'color-contrast-image-overlay'): 
    $initialFg = $fgColor ?: '#ffffff';
    $initialBg = '#121212';
?>
<div class="card mb-3 border-start border-4 border-info shadow-sm js-image-contrast-card" 
     id="contrast-tool-<?= $uniqueId ?>"
     data-site-id="<?= htmlspecialchars((string)($page['site_id'] ?? '')) ?>"
     data-page-id="<?= htmlspecialchars((string)($page['id'] ?? '')) ?>"
     data-code="<?= htmlspecialchars((string)$code) ?>"
     data-hash="<?= htmlspecialchars((string)($mHash ?? '')) ?>"
     data-url="<?= htmlspecialchars((string)($page['url'] ?? '')) ?>"
     data-index="<?= (int)$uniqueId ?>"
     data-selector="<?= htmlspecialchars((string)($issue['selector'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    <div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="text-info fw-bold small text-uppercase mb-0">
                <i class="bi bi-sliders me-1"></i> Manual Contrast Verification (Text over Image)
            </h4>
            <span class="badge bg-info-subtle text-info border border-info-subtle">Advisory Warning</span>
        </div>
        <p class="small text-muted mb-3">
            This text is rendered over a background image or photo. Automated engines cannot sample photographic pixels. Enter or pick the background colour of the image behind the text to verify contrast against WCAG 1.4.3.
        </p>

        <div class="row g-3 align-items-center mb-3">
            <!-- Foreground Input -->
            <div class="col-sm-6 col-md-3">
                <label class="form-label small fw-bold text-muted mb-1">Foreground (Text)</label>
                <div class="input-group input-group-sm">
                    <input type="color" class="form-control form-control-color js-contrast-fg-picker" value="<?= htmlspecialchars($initialFg) ?>" title="Choose text color">
                    <input type="text" class="form-control font-monospace js-contrast-fg-text" value="<?= htmlspecialchars($initialFg) ?>" placeholder="#ffffff">
                </div>
            </div>

            <!-- Background Input -->
            <div class="col-sm-6 col-md-3">
                <label class="form-label small fw-bold text-muted mb-1">Background (Image Area)</label>
                <div class="input-group input-group-sm">
                    <input type="color" class="form-control form-control-color js-contrast-bg-picker" value="<?= htmlspecialchars($initialBg) ?>" title="Choose background color">
                    <input type="text" class="form-control font-monospace js-contrast-bg-text" value="<?= htmlspecialchars($initialBg) ?>" placeholder="#121212">
                    <button type="button" class="btn btn-outline-secondary js-contrast-eyedropper" title="Pick color from screen" aria-label="Pick color from screen" style="display: none;">
                        <i class="bi bi-eyedropper"></i>
                    </button>
                </div>
            </div>

            <!-- Calculated Ratio & Compliance Badges -->
            <div class="col-md-6">
                <div class="d-flex align-items-center gap-3">
                    <div>
                        <div class="small text-muted text-uppercase fw-bold">Contrast Ratio</div>
                        <div class="fs-4 fw-bold js-contrast-ratio-display text-success">--:1</div>
                    </div>
                    <div class="d-flex flex-column gap-1">
                        <div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle js-badge-normal">Normal Text (4.5:1): PASS</span>
                        </div>
                        <div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle js-badge-large">Large Text (3.0:1): PASS</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Live Sample Preview -->
        <div class="p-3 rounded border text-center mb-3 js-contrast-preview-box" style="background-color: <?= $initialBg ?>; color: <?= $initialFg ?>; transition: all 0.2s ease;">
            <div class="fs-5 fw-bold mb-1"><?= htmlspecialchars(mb_substr(strip_tags($htmlSnippet), 0, 80) ?: 'Sample Text') ?></div>
            <div class="small opacity-75">Previewing foreground text directly against the sampled image background.</div>
        </div>

        <!-- Action Buttons -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 border-top">
            <div class="text-muted small">
                <i class="bi bi-info-circle me-1"></i> Confirming compliance will approve this occurrence with the verified contrast record.
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-danger js-btn-contrast-fail" title="Confirm that this text does not have enough contrast on the photo">
                    <i class="bi bi-x-circle me-1"></i> Confirm Insufficient Contrast
                </button>
                <button type="button" class="btn btn-sm btn-success js-btn-contrast-pass" title="Confirm that contrast passes and approve this occurrence">
                    <i class="bi bi-check2-circle me-1"></i> Verify & Approve (Passes 1.4.3)
                </button>
            </div>
        </div>
    </div>
</div>
<?php elseif (($fgColor && $bgColor) || str_contains($code, 'color-contrast')): ?>
<div class="card mb-3 border-start border-4 border-warning shadow-sm">
    <div class="card-body p-3">
        <h4 class="text-muted small fw-bold text-uppercase mb-2">Contrast Analysis</h4>
        
        <?php if ($fgColor && $bgColor): 
            $isFailing = ($expected && $ratio !== null && $ratio < $expected);
        ?>
        <div class="row align-items-center">
            <div class="col-md-5">
                <div class="p-3 border rounded d-flex align-items-center justify-content-center shadow-sm" style="background-color: <?= $bgColor ?>; color: <?= $fgColor ?>; min-height: 80px;">
                    <span class="fs-5 fw-bold"><?= htmlspecialchars(mb_substr(strip_tags($htmlSnippet), 0, 40) ?: 'Sample Text') ?></span>
                </div>
            </div>
            <div class="col-md-7 mt-2 mt-md-0">
                <div class="d-flex align-items-baseline mb-1">
                    <span class="display-6 fw-bold mb-0 <?= $isFailing ? 'text-danger' : 'text-success' ?>">
                        <?= $ratio !== null ? $ratio . ':1' : '?' ?>
                    </span>
                    <?php if ($expected): ?>
                        <span class="text-muted ms-2 small fw-semibold">(Target: <?= $expected ?>:1)</span>
                    <?php endif; ?>
                </div>
                <div class="small <?= $isFailing ? 'text-danger' : 'text-success' ?> fw-semibold mb-1">
                    <?= $isFailing ? '<i class="bi bi-x-circle-fill me-1"></i> Fails Minimum Contrast' : '<i class="bi bi-check-circle-fill me-1"></i> Meets Target Contrast' ?>
                </div>
                <div class="font-monospace small text-muted">FG: <?= $fgColor ?> | BG: <?= $bgColor ?></div>
            </div>
        </div>
        <?php else: ?>
            <div class="alert alert-light border small mb-0">
                <i class="bi bi-info-circle me-1"></i> <?= htmlspecialchars($failureDetails) ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Element Highlight (Focused Viewport) -->
<?php if ($boundingBox && isset($screenshotPath)): 
    $vpW = $boundingBox['docW'] ?? 1280; 
    $vpH = $boundingBox['docH'] ?? 1024;
    $bW = $boundingBox['width'] ?? 0;
    $bH = $boundingBox['height'] ?? 0;
    $bX = $boundingBox['x'] ?? 0;
    $bY = $boundingBox['y'] ?? 0;

    $isVisuallyHidden = ($bW <= 0 || $bH <= 0 || $bX < -50 || $bY < -50 || $bX > ($vpW + 50) || $bY > ($vpH + 50));
?>
<?php if ($isVisuallyHidden): ?>
<div class="card mb-3 border-start border-4 border-secondary shadow-sm bg-light">
    <div class="card-body p-3">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h4 class="text-uppercase text-muted fw-bold small mb-1">
                    <i class="bi bi-eye-slash me-1 text-secondary"></i> Non-Visual / Off-Screen Element
                </h4>
                <p class="small text-muted mb-0">
                    This element has zero visual size or is positioned off-screen (e.g. skip link, sr-only text, or hidden modal component).
                </p>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
<div class="card mb-3 border-start border-4 border-danger shadow-sm">
    <div class="card-body p-3">
        <h4 class="text-uppercase text-muted fw-bold small mb-2">Visual Location</h4>
        <?php
            $targetDisplayW = 600; 
            $zoom = 1.0;
            $boxW = max(20, $bW);
            if ($bW > 0 && $bW < ($vpW * 0.5)) {
                $zoom = max(1.0, min(2.2, $targetDisplayW / ($boxW * 1.5)));
            }
            $centerX = $bX + ($bW / 2);
            $centerY = $bY + ($bH / 2);
            $offX = ($centerX / $vpW) * 100;
            $offY = ($centerY / $vpH) * 100;
            $l = ($bX / $vpW) * 100;
            $t = ($bY / $vpH) * 100;
            $w = ($bW / $vpW) * 100;
            $h = ($bH / $vpH) * 100;
        ?>
        <div class="issue-viewport-container border rounded overflow-hidden shadow-sm" style="height: 300px; position: relative; background: #f8f9fa;">
            <div class="issue-pan-zoom-target" style="position: absolute; width: <?= 100 * $zoom ?>%; height: auto; left: 50%; top: 50%; transform: translate(-<?= $offX ?>%, -<?= $offY ?>%); transition: transform 0.3s ease;">
                <img src="<?= $screenshotPath ?>" alt="Issue Context" style="width: 100%; display: block;" onerror="this.style.opacity='0.5'; this.parentElement.style.background='#eee';">
                
                <!-- Spotlight Overlay (Clip-Path Hole) -->
                <div style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.08); clip-path: polygon(0 0, 0 100%, 100% 100%, 100% 0, 0 0, <?= $l ?>% <?= $t ?>%, <?= $l+$w ?>% <?= $t ?>%, <?= $l+$w ?>% <?= $t+$h ?>%, <?= $l ?>% <?= $t+$h ?>%, <?= $l ?>% <?= $t ?>%); pointer-events: none; z-index: 5;"></div>
                
                <!-- Highlight Border -->
                <div style="position: absolute; left: <?= $l ?>%; top: <?= $t ?>%; width: <?= $w ?>%; height: <?= $h ?>%; border: 3px solid #dc3545; background-color: rgba(220, 53, 69, 0.05); pointer-events: none; box-sizing: border-box; z-index: 10; box-shadow: 0 0 15px rgba(220, 53, 69, 0.2);"></div>
                
                <?php if ($code === 'target-size' || $code === 'target-size-minimum'): 
                    $targetPx = ($code === 'target-size') ? 44 : 24;
                    $pw = ($targetPx / $vpW) * 100;
                    $ph = ($targetPx / $vpH) * 100;
                    $pl = $l + ($w / 2) - ($pw / 2);
                    $pt = $t + ($h / 2) - ($ph / 2);
                ?>
                    <div style="position: absolute; left: <?= $pl ?>%; top: <?= $pt ?>%; width: <?= $pw ?>%; height: <?= $ph ?>%; border: 2px dashed #dc3545; border-radius: 50%; background-color: rgba(220, 53, 69, 0.2); z-index: 20; pointer-events: none; box-sizing: border-box;">
                        <span style="position: absolute; top: -18px; left: 50%; transform: translateX(-50%); font-size: 10px; color: #dc3545; font-weight: bold; white-space: nowrap;">
                            <?= $targetPx ?>px <?= ($code === 'target-size') ? '(AAA)' : 'Min' ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <!-- Fullscreen Button triggers Modal -->
            <button type="button" class="btn btn-sm btn-light position-absolute top-0 end-0 m-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modal-visual-<?= $uniqueId ?>" aria-label="View Fullscreen Visual Context" title="View Fullscreen Visual Context">
                <i class="bi bi-fullscreen" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Visual Location Modal -->
        <div class="modal fade" id="modal-visual-<?= $uniqueId ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header bg-dark text-white border-bottom-0">
                        <h2 class="modal-title h6 text-uppercase fw-bold"><i class="bi bi-eye me-2"></i> Full Visual Context</h2>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-0 bg-light">
                        <div class="overflow-auto" style="max-height: 85vh; background: #eee;">
                            <div class="position-relative" style="width: 100%;">
                                <img src="<?= $screenshotPath ?>" alt="Full Screenshot" style="display: block; width: 100%; height: auto;">
                                
                                <!-- Spotlight Overlay (Clip-Path Hole) -->
                                <div style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.15); clip-path: polygon(0 0, 0 100%, 100% 100%, 100% 0, 0 0, <?= $l ?>% <?= $t ?>%, <?= $l+$w ?>% <?= $t ?>%, <?= $l+$w ?>% <?= $t+$h ?>%, <?= $l ?>% <?= $t+$h ?>%, <?= $l ?>% <?= $t ?>%); pointer-events: none; z-index: 5;"></div>
                                
                                <!-- Highlight Border -->
                                <div style="position: absolute; left: <?= $l ?>%; top: <?= $t ?>%; width: <?= $w ?>%; height: <?= $h ?>%; border: 4px solid #dc3545; background-color: rgba(220, 53, 69, 0.05); pointer-events: none; box-sizing: border-box; z-index: 10; box-shadow: 0 0 20px rgba(220, 53, 69, 0.3);"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-white border-top-0 py-2">
                        <div class="text-muted small me-auto">
                            <i class="bi bi-info-circle me-1"></i> Showing exact location on the full page container.
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <a href="<?= $screenshotPath ?>" target="_blank" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-download me-1"></i> Download Raw
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- 2.5 Lighthouse Diagnostic Visualizers (Primary Content) -->
<?php 
$lhDetails = null;
if (($issue['source_type'] ?? '') === 'lighthouse' || $isLh) {
    $lhDetails = json_decode($metaJson ?? '{}', true);
}

// Extract chains and longestChain if present in any nested location
$chains = [];
$longestChain = null;
if (!empty($lhDetails) && is_array($lhDetails)) {
    if (!empty($lhDetails['chains']) && is_array($lhDetails['chains'])) {
        $chains = $lhDetails['chains'];
        $longestChain = $lhDetails['longestChain'] ?? null;
    } elseif (!empty($lhDetails['items']) && is_array($lhDetails['items'])) {
        foreach ($lhDetails['items'] as $item) {
            if (!empty($item['value']['chains']) && is_array($item['value']['chains'])) {
                $chains = $item['value']['chains'];
                $longestChain = $item['value']['longestChain'] ?? null;
                break;
            } elseif (!empty($item['chains']) && is_array($item['chains'])) {
                $chains = $item['chains'];
                $longestChain = $item['longestChain'] ?? null;
                break;
            }
        }
    }
}

$isTreeInsight = str_contains(strtolower($code), 'dependency-tree') || str_contains(strtolower($code), 'critical-request') || !empty($chains);
?>

<?php if (!empty($lhDisplayValue)): ?>
<div class="card mb-3 border-start border-4 border-primary shadow-sm">
    <div class="card-body p-3 text-center">
        <h4 class="text-uppercase text-muted fw-bold small mb-2">Lighthouse Observation</h4>
        <div class="display-5 fw-bold text-primary"><?= htmlspecialchars($lhDisplayValue) ?></div>
    </div>
</div>
<?php endif; ?>

<!-- Critical Request Chains Waterfall Tree -->
<?php if ($isTreeInsight): ?>
<div class="card mb-3 border-start border-4 border-primary shadow-sm">
    <div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="text-primary fw-bold small text-uppercase mb-0">
                <i class="bi bi-diagram-3 me-1"></i> Critical Request Waterfall Tree
            </h4>
            <?php if ($longestChain): ?>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                        <i class="bi bi-clock me-1"></i> Max Duration: <?= round($longestChain['duration'] ?? ($longestChain['transferTime'] ?? 0)) ?> ms
                    </span>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                        <i class="bi bi-link-45deg me-1"></i> Chain Length: <?= (int)($longestChain['length'] ?? 0) ?>
                    </span>
                    <span class="badge bg-light text-dark border">
                        <i class="bi bi-hdd me-1"></i> Transfer: <?= round(($longestChain['transferSize'] ?? 0) / 1024, 1) ?> KiB
                    </span>
                </div>
            <?php endif; ?>
        </div>
        <p class="small text-muted mb-3">
            Critical request chains show resources that are loaded with a high priority and block initial page rendering. Reducing chain depth, preloading assets (<code class="text-dark">&lt;link rel="preload"&gt;</code>), or deferring non-critical styles/scripts directly accelerates Largest Contentful Paint (LCP).
        </p>

        <!-- Recursive Tree View -->
        <div class="bg-light p-3 rounded border font-monospace small">
            <?php
            $renderChainNode = function($nodes, $depth = 0) use (&$renderChainNode) {
                if (!is_array($nodes)) return;
                foreach ($nodes as $nodeKey => $nodeData) {
                    $req = $nodeData['request'] ?? [];
                    $nodeUrl = $nodeData['url'] ?? ($req['url'] ?? (filter_var($nodeKey, FILTER_VALIDATE_URL) ? $nodeKey : ''));
                    $duration = isset($nodeData['navStartToEndTime']) ? (float)$nodeData['navStartToEndTime'] : (isset($req['endTime']) ? round(($req['endTime'] - ($req['startTime'] ?? 0)) * 1000, 1) : 0);
                    $rawTransfer = $nodeData['transferSize'] ?? ($req['transferSize'] ?? 0);
                    $transferSize = round($rawTransfer / 1024, 1);
                    $children = $nodeData['children'] ?? [];
                    $hasChildren = !empty($children);
                    $indentPx = $depth * 24;
                    ?>
                    <div class="py-1.5 border-bottom border-light-subtle d-flex align-items-center justify-content-between flex-wrap gap-2" style="margin-left: <?= $indentPx ?>px;">
                        <div class="d-flex align-items-center text-truncate" style="max-width: 65%;">
                            <span class="text-muted me-2"><?= $depth > 0 ? '└──' : '●' ?></span>
                            <i class="bi bi-file-earmark-code text-primary me-1.5"></i>
                            <?php if ($nodeUrl): ?>
                                <a href="<?= htmlspecialchars($nodeUrl) ?>" target="_blank" class="text-decoration-none text-dark fw-semibold text-truncate" title="<?= htmlspecialchars($nodeUrl) ?>">
                                    <?= htmlspecialchars(basename(parse_url($nodeUrl, PHP_URL_PATH) ?: $nodeUrl)) ?>
                                </a>
                                <span class="text-muted small ms-2 d-none d-md-inline text-truncate" style="max-width: 200px;">(<?= htmlspecialchars(parse_url($nodeUrl, PHP_URL_HOST) ?: '') ?>)</span>
                            <?php else: ?>
                                <span class="text-dark fw-semibold"><?= htmlspecialchars((string)$nodeKey) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex gap-2 align-items-center">
                            <?php if ($duration > 0): ?>
                                <span class="badge bg-white text-dark border"><?= round($duration) ?> ms</span>
                            <?php endif; ?>
                            <?php if ($transferSize > 0): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= $transferSize ?> KiB</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php
                    if ($hasChildren) {
                        $renderChainNode($children, $depth + 1);
                    }
                }
            };
            if (!empty($chains)) {
                $renderChainNode($chains, 0);
            } else {
                echo '<div class="text-muted fst-italic">No chained critical requests or chains structure parsed.</div>';
            }
            ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Lighthouse Table / Opportunity Diagnostic Breakdown -->
<?php if (!empty($lhDetails) && isset($lhDetails['headings']) && !empty($lhDetails['items']) && !$isTreeInsight): 
    $formatLhValue = function($val, $key = '') {
        if (is_null($val) || $val === '') return '<span class="text-muted">—</span>';
        if (is_array($val)) {
            if (isset($val['type']) && $val['type'] === 'url') {
                $urlStr = (string)$val['value'];
                $file = basename(parse_url($urlStr, PHP_URL_PATH) ?: $urlStr);
                return '<a href="' . htmlspecialchars($urlStr) . '" target="_blank" class="text-decoration-none font-monospace small" title="' . htmlspecialchars($urlStr) . '"><i class="bi bi-link-45deg me-1"></i>' . htmlspecialchars($file ?: $urlStr) . '</a>';
            } elseif (isset($val['text'])) {
                return htmlspecialchars($val['text']);
            } elseif (isset($val['url'])) {
                $urlStr = (string)$val['url'];
                $file = basename(parse_url($urlStr, PHP_URL_PATH) ?: $urlStr);
                return '<a href="' . htmlspecialchars($urlStr) . '" target="_blank" class="text-decoration-none font-monospace small" title="' . htmlspecialchars($urlStr) . '">' . htmlspecialchars($file ?: $urlStr) . '</a>';
            }
            return '<span class="small font-monospace">' . htmlspecialchars(json_encode($val)) . '</span>';
        }
        if (is_numeric($val)) {
            $kLower = strtolower($key);
            if (str_contains($kLower, 'byte') || str_contains($kLower, 'size')) {
                if ($val >= 1048576) return '<span class="badge bg-light text-dark border font-monospace">' . round($val / 1048576, 2) . ' MB</span>';
                if ($val >= 1024) return '<span class="badge bg-light text-dark border font-monospace">' . round($val / 1024, 1) . ' KiB</span>';
                return '<span class="badge bg-light text-dark border font-monospace">' . $val . ' B</span>';
            }
            if (str_contains($kLower, 'ms') || str_contains($kLower, 'time') || str_contains($kLower, 'duration') || str_contains($kLower, 'blocking')) {
                if ($val >= 1000) return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle font-monospace">' . round($val / 1000, 2) . ' s</span>';
                return '<span class="badge bg-light text-dark border font-monospace">' . round($val) . ' ms</span>';
            }
            if (str_contains($kLower, 'lifetime') || str_contains($kLower, 'cache')) {
                $seconds = round($val / 1000);
                if ($seconds <= 0) return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">None</span>';
                if ($seconds >= 86400 * 30) return '<span class="badge bg-success-subtle text-success border border-success-subtle">' . round($seconds / 86400) . ' days</span>';
                if ($seconds >= 3600) return '<span class="badge bg-info-subtle text-info border border-info-subtle">' . round($seconds / 3600, 1) . ' hrs</span>';
                return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">' . round($seconds / 60) . ' mins</span>';
            }
            if (str_contains($kLower, 'percent')) {
                return '<span class="badge bg-info-subtle text-info border border-info-subtle font-monospace">' . round($val, 1) . '%</span>';
            }
        }
        if (is_string($val) && filter_var($val, FILTER_VALIDATE_URL)) {
            $file = basename(parse_url($val, PHP_URL_PATH) ?: $val);
            return '<a href="' . htmlspecialchars($val) . '" target="_blank" class="text-decoration-none font-monospace small" title="' . htmlspecialchars($val) . '"><i class="bi bi-link-45deg me-1"></i>' . htmlspecialchars($file ?: $val) . '</a>';
        }
        return htmlspecialchars((string)$val);
    };
?>
<div class="card mb-3 border-start border-4 border-info shadow-sm">
    <div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <h4 class="text-info fw-bold small text-uppercase mb-0">
                <i class="bi bi-table me-1"></i> Audit Resource Inventory & Diagnostics
            </h4>
            <?php if (!empty($lhDetails['overallSavingsBytes'])): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <i class="bi bi-download me-1"></i> Potential Savings: <?= round($lhDetails['overallSavingsBytes'] / 1024, 1) ?> KiB
                </span>
            <?php elseif (!empty($lhDetails['overallSavingsMs'])): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <i class="bi bi-stopwatch me-1"></i> Est. Savings: <?= round($lhDetails['overallSavingsMs']) ?> ms
                </span>
            <?php endif; ?>
        </div>
        <div class="table-responsive bg-white border rounded">
            <table class="table table-sm table-hover table-bordered small mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <?php foreach ($lhDetails['headings'] as $h): ?>
                            <th class="py-2 px-2.5"><?= htmlspecialchars($h['text'] ?? $h['label'] ?? $h['key'] ?? '') ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lhDetails['items'] as $item): ?>
                        <tr>
                            <?php foreach ($lhDetails['headings'] as $h): 
                                $key = $h['key'];
                                $val = $item[$key] ?? '';
                            ?>
                                <td class="py-2 px-2.5"><?= $formatLhValue($val, $key) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Server & Infrastructure Configuration Helper (When Applicable) -->
<?php if ($isInfra): ?>
<div class="card mb-3 border-start border-4 border-secondary shadow-sm">
    <div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="text-secondary fw-bold small text-uppercase mb-0">
                <i class="bi bi-terminal me-1"></i> Server & Infrastructure Configuration Helper
            </h4>
            <span class="badge bg-light text-dark border">Plesk / VPS / Web Server</span>
        </div>
        <p class="small text-muted mb-3">
            Since this is an infrastructure/server configuration issue, apply this fix directly to your web server configuration or hosting panel rather than editing HTML files.
        </p>

        <ul class="nav nav-tabs nav-tabs-sm small mb-2" id="infraTabs-<?= $uniqueId ?>" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active py-1 px-2.5" id="apache-tab-<?= $uniqueId ?>" data-bs-toggle="tab" data-bs-target="#apache-pane-<?= $uniqueId ?>" type="button" role="tab">Apache (.htaccess)</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link py-1 px-2.5" id="nginx-tab-<?= $uniqueId ?>" data-bs-toggle="tab" data-bs-target="#nginx-pane-<?= $uniqueId ?>" type="button" role="tab">Nginx / Plesk</button>
            </li>
        </ul>
        <div class="tab-content small" id="infraTabContent-<?= $uniqueId ?>">
            <div class="tab-pane fade show active" id="apache-pane-<?= $uniqueId ?>" role="tabpanel">
                <?php if ($code === 'uses-text-compression'): ?>
                    <pre class="bg-dark text-white p-2.5 rounded font-monospace small mb-0"><code class="language-apache">&lt;IfModule mod_deflate.c&gt;
  AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css
  AddOutputFilterByType DEFLATE application/javascript application/x-javascript application/json
  AddOutputFilterByType DEFLATE image/svg+xml
&lt;/IfModule&gt;</code></pre>
                <?php elseif ($code === 'uses-long-cache-ttl'): ?>
                    <pre class="bg-dark text-white p-2.5 rounded font-monospace small mb-0"><code class="language-apache">&lt;IfModule mod_expires.c&gt;
  ExpiresActive On
  ExpiresByType text/css "access plus 1 year"
  ExpiresByType application/javascript "access plus 1 year"
  ExpiresByType image/webp "access plus 1 year"
  ExpiresByType image/jpeg "access plus 1 year"
  ExpiresByType font/woff2 "access plus 1 year"
&lt;/IfModule&gt;</code></pre>
                <?php elseif ($code === 'server-response-time'): ?>
                    <div class="bg-light p-2.5 rounded border">
                        <strong class="d-block mb-1 text-dark">Backend TTFB Optimization Checklist:</strong>
                        <ul class="mb-0 ps-3 text-muted">
                            <li>Enable PHP OPcache in Plesk PHP Settings (<code class="text-dark">opcache.enable = 1</code>).</li>
                            <li>Enable Nginx FastCGI Caching or Redis Object Cache for dynamic endpoints.</li>
                            <li>Ensure database queries are indexed and MySQL query execution time is optimized.</li>
                        </ul>
                    </div>
                <?php else: ?>
                    <div class="bg-light p-2.5 rounded border text-muted">
                        Configure HTTP/2 and TLS 1.3 protocol support in Plesk &gt; Apache & Nginx Settings.
                    </div>
                <?php endif; ?>
            </div>
            <div class="tab-pane fade" id="nginx-pane-<?= $uniqueId ?>" role="tabpanel">
                <?php if ($code === 'uses-text-compression'): ?>
                    <pre class="bg-dark text-white p-2.5 rounded font-monospace small mb-0"><code class="language-nginx">gzip on;
gzip_comp_level 5;
gzip_min_length 256;
gzip_proxied any;
gzip_vary on;
gzip_types text/plain text/css application/json application/javascript application/x-javascript image/svg+xml;</code></pre>
                <?php elseif ($code === 'uses-long-cache-ttl'): ?>
                    <pre class="bg-dark text-white p-2.5 rounded font-monospace small mb-0"><code class="language-nginx">location ~* \.(css|js|webp|png|jpg|jpeg|gif|woff2|svg)$ {
    expires 365d;
    add_header Cache-Control "public, no-transform";
}</code></pre>
                <?php else: ?>
                    <div class="bg-light p-2.5 rounded border text-muted">
                        In Plesk VPS: Go to Domains &gt; Hosting Settings &gt; SSL/TLS Support & HTTP/2 Support, and verify Nginx reverse proxy directives.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 3. Technical Context (Toggleable) -->
<?php 
$hasSelector = !empty($issue['selector']);
$technicalDetails = [];
if ($metaJson) {
    $decoded = json_decode($metaJson, true);
    if (is_array($decoded)) {
        foreach ($decoded as $key => $val) {
            if (in_array($key, ['x', 'y', 'width', 'height', 'activeRect', 'occludingRect', 'type', 'headings', 'items', 'chains', 'longestChain', 'details'])) continue;
            if (is_array($val)) {
                if (empty($val)) continue;
                $val = json_encode($val);
            }
            if ($val !== '' && $val !== null) {
                $technicalDetails[$key] = $val;
            }
        }
    }
}
$hasTechnicalContext = $hasSelector || $isHtmlSnippet || !empty($technicalDetails) || ($code === 'heading-order');
?>

<?php if ($hasTechnicalContext): ?>
<div class="d-grid mb-3">
    <button class="btn btn-outline-secondary btn-sm text-uppercase fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#tech-details-<?= $uniqueId ?>">
        <i class="bi bi-gear-fill me-1"></i> Technical Context
    </button>
</div>

<div class="collapse" id="tech-details-<?= $uniqueId ?>">
    <div class="card card-body bg-light border-0 p-3 mb-3">
        
        <!-- Heading Hierarchy Map -->
        <?php if ($code === 'heading-order'): 
            $hierarchy = \App\HeadingMap::getHierarchy($url, $htmlSnippet);
            if ($hierarchy):
        ?>
        <div class="mb-3">
            <label class="text-muted small fw-bold text-uppercase d-block mb-1">Heading Hierarchy Map</label>
            <div class="bg-white p-2 rounded border font-monospace" style="font-size: 0.8rem;">
                <?php foreach ($hierarchy as $h): 
                    $indent = ($h['level'] - 1) * 15; 
                    $isTarget = $h['is_target'];
                    $cClass = $isTarget ? 'text-danger fw-bold' : 'text-dark';
                    $bClass = $isTarget ? 'bg-light border rounded px-1' : '';
                ?>
                    <div class="mb-1 text-truncate" style="margin-left: <?= $indent ?>px;">
                        <span class="badge bg-secondary me-1" style="font-size: 0.65rem;">H<?= $h['level'] ?></span>
                        <span class="<?= $cClass ?> <?= $bClass ?>"><?= htmlspecialchars($h['text']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; endif; ?>

        <!-- Source Code Snippet -->
        <?php if ($isHtmlSnippet): ?>
            <div class="mb-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-1">Source Snippet</label>
                <pre class="bg-dark text-white p-2 rounded mb-0" style="max-height: 200px; overflow: auto;"><code class="language-html"><?= htmlspecialchars($htmlSnippet) ?></code></pre>
            </div>
        <?php endif; ?>

        <!-- Selector (Only shown when selector exists) -->
        <?php if ($hasSelector): ?>
        <div class="mb-3">
            <label class="text-muted small fw-bold text-uppercase d-block mb-1">Selector</label>
            <code class="d-block p-2 bg-white border rounded text-dark overflow-auto"><?= htmlspecialchars($issue['selector']) ?></code>
        </div>
        <?php endif; ?>

        <!-- Raw Metadata -->
        <?php if (!empty($technicalDetails)): ?>
            <div class="mb-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-1">Stored Metadata</label>
                <div class="table-responsive bg-white border rounded p-2">
                    <table class="table table-sm table-borderless mb-0 small">
                        <?php foreach ($technicalDetails as $k => $v): ?>
                            <tr>
                                <td class="text-muted" style="width: 120px;"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $k))) ?>:</td>
                                <td class="fw-bold"><?= htmlspecialchars($v) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- View Source (Only when selector or htmlSnippet exists) -->
        <?php if ($hasSelector || $isHtmlSnippet): ?>
        <div class="d-grid">
            <button class="btn btn-dark btn-sm text-uppercase fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#inspect-<?= $uniqueId ?>" 
                    onclick="loadSource('<?= $uniqueId ?>', '<?= urlencode($url) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
                <i class="bi bi-code-slash me-1"></i> View Source
            </button>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($hasSelector || $isHtmlSnippet): ?>
<div class="collapse" id="inspect-<?= $uniqueId ?>">
    <div class="card card-body p-0 border-0 mb-3 shadow-sm overflow-hidden">
        <div class="bg-dark text-white px-3 py-2 d-flex justify-content-between align-items-center">
            <span class="small fw-bold text-uppercase"><i class="bi bi-code-square me-2" aria-hidden="true"></i> Source Viewer</span>
            <button type="button" class="btn-close btn-close-white" data-bs-toggle="collapse" data-bs-target="#inspect-<?= $uniqueId ?>" aria-label="Close Source Viewer"></button>
        </div>
        <div class="ratio ratio-21x9 bg-white">
            <div id="loader-source-<?= $uniqueId ?>" class="position-absolute top-50 start-50 translate-middle d-none" style="z-index: 10;">
                <div class="spinner-border text-primary" role="status"></div>
            </div>
            <iframe id="iframe-source-<?= $uniqueId ?>" src="about:blank" title="Source" class="border-0" onload="hideLoader('source', '<?= $uniqueId ?>')"></iframe>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
