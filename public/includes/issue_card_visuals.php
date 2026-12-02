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
$uxService = new \App\UxService();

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
$apcaLc = null; $apcaExpected = null; $apcaFontSize = null; $apcaFontWeight = null;
if (str_contains($code, 'color-contrast') || $code === 'apca-contrast') {
    $searchAll = $failureDetails . " " . ($issue['message'] ?? '') . " " . $rawContext;
    if (preg_match('/\bLc[:\s]*(?:of\s*)?(-?[\d\.]+)/i', $searchAll, $apcaMatch)) {
        $apcaLc = (int)round((float)$apcaMatch[1]);
    }
    if (preg_match('/recommended Lc\s*([\d\.]+)/i', $searchAll, $apcaMatch)) {
        $apcaExpected = (int)round((float)$apcaMatch[1]);
    }
    if (preg_match('/for\s*([\d\.]+)px\s*weight\s*(\d+)/i', $searchAll, $apcaMatch)) {
        $apcaFontSize = (int)round((float)$apcaMatch[1]);
        $apcaFontWeight = (int)$apcaMatch[2];
    } elseif (preg_match('/Font:\s*([\d\.]+)px\s*(\w+)/i', $searchAll, $apcaMatch)) {
        $apcaFontSize = (int)round((float)$apcaMatch[1]);
        $apcaFontWeight = $apcaMatch[2];
    }
    if ($code === 'apca-contrast' && preg_match('/passing WCAG 2\.x\s*\(([\d\.]+):1\)/i', $searchAll, $apcaMatch)) {
        $ratio = (float)$apcaMatch[1];
    }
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
if ($code === 'apca-contrast') {
    $failureDetails = 'This text passes WCAG 2.x luminance contrast, but its size and weight fall below the WCAG 3.0 perceptual contrast (APCA) target.';
}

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
    'coga' => ['label' => 'Cognitive & COGA', 'class' => 'bg-info text-dark'],
    'ux' => ['label' => 'UX & Usability', 'class' => 'bg-purple text-white']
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
    elseif (str_starts_with($code, 'ux-') || str_starts_with($code, 'ux_')) $st = 'ux';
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
        } elseif ($st === 'ux') {
            $suggestionsList = $uxService->getSuggestions($code, $decodedMeta);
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
        $isReadingLevel = ($code === 'reading-level-high');
        $isLegacySnippet = str_starts_with(trim($htmlSnippet), 'Grade Level:');
        $fkGrade = $decodedMeta['grade'] ?? ($isLegacySnippet ? trim(str_replace('Grade Level:', '', $htmlSnippet)) : null);
        $fkWords = $decodedMeta['words'] ?? null;
        $fkSentences = $decodedMeta['sentences'] ?? null;
        $sampleText = !empty($decodedMeta['sampleText']) ? $decodedMeta['sampleText'] : (!$isLegacySnippet ? $htmlSnippet : null);
    ?>
        <div class="p-3 border rounded bg-white shadow-sm mb-3">
            <?php if ($isReadingLevel): ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
                    <label class="text-muted small fw-bold text-uppercase d-block mb-0">Evaluated Content Excerpt</label>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <?php if ($fkGrade): ?>
                            <span class="badge bg-warning bg-opacity-25 text-dark border border-warning px-2.5 py-1 fw-semibold">
                                <i class="bi bi-mortarboard-fill me-1 text-secondary"></i> Flesch-Kincaid Grade <?= htmlspecialchars($fkGrade) ?>
                            </span>
                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">
                                Target: &le; 9.0 (Lower Secondary)
                            </span>
                        <?php endif; ?>
                        <?php if ($fkWords): ?>
                            <span class="badge bg-light text-muted border px-2 py-1">
                                <?= htmlspecialchars($fkWords) ?> words &bull; <?= htmlspecialchars($fkSentences ?: 1) ?> sentences
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="fs-6">
                    <?php if ($sampleText): ?>
                        <div class="p-3 bg-light rounded border text-dark font-monospace small" style="white-space: pre-wrap; line-height: 1.6; max-height: 280px; overflow-y: auto;">
                            <?= htmlspecialchars($sampleText) ?>
                        </div>
                    <?php else: ?>
                        <div class="p-3 bg-light rounded border text-muted small fst-italic">
                            <i class="bi bi-info-circle me-1"></i> The overall continuous prose copy on this page was evaluated at Flesch-Kincaid Grade <?= htmlspecialchars($fkGrade ?: '12.7') ?>. Future scans will display the full captured passage excerpt here.
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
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
                } elseif ($code === 'reading-level-high') {
                    $suggestionTitle = 'Readability Recommendations (WCAG 3.1.5)';
                } elseif ($st === 'ux') {
                    $suggestionTitle = 'UX & Usability Recommendation';
                }
                ?>
                <div class="mt-3 p-3 bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded d-flex align-items-start">
                    <i class="bi bi-magic fs-4 me-3 mt-1"></i>
                    <div class="w-100">
                        <strong class="d-block small text-uppercase fw-bold text-success text-opacity-75 mb-1"><?= $suggestionTitle ?></strong>
                        <div class="fs-6 fw-medium text-dark">
                            <?php if (count($suggestionsList) > 1): ?>
                                <ul class="mb-0 ps-3">
                                    <?php foreach ($suggestionsList as $sug): ?>
                                        <li class="mb-1"><?= htmlspecialchars($sug) ?></li>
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
    <?php elseif (($code === 'COGA_G2_HEADING_SKIP' && !empty($decodedMeta['previous'])) || ($code === 'heading-order' && !empty($decodedMeta['headingContext']['current']))):
        $hPrev = $decodedMeta['headingContext']['previous'] ?? ($decodedMeta['previous'] ?? null);
        $hCurr = $decodedMeta['headingContext']['current'] ?? ($decodedMeta['current'] ?? null);
    ?>
        <div class="card bg-light border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-2">Heading Hierarchy Skip (Rendered DOM)</label>
                <div class="d-flex align-items-center gap-2 flex-wrap bg-white p-2.5 rounded border small">
                    <?php if ($hPrev): ?>
                        <span class="badge bg-secondary"><?= htmlspecialchars($hPrev['tag']) ?></span>
                        <span class="text-muted">&ldquo;<?= htmlspecialchars($hPrev['text']) ?>&rdquo;</span>
                        <i class="bi bi-arrow-right text-danger mx-1"></i>
                    <?php else: ?>
                        <span class="text-muted fst-italic">Document start</span>
                        <i class="bi bi-arrow-right text-danger mx-1"></i>
                    <?php endif; ?>
                    <span class="badge bg-danger"><?= htmlspecialchars($hCurr['tag']) ?></span>
                    <span class="text-dark fw-bold">&ldquo;<?= htmlspecialchars($hCurr['text']) ?>&rdquo;</span>
                </div>
            </div>
        </div>
    <?php elseif (false): ?>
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
    <?php elseif (str_contains($code, 'WALL_OF_TEXT')): 
        $wotWords = $decodedMeta['wordCount'] ?? null;
        if (!$wotWords && preg_match('/\((\d+)\s*words?\)/i', $failureDetails . ' ' . ($issue['message'] ?? ''), $wm)) {
            $wotWords = (int)$wm[1];
        }
        $wotWords = $wotWords ?: 150;
        $wotCopy = $decodedMeta['paragraphCopy'] ?? ($decodedMeta['sampleText'] ?? ($decodedMeta['excerpt'] ?? ''));
        if (empty($wotCopy) && !empty($htmlSnippet) && $htmlSnippet !== '<p></p>' && $htmlSnippet !== '<p>') {
            $wotCopy = trim(strip_tags($htmlSnippet));
        }
        $wotExcess = max(0, $wotWords - 150);
        $readTimeSec = max(1, (int)round(($wotWords / 200) * 60));
    ?>
        <div class="card border-0 shadow-sm mb-3" style="background: #f8fafc; border-left: 4px solid #0dcaf0 !important;">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
                    <label class="text-muted small fw-bold text-uppercase d-block mb-0">
                        <i class="bi bi-fonts me-1 text-info"></i> Cognitive Readability &bull; Paragraph Density
                    </label>
                    <div class="d-flex align-items-center gap-1.5 flex-wrap">
                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2.5 py-1 fw-bold">
                            <?= (int)$wotWords ?> words
                        </span>
                        <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">
                            Threshold: &le; 150 words <?= $wotExcess > 0 ? "(+{$wotExcess} over limit)" : "" ?>
                        </span>
                        <span class="badge bg-light text-muted border px-2 py-1">
                            Est. Reading Time: ~<?= $readTimeSec ?>s
                        </span>
                    </div>
                </div>

                <div class="fs-6 mt-2">
                    <label class="text-muted small fw-semibold text-uppercase d-block mb-1">Evaluated Paragraph Copy</label>
                    <?php if (!empty($wotCopy)): ?>
                        <div class="p-3 bg-white rounded border text-dark small" style="line-height: 1.6; border-left: 3px solid #0dcaf0 !important;">
                            <i class="bi bi-quote text-muted fs-5 d-block mb-1"></i>
                            <div class="fst-italic"><?= nl2br(htmlspecialchars($wotCopy)) ?></div>
                        </div>
                    <?php else: ?>
                        <div class="p-3 bg-white rounded border text-muted small fst-italic">
                            <i class="bi bi-info-circle me-1 text-info"></i>
                            The target paragraph contains <strong><?= (int)$wotWords ?> words</strong> without structural breaks. <em>(Paragraph copy was not recorded during this earlier scan run. Re-scanning this page will automatically extract and display the paragraph copy here).</em>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="mt-2.5 small text-muted d-flex align-items-center gap-2">
                    <i class="bi bi-lightbulb text-warning"></i>
                    <span><strong>COGA Usable Recommendation:</strong> Break content into shorter 2-3 sentence chunks, add subheadings, or use bullet lists to reduce cognitive fatigue.</span>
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

