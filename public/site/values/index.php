<?php
/**
 * Brand Values Dashboard.
 *
 * Controller for the Values Engine view. Lists all NLP-based 
 * value adherence metrics and issues.
 */
require_once __DIR__ . '/../boot.php';

$view = 'values';
$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

// Check if values engine is enabled for this site
if (!isset($site['values_enabled']) || !$site['values_enabled']) {
    $breadcrumbs[] = ['label' => 'Brand Values'];
    require_once __DIR__ . '/../../includes/header.php';
    require __DIR__ . '/../../views/section_header.php';
    require __DIR__ . '/../../includes/site_header.php';
    echo '<div class="alert alert-warning shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i> Brand Values Analysis is <strong>currently disabled</strong> for this site. Enable it in <a href="/site/' . $site_id . '/settings.php" class="alert-link">Site Settings</a> and run a new scan to see metrics.</div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$dictionary = json_decode($site['values_dictionary'] ?? '{}', true);
if (!is_array($dictionary)) $dictionary = [];

// Fetch Values Engine issues directly
$orderSql = ($sort === 'code') ? 'i.code' : 'total_count';
$dirSql = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';

$stmt = $db->getPdo()->prepare("
    SELECT i.code, i.message, i.wcag_criteria, COUNT(i.id) as total_count, COUNT(DISTINCT p.id) as page_count
    FROM issues i 
    JOIN pages p ON i.page_id = p.id 
    WHERE p.site_id = ? AND i.source_type = 'values' AND i.code NOT LIKE 'METRIC_%'
    GROUP BY i.code, i.message, i.wcag_criteria 
    ORDER BY $orderSql $dirSql
");
$stmt->execute([$site_id]);
$siteIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Aggregate metrics natively
$stmt = $db->getPdo()->prepare("SELECT id, url, values_metrics FROM pages WHERE site_id = ? AND values_metrics IS NOT NULL");
$stmt->execute([$site_id]);
$pages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$valueAggregates = [];

// Initialize with all values from dictionary to ensure we show 0-match values
foreach ($dictionary as $valName => $entry) {
    $valueAggregates[$valName] = ['total_score' => 0, 'count' => 0, 'total_matches' => 0, 'total_occurrences' => 0];
}

$totalResonatingPages = 0;

foreach ($pages as $p) {
    if (!$p['values_metrics']) continue;
    $metrics = json_decode($p['values_metrics'], true);
    if (!is_array($metrics)) continue;
    
    $hasResonance = false;
    foreach ($metrics as $valName => $metric) {
        if (!isset($valueAggregates[$valName])) {
            $valueAggregates[$valName] = ['total_score' => 0, 'count' => 0, 'total_matches' => 0, 'total_occurrences' => 0];
        }
        
        // Handle both old flat format (0) and new object format ({"score": 0, ...})
        $mScore = is_array($metric) ? ($metric['score'] ?? 0) : (is_numeric($metric) ? $metric : 0);
        $mMatches = is_array($metric) ? ($metric['matches'] ?? 0) : 0;
        $mOccurrences = is_array($metric) ? ($metric['occurrences'] ?? 0) : 0;

        $valueAggregates[$valName]['total_score'] += $mScore;
        $valueAggregates[$valName]['count']++;
        $valueAggregates[$valName]['total_matches'] += $mMatches;
        $valueAggregates[$valName]['total_occurrences'] += $mOccurrences;
        if ($mScore > 0) $hasResonance = true;
    }
    if ($hasResonance) $totalResonatingPages++;
}

foreach ($valueAggregates as $valName => &$agg) {
    $agg['avg_score'] = $agg['count'] > 0 ? round($agg['total_score'] / $agg['count'], 1) : 0;
}
unset($agg);

$dashUnique = count($siteIssues);
$dashInstances = array_sum(array_column($siteIssues, 'total_count'));

$breadcrumbs[] = ['label' => 'Brand Values'];

require_once __DIR__ . '/../../includes/header.php';
?>

<?php 
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<!-- Aggregate metrics -->
<div class="row mb-4">
    <div class="col-md-4">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
            <div class="small text-muted mb-1">Total Resonating Pages</div>
            <div class="h3 mb-0 text-primary"><?= number_format($totalResonatingPages) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
             <div class="small text-muted mb-1">Total Values Tracked</div>
             <div class="h3 mb-0"><?= count($valueAggregates) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
             <div class="small text-muted mb-1">Language Flagged Issues</div>
             <div class="h3 mb-0 text-danger"><?= number_format($dashInstances) ?></div>
        </div>
    </div>
</div>

<h5 class="mb-3 text-secondary">Site-Wide Brand Values Adherence</h5>

<div class="row g-4 mb-4">
    <?php if (empty($valueAggregates)): ?>
        <div class="col-12 text-center text-muted py-5">
            <i class="bi bi-heartbreak display-4 d-block mb-3"></i>
            No brand values data collected yet. Ensure values are enabled in Settings and a scan has completed.
        </div>
    <?php else: ?>
        <?php foreach ($valueAggregates as $valName => $agg): 
             $score = $agg['avg_score'];
             $vClass = $score > 75 ? 'text-success' : ($score > 40 ? 'text-warning text-dark' : 'text-danger');
             $vBg = $score > 75 ? 'bg-success' : ($score > 40 ? 'bg-warning' : 'bg-danger');
             $borderClass = str_replace('bg-', 'border-', $vBg);
             if ($score <= 40) { $borderClass = 'border-danger'; } // ensure pure danger
        ?>
        <div class="col-md-4">
            <a href="/site/<?= $site_id ?>/values/<?= urlencode($valName) ?>/" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm border-start border-4 <?= $borderClass ?> hover-lift">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="card-title mb-0 text-dark fw-bold"><?= htmlspecialchars($valName) ?></h5>
                            <i class="bi bi-arrow-right-circle text-muted fs-4"></i>
                        </div>
                        <div class="display-6 fw-bold <?= $vClass ?> mb-2" data-bs-toggle="tooltip" title="Average Page Resonance: The mean percentage of unique dictionary keywords matched across all scanned pages for this value.">
                            <?= $score ?>%
                        </div>
                        <div class="progress mb-3" style="height: 6px;">
                            <div class="progress-bar <?= $vBg ?>" role="progressbar" style="width: <?= min($score, 100) ?>%"></div>
                        </div>
                        
                        <?php 
                        $valEntry = $dictionary[$valName] ?? null;
                        $notes = is_array($valEntry) ? ($valEntry['notes'] ?? '') : '';
                        if ($notes): 
                        ?>
                            <p class="small text-muted mb-3 border-start ps-2" style="font-size: 0.75rem; min-height: 2.3em;"><?= htmlspecialchars($notes) ?></p>
                        <?php else: ?>
                            <div class="mb-3" style="min-height: 2.3em;"></div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between text-muted small">
                            <span><i class="bi bi-file-text me-1"></i><?= number_format($agg['count']) ?> Pages</span>
                            <span><i class="bi bi-chat-quote me-1"></i><?= number_format($agg['total_occurrences']) ?> Occur</span>
                        </div>
                        <?php if ($score > 0 && $agg['total_matches'] == 0): ?>
                            <div class="mt-3 py-1 px-2 bg-light rounded text-info border border-info-subtle small d-inline-block w-100 text-center" data-bs-toggle="tooltip" title="All resonance for this value was found via Thesaurus expansions (contextual) rather than exact dictionary matches.">
                                <i class="bi bi-magic me-1"></i> Contextual Match
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<style>
.hover-lift {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.hover-lift:hover {
    transform: translateY(-3px);
    box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important;
}
</style>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0">Brand Values Summary</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Brand Value</th>
                        <th class="text-center">
                            <span data-bs-toggle="tooltip" title="Average Page Resonance: The mean percentage of unique keywords matched across all scanned pages for this specific brand value.">
                                Resonance <i class="bi bi-info-circle small ms-1"></i>
                            </span>
                        </th>
                        <th class="text-center">Pages Matched</th>
                        <th class="text-center">Total Occurrences</th>
                        <th class="text-end pe-4">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Sort valueAggregates by score (desc) then name
                    uksort($valueAggregates, function($a, $b) use ($valueAggregates) {
                        $diff = $valueAggregates[$b]['avg_score'] <=> $valueAggregates[$a]['avg_score'];
                        return $diff !== 0 ? $diff : strcasecmp($a, $b);
                    });

                    foreach ($valueAggregates as $valName => $agg): 
                        $score = $agg['avg_score'];
                        $vClass = $score > 75 ? 'text-success' : ($score > 40 ? 'text-warning text-dark' : 'text-danger');
                        $vBg = $score > 75 ? 'bg-success' : ($score > 40 ? 'bg-warning' : 'bg-danger');
                    ?>
                    <tr>
                        <td class="ps-4">
                            <a href="/site/<?= $site_id ?>/values/<?= urlencode($valName) ?>/" class="text-decoration-none fw-bold text-dark">
                                <?= htmlspecialchars($valName) ?>
                            </a>
                            <?php 
                            $valEntry = $dictionary[$valName] ?? null;
                            $notes = is_array($valEntry) ? ($valEntry['notes'] ?? '') : '';
                            if ($notes): 
                            ?>
                                <div class="small text-muted fw-normal"><?= htmlspecialchars($notes) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center" style="width: 200px;">
                            <div class="d-flex align-items-center justify-content-center">
                                <span class="fw-bold <?= $vClass ?> me-2" style="min-width: 45px;"><?= $score ?>%</span>
                                <div class="progress flex-grow-1" style="height: 6px; max-width: 100px;">
                                    <div class="progress-bar <?= $vBg ?>" style="width: <?= min($score, 100) ?>%"></div>
                                </div>
                            </div>
                        </td>
                        <td class="text-center"><?= number_format($agg['count']) ?></td>
                        <td class="text-center">
                            <?= number_format($agg['total_occurrences']) ?>
                            <?php if ($score > 0 && $agg['total_matches'] == 0): ?>
                                <div class="small text-info mt-1" data-bs-toggle="tooltip" title="Contextual match from related terms (Thesaurus expansion).">
                                    <i class="bi bi-magic me-1"></i> Contextual
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-4">
                            <a href="/site/<?= $site_id ?>/values/<?= urlencode($valName) ?>/" class="btn btn-sm btn-outline-primary">
                                View Detail
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