<!-- 2. Visual Evidence (Screenshots, Maps, Contrast, UX Simulators) -->
<!-- These remain prominent as they provide immediate visual proof -->

<!-- UX & Usability Heuristics Visual Evidence & Simulators -->
<?php if ($st === 'ux' || str_starts_with($code, 'ux-')): ?>
    <?php if ($code === 'ux-password-toggle-missing'): 
        $pwdId = $decodedMeta['id'] ?? 'password';
    ?>
    <div class="card mb-3 border-start border-4 border-purple shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-purple fw-bold small text-uppercase mb-0">
                    <i class="bi bi-eye-slash-fill me-1"></i> Interactive UX Simulator: Password Visibility Toggle
                </h4>
                <span class="badge bg-purple-subtle text-purple border border-purple-subtle">NN/g & Baymard Standard</span>
            </div>
            <p class="small text-muted mb-3">
                Masking passwords by default increases error rates on mobile and complex passwords by up to 30%. Providing an accessible show/hide toggle allows users to verify typos without compromising security.
            </p>

            <div class="row g-3 align-items-center mb-3">
                <!-- Problem: Blind Entry -->
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="small text-muted fw-bold text-uppercase mb-0">Current Pattern (Blind Entry)</label>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">High Typo Risk</span>
                        </div>
                        <div class="input-group input-group-sm mb-2">
                            <input type="password" class="form-control font-monospace" value="P@ssw0rd123!" readonly disabled>
                        </div>
                        <small class="text-muted d-block"><i class="bi bi-x-circle text-danger me-1"></i> User cannot verify masked input, increasing failed logins.</small>
                    </div>
                </div>

                <!-- Solution: Interactive Simulator -->
                <div class="col-md-6">
                    <div class="p-3 bg-white rounded border border-success border-opacity-50 shadow-sm">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="small text-success fw-bold text-uppercase mb-0">Recommended Pattern (Interactive)</label>
                            <span class="badge bg-success-subtle text-success border border-success-subtle js-pwd-toggle-status-<?= $uniqueId ?>">Masked</span>
                        </div>
                        <div class="input-group input-group-sm mb-2">
                            <input type="password" class="form-control font-monospace js-pwd-input-<?= $uniqueId ?>" value="P@ssw0rd123!" readonly>
                            <button class="btn btn-outline-secondary js-pwd-toggle-btn-<?= $uniqueId ?>" type="button" title="Toggle password visibility" onclick="
                                const inp = document.querySelector('.js-pwd-input-<?= $uniqueId ?>');
                                const icon = this.querySelector('i');
                                const badge = document.querySelector('.js-pwd-toggle-status-<?= $uniqueId ?>');
                                if (inp.type === 'password') {
                                    inp.type = 'text';
                                    icon.className = 'bi bi-eye-fill text-primary';
                                    badge.textContent = 'Visible';
                                    badge.className = 'badge bg-primary text-white';
                                } else {
                                    inp.type = 'password';
                                    icon.className = 'bi bi-eye-slash';
                                    badge.textContent = 'Masked';
                                    badge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                                }
                            ">
                                <i class="bi bi-eye-slash"></i>
                            </button>
                        </div>
                        <small class="text-muted d-block"><i class="bi bi-hand-index-thumb text-success me-1"></i> Click the eye icon to test show/hide behavior.</small>
                    </div>
                </div>
            </div>

            <div class="p-2.5 bg-light rounded border font-monospace small">
                <div class="text-muted fw-bold text-uppercase mb-1" style="font-size: 0.75rem;">Accessible Implementation Snippet</div>
                <pre class="mb-0 text-dark" style="white-space: pre-wrap; font-size: 0.8rem;"><code>&lt;div class="input-group"&gt;
  &lt;input type="password" id="<?= htmlspecialchars($pwdId) ?>" class="form-control" name="password" autocomplete="current-password"&gt;
  &lt;button class="btn btn-outline-secondary" type="button" aria-label="Show password" onclick="
    const p = document.getElementById('<?= htmlspecialchars($pwdId) ?>');
    p.type = p.type === 'password' ? 'text' : 'password';
  "&gt;
    &lt;i class="bi bi-eye" aria-hidden="true"&gt;&lt;/i&gt;
  &lt;/button&gt;
&lt;/div&gt;</code></pre>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-inputmode-missing'): 
        $targetMode = $decodedMeta['recommendedInputmode'] ?? 'numeric';
        $field = $decodedMeta['fieldName'] ?? 'Input';
    ?>
    <div class="card mb-3 border-start border-4 border-purple shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-purple fw-bold small text-uppercase mb-0">
                    <i class="bi bi-phone-fill me-1"></i> Mobile UX Simulator: Virtual Soft Keyboard
                </h4>
                <span class="badge bg-purple-subtle text-purple border border-purple-subtle">Mobile Usability Standard</span>
            </div>
            <p class="small text-muted mb-3">
                Mobile browsers select their virtual keyboard layout based on the <code>inputmode</code> attribute. Without <code>inputmode="<?= htmlspecialchars($targetMode) ?>"</code>, mobile users are forced to toggle keyboard modes manually, slowing input and increasing checkout abandonment.
            </p>

            <div class="row g-3 mb-3">
                <!-- Full QWERTY Keyboard Mockup -->
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted fw-bold text-uppercase">Current (Without inputmode)</span>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Mode Switching Friction</span>
                        </div>
                        <div class="text-center p-2 bg-white rounded border mb-2 font-monospace text-muted small" style="letter-spacing: 2px;">
                            [ Q W E R T Y U I O P ]<br>
                            [ A S D F G H J K L ]<br>
                            [ ?123 ] [ Z X C V B N M ] [ ⌫ ]
                        </div>
                        <small class="text-muted d-block"><i class="bi bi-arrow-right-circle text-danger me-1"></i> Requires tapping <code>?123</code> before entering numeric data.</small>
                    </div>
                </div>

                <!-- Numeric Keypad Mockup -->
                <div class="col-md-6">
                    <div class="p-3 bg-white rounded border border-success border-opacity-50 shadow-sm h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-success fw-bold text-uppercase">Recommended: inputmode="<?= htmlspecialchars($targetMode) ?>"</span>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Instant Numeric Pad</span>
                        </div>
                        <div class="text-center p-2 bg-light rounded border mb-2 font-monospace text-dark fw-bold" style="letter-spacing: 6px;">
                            [ 1 ] [ 2 ] [ 3 ]<br>
                            [ 4 ] [ 5 ] [ 6 ]<br>
                            [ 7 ] [ 8 ] [ 9 ]<br>
                            [ + ] [ 0 ] [ ⌫ ]
                        </div>
                        <small class="text-muted d-block"><i class="bi bi-check-circle-fill text-success me-1"></i> Instantly presents thumb-friendly digits on iOS and Android.</small>
                    </div>
                </div>
            </div>

            <div class="p-2.5 bg-light rounded border font-monospace small">
                <span class="text-muted fw-bold text-uppercase me-2" style="font-size: 0.75rem;">Actionable Fix:</span>
                <code>&lt;input type="text" name="<?= htmlspecialchars($field) ?>" <strong>inputmode="<?= htmlspecialchars($targetMode) ?>"</strong> pattern="[0-9]*"&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-paste-disabled'): 
        $field = $decodedMeta['fieldName'] ?? 'Input';
    ?>
    <div class="card mb-3 border-start border-4 border-danger shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-danger fw-bold small text-uppercase mb-0">
                    <i class="bi bi-clipboard-x-fill me-1"></i> Security & Usability Risk: Clipboard Paste Blocked
                </h4>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">NIST SP 800-63B Violation</span>
            </div>
            <p class="small text-muted mb-3">
                Blocking clipboard paste is an anti-pattern. NIST, OWASP, and the UK NCSC specifically mandate allowing paste because blocking it breaks password managers (e.g. 1Password, Bitwarden, Apple Keychain) and forces users to create short, insecure passwords.
            </p>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="p-3 bg-danger bg-opacity-10 border border-danger border-opacity-25 rounded h-100">
                        <div class="fw-bold text-danger mb-1"><i class="bi bi-x-circle-fill me-1"></i> Blocked Behavior Detected</div>
                        <div class="small text-dark mb-2">Field <code><?= htmlspecialchars($field) ?></code> intercepts the <code>paste</code> event or specifies <code>onpaste="return false;"</code>.</div>
                        <ul class="small text-muted mb-0 ps-3">
                            <li>Breaks password manager autofill and multi-factor codes</li>
                            <li>Dramatically increases customer typo errors on complex keys</li>
                        </ul>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-success bg-opacity-10 border border-success border-opacity-25 rounded h-100">
                        <div class="fw-bold text-success mb-1"><i class="bi bi-check-circle-fill me-1"></i> Recommended Remediation</div>
                        <div class="small text-dark mb-2">Permit native clipboard operations without restriction:</div>
                        <div class="bg-white p-2 rounded border font-monospace small text-dark">
                            Remove <code>onpaste="return false;"</code><br>
                            Remove <code>e.preventDefault()</code> inside paste listener
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-placeholder-as-label'): 
        $ph = $decodedMeta['placeholder'] ?? 'Placeholder text';
        $field = $decodedMeta['fieldName'] ?? 'field';
    ?>
    <div class="card mb-3 border-start border-4 border-warning shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-warning-emphasis fw-bold small text-uppercase mb-0">
                    <i class="bi bi-card-text me-1"></i> Form Ergonomics: Vanishing Placeholder vs Floating Label
                </h4>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">NN/g Cognitive Guideline</span>
            </div>
            <p class="small text-muted mb-3">
                Using placeholders as the sole label strains short-term working memory. As soon as the user starts typing, the placeholder disappears, leaving them unable to verify whether they entered data in the correct field.
            </p>

            <div class="row g-3 mb-3">
                <!-- Flawed pattern -->
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted fw-bold text-uppercase">Current (Disappearing)</span>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Vanishes on Input</span>
                        </div>
                        <div class="mb-2">
                            <input type="text" class="form-control form-control-sm" value="User typed content..." disabled>
                        </div>
                        <small class="text-danger d-block"><i class="bi bi-x-circle me-1"></i> "<?= htmlspecialchars($ph) ?>" has vanished completely!</small>
                    </div>
                </div>

                <!-- Persistent Floating Label -->
                <div class="col-md-6">
                    <div class="p-3 bg-white rounded border border-success border-opacity-50 shadow-sm h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-success fw-bold text-uppercase">Recommended (Persistent Label)</span>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Always Visible</span>
                        </div>
                        <div class="form-floating mb-2">
                            <input type="text" class="form-control form-control-sm" id="demo-float-<?= $uniqueId ?>" value="User typed content..." readonly>
                            <label for="demo-float-<?= $uniqueId ?>" class="text-success fw-semibold" style="font-size: 0.75rem;"><?= htmlspecialchars($ph) ?></label>
                        </div>
                        <small class="text-success d-block"><i class="bi bi-check-circle-fill me-1"></i> Label floats up and stays persistently legible.</small>
                    </div>
                </div>
            </div>

            <div class="p-2.5 bg-light rounded border font-monospace small">
                <span class="text-muted fw-bold text-uppercase me-2" style="font-size: 0.75rem;">Bootstrap Floating Label Pattern:</span>
                <code>&lt;div class="form-floating"&gt;&lt;input class="form-control" id="f1" placeholder="<?= htmlspecialchars($ph) ?>"&gt;&lt;label for="f1"&gt;<?= htmlspecialchars($ph) ?>&lt;/label&gt;&lt;/div&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-target-touch-size'): 
        $w = (int)($decodedMeta['width'] ?? 16);
        $h = (int)($decodedMeta['height'] ?? 16);
        $label = $decodedMeta['text'] ?? 'Control';
    ?>
    <div class="card mb-3 border-start border-4 border-warning shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-warning-emphasis fw-bold small text-uppercase mb-0">
                    <i class="bi bi-hand-index-thumb-fill me-1"></i> Touch Ergonomics: Target Scale & Tap Boundary
                </h4>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">WCAG 2.5.8 & Apple HIG</span>
            </div>
            <p class="small text-muted mb-3">
                Small touch controls cause frequent mis-taps ("fat-finger errors") on mobile touchscreens. Elements should meet at least 24×24px (WCAG 2.5.8 Minimum) and ideally 44×44px (WCAG AAA & Apple HIG comfort target).
            </p>

            <div class="row align-items-center g-3 mb-3">
                <div class="col-md-5 text-center">
                    <div class="p-4 bg-light rounded border d-inline-flex flex-column align-items-center justify-content-center" style="min-width: 180px;">
                        <div class="position-relative d-flex align-items-center justify-content-center" style="width: 88px; height: 88px; border: 2px dashed #198754; border-radius: 50%; background: rgba(25, 135, 84, 0.05);">
                            <!-- 44x44 Ring -->
                            <span class="position-absolute top-0 start-50 translate-middle-x badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.65rem; top: -10px;">44px (Comfort)</span>
                            <!-- 24x24 Ring -->
                            <div class="position-relative d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; border: 1.5px dashed #ffc107; border-radius: 50%; background: rgba(255, 193, 7, 0.1);">
                                <!-- Actual Target -->
                                <div class="bg-danger text-white rounded d-flex align-items-center justify-content-center fw-bold shadow-sm" style="width: <?= max(12, min(36, $w * 1.5)) ?>px; height: <?= max(12, min(36, $h * 1.5)) ?>px; font-size: 0.65rem;" title="Measured: <?= $w ?>×<?= $h ?>px">
                                    <?= $w ?>px
                                </div>
                            </div>
                        </div>
                        <small class="text-muted mt-2 fw-semibold">Target Size Comparison</small>
                    </div>
                </div>
                <div class="col-md-7">
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <span class="display-6 fw-bold text-danger"><?= $w ?>×<?= $h ?>px</span>
                        <div class="small">
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle d-block mb-1">Below 24×24px Minimum</span>
                            <span class="text-muted">Target requires <strong class="text-dark">+<?= max(0, 44 - $w) ?>px</strong> to reach 44×44px comfort zone</span>
                        </div>
                    </div>
                    <div class="p-2.5 bg-light rounded border font-monospace small">
                        <span class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.75rem;">CSS Quick Fix:</span>
                        <code>padding: 10px 14px; min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center;</code>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-deceptive-asymmetry' || $code === 'ux-asymmetric-cta'): 
        $aff = $decodedMeta['affirmativeText'] ?? 'Accept All';
        $dec = $decodedMeta['declineText'] ?? 'Decline';
    ?>
    <div class="card mb-3 border-start border-4 border-danger shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-danger fw-bold small text-uppercase mb-0">
                    <i class="bi bi-shuffle me-1"></i> Ethical UX: Choice Architecture & Visual Prominence Disparity
                </h4>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">EU DSA & FTC Dark Pattern Rule</span>
            </div>
            <p class="small text-muted mb-3">
                Asymmetric choice architecture (visual interference) steers users away from neutral decisions by artificially demoting decline options into faint, low-contrast, unstyled links. Regulations mandate that declining must be as visually clear and prominent as accepting.
            </p>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border text-center h-100">
                        <span class="small text-danger fw-bold text-uppercase d-block mb-2">Current Imbalance (Deceptive Pattern)</span>
                        <div class="p-3 bg-white rounded border d-flex flex-column align-items-center gap-2">
                            <button class="btn btn-primary fw-bold px-4 shadow-sm" disabled><?= htmlspecialchars($aff) ?></button>
                            <a href="javascript:void(0)" class="text-muted text-decoration-none small opacity-50" style="font-size: 0.75rem; pointer-events: none;"><?= htmlspecialchars($dec) ?></a>
                        </div>
                        <small class="text-danger d-block mt-2"><i class="bi bi-x-circle me-1"></i> Decline choice hidden or styled to discourage clicking.</small>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-white rounded border border-success border-opacity-50 shadow-sm text-center h-100">
                        <span class="small text-success fw-bold text-uppercase d-block mb-2">Remediated (Equal Visual Weight)</span>
                        <div class="p-3 bg-light rounded border d-flex align-items-center justify-content-center gap-3 flex-wrap">
                            <button class="btn btn-primary fw-bold px-3" disabled><?= htmlspecialchars($aff) ?></button>
                            <button class="btn btn-outline-secondary fw-semibold px-3" disabled><?= htmlspecialchars($dec) ?></button>
                        </div>
                        <small class="text-success d-block mt-2"><i class="bi bi-check-circle-fill me-1"></i> Balanced button styling ensures fair choice agency.</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-scroll-escape-missing'): 
        $sHeight = (int)($decodedMeta['scrollHeight'] ?? 3000);
        $viewports = max(2, round($sHeight / 800));
    ?>
    <div class="card mb-3 border-start border-4 border-info shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-info fw-bold small text-uppercase mb-0">
                    <i class="bi bi-arrow-down-up me-1"></i> Wayfinding: Vertical Scroll Fatigue & Navigation Escape
                </h4>
                <span class="badge bg-info-subtle text-info border border-info-subtle">Wayfinding Heuristic</span>
            </div>
            <p class="small text-muted mb-3">
                On pages deeper than 2,000px (~<?= $viewports ?> viewports), users face significant fatigue returning to navigation menus, search bars, or shopping carts unless persistent sticky headers or floating "Back to Top" triggers are present.
            </p>

            <div class="row align-items-center g-3 mb-3">
                <div class="col-md-5">
                    <div class="p-3 bg-light rounded border text-center">
                        <div class="display-6 fw-bold text-primary mb-0"><?= number_format($sHeight) ?>px</div>
                        <div class="small text-muted fw-semibold">Measured Document Height</div>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle mt-1">~<?= $viewports ?> Screen Viewports</span>
                    </div>
                </div>
                <div class="col-md-7">
                    <div class="d-flex flex-column gap-2">
                        <div class="p-2 bg-white rounded border small d-flex align-items-center">
                            <i class="bi bi-pin-angle-fill text-primary fs-5 me-2"></i>
                            <div>
                                <strong>Sticky Header Fix:</strong> Add <code>position: sticky; top: 0; z-index: 1020;</code> to your main navigation bar.
                            </div>
                        </div>
                        <div class="p-2 bg-white rounded border small d-flex align-items-center">
                            <i class="bi bi-arrow-up-circle-fill text-success fs-5 me-2"></i>
                            <div>
                                <strong>Back-to-Top Button:</strong> Add a floating trigger (<code>position: fixed; bottom: 24px; right: 24px;</code>) activating after scrolling.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-false-affordance'): 
        $text = $decodedMeta['text'] ?? 'Element';
    ?>
    <div class="card mb-3 border-start border-4 border-warning shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-warning-emphasis fw-bold small text-uppercase mb-0">
                    <i class="bi bi-cursor-fill me-1"></i> Cognitive Ergonomics: False Affordance (Dead Click Risk)
                </h4>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Dead Click Diagnostic</span>
            </div>
            <p class="small text-muted mb-3">
                This element has a pointer cursor (<code>cursor: pointer</code>) or button-like hover styles, but lacks interactive semantics (no <code>href</code>, <code>onclick</code>, or button role). Users click multiple times expecting action, assuming the site is broken.
            </p>

            <div class="row g-3 mb-2">
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <strong class="d-block text-dark small text-uppercase mb-1">Option 1: If Not Clickable</strong>
                        <p class="small text-muted mb-2">Remove interactive styling so users do not mistake it for a button.</p>
                        <code class="small text-dark">cursor: default;</code>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <strong class="d-block text-dark small text-uppercase mb-1">Option 2: If Meant to Be Interactive</strong>
                        <p class="small text-muted mb-2">Convert the element to a semantic interactive control.</p>
                        <code class="small text-dark">&lt;button type="button"&gt;...&lt;/button&gt;</code> or <code>&lt;a href="..."&gt;</code>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-external-link-cue'): 
        $dest = $decodedMeta['destination'] ?? 'external domain';
    ?>
    <div class="card mb-3 border-start border-4 border-info shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-info fw-bold small text-uppercase mb-0">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Navigation Heuristic: External Window Indicator Cue
                </h4>
                <span class="badge bg-info-subtle text-info border border-info-subtle">Wayfinding Standard</span>
            </div>
            <p class="small text-muted mb-3">
                Links pointing to external websites (<code><?= htmlspecialchars($dest) ?></code>) that open in new tabs should provide visual and screen-reader cues so users are not disoriented when leaving the site.
            </p>

            <div class="p-3 bg-light rounded border mb-2 font-monospace small">
                <span class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.75rem;">Recommended Accessible Markup:</span>
                <code>&lt;a href="..." target="_blank" rel="noopener noreferrer"&gt;
  Link Text &lt;i class="bi bi-box-arrow-up-right ms-1 text-primary" aria-hidden="true"&gt;&lt;/i&gt;
  &lt;span class="visually-hidden"&gt;(opens in a new window)&lt;/span&gt;
&lt;/a&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-prechecked-consent'): 
        $cbField = $decodedMeta['field'] ?? 'Consent';
    ?>
    <div class="card mb-3 border-start border-4 border-danger shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-danger fw-bold small text-uppercase mb-0">
                    <i class="bi bi-check-square-fill me-1"></i> Ethical UX & Privacy: Pre-Selected Consent Checkbox
                </h4>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">GDPR Art. 4(11) & ICO Rule</span>
            </div>
            <p class="small text-muted mb-3">
                Pre-selected checkboxes for newsletters, marketing communications, or add-ons violate GDPR, UK DPA, and consumer protection guidelines. Consent must be a freely given, affirmative, opt-in choice.
            </p>

            <div class="row g-3 mb-2">
                <div class="col-md-6">
                    <div class="p-3 bg-danger bg-opacity-10 rounded border border-danger border-opacity-25 h-100">
                        <strong class="text-danger small fw-bold text-uppercase d-block mb-1">Non-Compliant (Default Checked)</strong>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" checked disabled>
                            <label class="form-check-label text-dark small">Send me marketing promotions and partner updates</label>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-success bg-opacity-10 rounded border border-success border-opacity-25 h-100">
                        <strong class="text-success small fw-bold text-uppercase d-block mb-1">Compliant (Explicit Opt-In)</strong>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" disabled>
                            <label class="form-check-label text-dark small">Send me marketing promotions and partner updates</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-confirmshaming'): 
        $shameText = $decodedMeta['text'] ?? 'No thanks';
    ?>
    <div class="card mb-3 border-start border-4 border-danger shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-danger fw-bold small text-uppercase mb-0">
                    <i class="bi bi-chat-square-quote-fill me-1"></i> Ethical UX: Confirmshaming Copy Neutralizer
                </h4>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Dark Pattern Heuristic</span>
            </div>
            <p class="small text-muted mb-3">
                Confirmshaming uses guilt or emotional manipulation to shame users into opting in (e.g. "No thanks, I hate saving money"). It damages brand sentiment and violates fair choice regulations.
            </p>

            <div class="row g-3 mb-2">
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <span class="text-danger small fw-bold text-uppercase d-block mb-1">Manipulative Copy Detected</span>
                        <div class="p-2 bg-white rounded border text-danger font-monospace small">"<?= htmlspecialchars($shameText) ?>"</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-white rounded border border-success border-opacity-50 shadow-sm h-100">
                        <span class="text-success small fw-bold text-uppercase d-block mb-1">Respectful Neutral Alternatives</span>
                        <div class="d-flex gap-2 flex-wrap">
                            <span class="badge bg-light text-dark border">"No thanks"</span>
                            <span class="badge bg-light text-dark border">"Maybe later"</span>
                            <span class="badge bg-light text-dark border">"Skip for now"</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-modal-escape-missing'): ?>
    <div class="card mb-3 border-start border-4 border-danger shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-danger fw-bold small text-uppercase mb-0">
                    <i class="bi bi-x-octagon-fill me-1"></i> User Freedom & Safety: Modal Dismissal Trap
                </h4>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Nielsen Heuristic #3</span>
            </div>
            <p class="small text-muted mb-3">
                Users feel trapped inside overlay dialogs or popups if they cannot immediately locate a visible, high-contrast close button. Modals must provide an accessible close button and dismiss on Escape key press.
            </p>
            <div class="p-2.5 bg-light rounded border font-monospace small">
                <code>&lt;button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close dialog"&gt;&lt;/button&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-destructive-unconfirmed'): 
        $act = $decodedMeta['actionLabel'] ?? 'Destructive Action';
    ?>
    <div class="card mb-3 border-start border-4 border-warning shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-warning-emphasis fw-bold small text-uppercase mb-0">
                    <i class="bi bi-shield-exclamation me-1"></i> Action Safety: Unconfirmed Destructive Action
                </h4>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Nielsen Heuristic #5</span>
            </div>
            <p class="small text-muted mb-3">
                Permanent or catastrophic actions (e.g. "<?= htmlspecialchars($act) ?>") should require explicit confirmation via a modal dialog or two-step safeguard to prevent accidental data loss.
            </p>
            <div class="p-2.5 bg-light rounded border font-monospace small">
                <code>&lt;button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#confirmModal"&gt;<?= htmlspecialchars($act) ?>&lt;/button&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-autocomplete-missing'): 
        $token = $decodedMeta['recommendedAutocomplete'] ?? 'email';
        $field = $decodedMeta['field'] ?? 'input';
    ?>
    <div class="card mb-3 border-start border-4 border-purple shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-purple fw-bold small text-uppercase mb-0">
                    <i class="bi bi-lightning-charge-fill me-1"></i> Form Usability: Browser Autofill Acceleration
                </h4>
                <span class="badge bg-purple-subtle text-purple border border-purple-subtle">WCAG 1.3.5 & HTML5</span>
            </div>
            <p class="small text-muted mb-3">
                Without <code>autocomplete="<?= htmlspecialchars($token) ?>"</code>, modern browsers cannot autofill contact, identity, or address details. Standard autocomplete tokens reduce form completion time by ~70% and eliminate manual typing errors.
            </p>
            <div class="p-2.5 bg-light rounded border font-monospace small">
                <span class="text-muted fw-bold text-uppercase d-block mb-1" style="font-size: 0.75rem;">Actionable Fix:</span>
                <code>&lt;input type="text" name="<?= htmlspecialchars($field) ?>" <strong>autocomplete="<?= htmlspecialchars($token) ?>"</strong>&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-active-nav-missing'): ?>
    <div class="card mb-3 border-start border-4 border-purple shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-purple fw-bold small text-uppercase mb-0">
                    <i class="bi bi-compass-fill me-1"></i> Wayfinding: "You Are Here" Active Navigation Indicator
                </h4>
                <span class="badge bg-purple-subtle text-purple border border-purple-subtle">Wayfinding Heuristic</span>
            </div>
            <p class="small text-muted mb-3">
                Navigation menus must clearly indicate which page or section the user is currently viewing using both visual styling (<code>.active</code>) and semantic attributes (<code>aria-current="page"</code>).
            </p>
            <div class="p-2.5 bg-light rounded border font-monospace small">
                <code>&lt;a class="nav-link active" href="/current-page" <strong>aria-current="page"</strong>&gt;Current Page&lt;/a&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-inline-help-missing'): ?>
    <div class="card mb-3 border-start border-4 border-purple shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-purple fw-bold small text-uppercase mb-0">
                    <i class="bi bi-question-circle-fill me-1"></i> Form Guidance: Inline Constraint Assistance
                </h4>
                <span class="badge bg-purple-subtle text-purple border border-purple-subtle">Error Prevention Heuristic</span>
            </div>
            <p class="small text-muted mb-3">
                Fields with formatting requirements (dates, security codes, postal codes) should provide persistent inline guidance or format examples directly beneath the input.
            </p>
            <div class="p-2.5 bg-light rounded border font-monospace small">
                <code>&lt;div class="form-text text-muted" id="help-block"&gt;Format: DD/MM/YYYY or 8-16 characters with at least one number.&lt;/div&gt;</code>
            </div>
        </div>
    </div>

    <?php elseif ($code === 'ux-search-echo-missing'): ?>
    <div class="card mb-3 border-start border-4 border-purple shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h4 class="text-purple fw-bold small text-uppercase mb-0">
                    <i class="bi bi-search me-1"></i> Orientation Heuristic: Search Query Echo & Result Count
                </h4>
                <span class="badge bg-purple-subtle text-purple border border-purple-subtle">Wayfinding Heuristic</span>
            </div>
            <p class="small text-muted mb-3">
                Search result pages must prominently echo back the active query term and total matched results (e.g. <em>"Showing 24 results for 'widgets'"</em>) to anchor user context.
            </p>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>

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
<?php elseif (($fgColor && $bgColor) || str_contains($code, 'color-contrast') || $code === 'apca-contrast'): ?>
<div class="card mb-3 border-start border-4 border-warning shadow-sm">
    <div class="card-body p-3">
        <h4 class="text-muted small fw-bold text-uppercase mb-2"><?= $code === 'apca-contrast' ? 'WCAG 3.0 Perceptual Contrast Analysis (APCA)' : 'Contrast Analysis' ?></h4>
        <?php if ($code === 'apca-contrast'): ?>
        <div class="row align-items-center">
            <?php if ($fgColor && $bgColor): ?>
            <div class="col-md-5">
                <div class="p-3 border rounded d-flex align-items-center justify-content-center shadow-sm" style="background-color: <?= htmlspecialchars($bgColor) ?>; color: <?= htmlspecialchars($fgColor) ?>; min-height: 80px;">
                    <span class="fs-5 fw-bold"><?= htmlspecialchars(mb_substr(strip_tags($htmlSnippet), 0, 40) ?: 'Sample Text') ?></span>
                </div>
            </div>
            <?php endif; ?>
            <div class="<?= ($fgColor && $bgColor) ? 'col-md-7 mt-2 mt-md-0' : 'col-12' ?>">
                <div class="d-flex flex-wrap align-items-baseline gap-2 mb-1">
                    <span class="display-6 fw-bold mb-0 text-warning">
                        <?= $apcaLc !== null ? 'Lc ' . abs($apcaLc) : 'APCA' ?>
                    </span>
                    <?php if ($apcaExpected !== null): ?>
                        <span class="text-muted small fw-semibold">(Target: Lc <?= $apcaExpected ?>)</span>
                    <?php endif; ?>
                    <?php if ($ratio !== null): ?>
                        <span class="badge bg-success-subtle text-success border">Passes WCAG 2.x (<?= $ratio ?>:1)</span>
                    <?php endif; ?>
                </div>
                <div class="small text-warning-emphasis fw-semibold mb-1">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i> Below WCAG 3.0 Perceptual Contrast Threshold (Supplemental)
                </div>
                <div class="font-monospace small text-muted">
                    <?php if ($apcaFontSize !== null): ?>
                        Font: <?= htmlspecialchars((string)$apcaFontSize) ?>px (weight <?= htmlspecialchars((string)$apcaFontWeight) ?>)
                    <?php endif; ?>
                    <?php if ($fgColor && $bgColor): ?>
                        <?= $apcaFontSize !== null ? ' | ' : '' ?>FG: <?= htmlspecialchars($fgColor) ?> | BG: <?= htmlspecialchars($bgColor) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <?php
        $apcaFixTips = [];
        if ($apcaFontSize !== null && $apcaFontSize < 14) {
            $apcaFixTips[] = 'Increase font size to 14px+ (lowers target to Lc 75)';
        } elseif ($apcaFontSize !== null && $apcaFontSize < 18) {
            $apcaFixTips[] = 'Increase font size to 18px+ (lowers target to Lc 60)';
        }
        if ($apcaFontWeight === null || (is_numeric($apcaFontWeight) && (int)$apcaFontWeight < 700)) {
            $apcaFixTips[] = 'use bold font weight (700+)';
        }
        $apcaFixTips[] = 'increase color contrast between ' . ($fgColor ?: 'foreground') . ' and ' . ($bgColor ?: 'background') . ($apcaExpected !== null ? ' until |Lc| >= ' . $apcaExpected : '');
        ?>
        <div class="alert alert-light border small mt-2 mb-0 py-2 px-3">
            <strong><i class="bi bi-lightbulb text-warning me-1"></i>Suggested Fix:</strong>
            <?= htmlspecialchars(ucfirst(implode(', or ', $apcaFixTips)) . '.') ?>
        </div>

        <?php elseif ($fgColor && $bgColor): 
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
            $hierarchy = !empty($decodedMeta['headingContext']['slice']) ? $decodedMeta['headingContext']['slice'] : \App\HeadingMap::getHierarchy($url, $htmlSnippet);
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
        <?php if ($isHtmlSnippet): 
            $displaySnippet = $htmlSnippet;
            if (($displaySnippet === '<p></p>' || $displaySnippet === '<p>') && !empty($decodedMeta['paragraphCopy'] ?? $decodedMeta['sampleText'] ?? $decodedMeta['excerpt'])) {
                $copyExcerpt = $decodedMeta['paragraphCopy'] ?? ($decodedMeta['sampleText'] ?? $decodedMeta['excerpt']);
                $displaySnippet = "<p>" . $copyExcerpt . "</p>";
            } elseif ($displaySnippet === '<p></p>' && str_contains($code, 'WALL_OF_TEXT')) {
                $displaySnippet = "<p><!-- Long paragraph (" . ($decodedMeta['wordCount'] ?? '150+') . " words) - Re-scan page to preview source snippet -->...</p>";
            }
        ?>
            <div class="mb-3">
                <label class="text-muted small fw-bold text-uppercase d-block mb-1">Source Snippet</label>
                <pre class="bg-dark text-white p-2 rounded mb-0" style="max-height: 200px; overflow: auto;"><code class="language-html"><?= htmlspecialchars($displaySnippet) ?></code></pre>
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
