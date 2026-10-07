<?php
/**
 * @file site_issues.php
 * @description Primary view for the site-wide issue list, categorized by WCAG criteria and severity.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 */

$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

if (!isset($issueTagBreakdown)) {
    $tRepo = isset($tagRepo) ? $tagRepo : (isset($repo) ? $repo->getTagRepository() : (isset($db) ? new \App\TagRepository($db) : null));
    $sId = (int)($site['id'] ?? $site_id ?? 0);
    $issueTagBreakdown = ($tRepo && $sId > 0) ? $tRepo->getSiteIssueTagBreakdown($sId) : [];
}
if (!isset($siteCustomTags)) {
    $tRepo = isset($tagRepo) ? $tagRepo : (isset($repo) ? $repo->getTagRepository() : (isset($db) ? new \App\TagRepository($db) : null));
    $sId = (int)($site['id'] ?? $site_id ?? 0);
    $siteCustomTags = ($tRepo && $sId > 0) ? $tRepo->getTagsForSite($sId) : [];
}

function getSortUrl($site_id, $view, $wcagFilter, $targetSort, $currentSort, $currentDir, $customTagFilter = []) {
    $newDir = ($targetSort === $currentSort && strtoupper($currentDir) === 'ASC') ? 'DESC' : 'ASC';
    $url = "/site/$site_id/$view/index.php?sort=$targetSort&dir=$newDir";
    foreach ($wcagFilter as $f) {
        $url .= "&wcag_filter[]=" . urlencode($f);
    }
    foreach ($customTagFilter as $cf) {
        $url .= "&custom_tag_filter[]=" . urlencode($cf);
    }
    return $url;
}

function getSortIcon($targetSort, $currentSort, $currentDir) {
    if ($targetSort !== $currentSort) return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1"></i>';
    return strtoupper($currentDir) === 'ASC' 
        ? '<i class="bi bi-arrow-up text-primary ms-1"></i>' 
        : '<i class="bi bi-arrow-down text-primary ms-1"></i>';
}
?>

<!-- FILTER BAR -->
<div class="card-header bg-light">
    <form method="get" class="row g-2 align-items-center">
        <fieldset class="border-0 p-0 m-0 d-flex flex-wrap gap-2 align-items-center w-100">
            <legend class="visually-hidden">Filter Issues</legend>
            <input type="hidden" name="id" value="<?= $site['id'] ?>">
            <input type="hidden" name="view" value="issues">
            
            <div class="col-auto">
                <label class="col-form-label fw-bold">Filter by Tag:</label>
            </div>
            <div class="col-auto">
                <!-- WCAG Multi-select Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php 
                            $count = count($wcagFilter);
                            if ($count === 0) echo "All Criteria";
                            elseif ($count === 1) echo "1 Criteria Selected";
                            else echo "$count Criteria Selected";
                        ?>
                    </button>
                    <div class="dropdown-menu p-3 shadow-sm border-0" aria-labelledby="filterDropdown" style="min-width: 280px; max-height: 400px; overflow-y: auto;">
                        <span class="dropdown-header">Select WCAG Criteria</span>
                        <?php foreach ($wcagTags as $tag): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="wcag_filter[]" 
                                       value="<?= htmlspecialchars($tag['value']) ?>" 
                                       id="tag_<?= htmlspecialchars($tag['value']) ?>"
                                       <?= in_array($tag['value'], $wcagFilter) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="tag_<?= htmlspecialchars($tag['value']) ?>">
                                    <?= htmlspecialchars($tag['label']) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                        <div class="dropdown-divider"></div>
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
                            <a href="index.php" class="btn btn-sm btn-light">Reset</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Custom Classification Filter Dropdown -->
            <div class="col-auto ms-lg-2">
                <label class="col-form-label fw-bold">Classification:</label>
            </div>
            <div class="col-auto">
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="customTagDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php 
                            $cCount = count($customTagFilter ?? []);
                            if ($cCount === 0) echo "All Classifications";
                            elseif ($cCount === 1) {
                                $selectedSlug = reset($customTagFilter);
                                echo htmlspecialchars($customTagMap[$selectedSlug]['name'] ?? ($selectedSlug === '_untagged' ? 'Untagged' : $selectedSlug));
                            }
                            else echo "$cCount Selected";
                        ?>
                    </button>
                    <div class="dropdown-menu p-3 shadow-sm border-0" aria-labelledby="customTagDropdown" style="min-width: 260px; max-height: 400px; overflow-y: auto;">
                        <span class="dropdown-header">Filter by Team / Tag</span>
                        <?php foreach (($siteCustomTags ?? []) as $cTag): ?>
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" name="custom_tag_filter[]" 
                                       value="<?= htmlspecialchars($cTag['slug']) ?>" 
                                       id="ctag_<?= htmlspecialchars($cTag['slug']) ?>"
                                       <?= in_array($cTag['slug'], $customTagFilter ?? []) ? 'checked' : '' ?>>
                                <label class="form-check-label small d-flex align-items-center gap-1" for="ctag_<?= htmlspecialchars($cTag['slug']) ?>">
                                    <span class="badge" style="background-color: <?= htmlspecialchars($cTag['color']) ?>; color: #fff; font-size: 0.75rem;">
                                        <?= htmlspecialchars($cTag['name']) ?>
                                    </span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" name="custom_tag_filter[]" 
                                   value="_untagged" 
                                   id="ctag_untagged"
                                   <?= in_array('_untagged', $customTagFilter ?? []) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="ctag_untagged">
                                <span class="badge bg-secondary-subtle text-secondary border" style="font-size: 0.75rem;">Untagged / Unclassified</span>
                            </label>
                        </div>
                        <div class="dropdown-divider"></div>
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
                            <a href="index.php" class="btn btn-sm btn-light">Reset</a>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if(!empty($wcagFilter) || !empty($customTagFilter)): ?>
                <div class="col-auto">
                    <?php foreach($wcagFilter as $f): ?>
                        <span class="badge bg-secondary me-1"><?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1" aria-label="Remove filter <?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?>">&times;</a></span>
                    <?php endforeach; ?>
                    <?php foreach(($customTagFilter ?? []) as $cf): 
                        $cfName = $customTagMap[$cf]['name'] ?? ($cf === '_untagged' ? 'Untagged' : $cf);
                        $cfColor = $customTagMap[$cf]['color'] ?? '#6c757d';
                    ?>
                        <span class="badge me-1" style="background-color: <?= htmlspecialchars($cfColor) ?>; color: #fff;"><?= htmlspecialchars($cfName) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1" aria-label="Remove filter <?= htmlspecialchars($cfName) ?>">&times;</a></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Instant Issue / Keyword Search Filter Box -->
            <div class="col-auto ms-auto">
                <div class="input-group input-group-sm" style="min-width: 240px;">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="issueFilterInput" class="form-control border-start-0 ps-0" placeholder="Filter issues (text or /regex/)..." aria-label="Filter issues">
                    <button class="btn btn-outline-secondary d-none" type="button" id="issueFilterClear" title="Clear filter">&times;</button>
                </div>
            </div>
        </fieldset>
    </form>
</div>

<!-- ISSUES VIEW -->
<div class="card-body p-0">
    <?php
    // Calculate Header Counts & Template Breakdown
    $siteTemplateBreakdown = $repo->getSiteTemplateBreakdown((int)$site['id'], array_column($siteIssues, 'code'));
    
    // Support sorting by template_instances
    if ($sort === 'template_instances' || $sort === 'template_count') {
        usort($siteIssues, function($a, $b) use ($siteTemplateBreakdown, $dir) {
            $tA = $siteTemplateBreakdown[$a['code']]['template_instances'] ?? 0;
            $tB = $siteTemplateBreakdown[$b['code']]['template_instances'] ?? 0;
            return (strtoupper($dir) === 'ASC') ? ($tA <=> $tB) : ($tB <=> $tA);
        });
    }

    $uniqueIssuesCount = count($siteIssues);
    $totalInstancesCount = array_sum(array_column($siteIssues, 'total_count'));
    $totalTemplateInstances = 0;
    foreach ($siteIssues as $iss) {
        $totalTemplateInstances += ($siteTemplateBreakdown[$iss['code']]['template_instances'] ?? 0);
    }

    // Calculate site-wide score impact for active issues
    $targetV = $site['target_version'] ?? '2.2';
    $targetL = $site['target_level'] ?? 'AA';
    $siteLifts = $repo->calculateSiteIssuesImpacts((int)$site['id'], array_column($siteIssues, 'code'), $targetV, $targetL, $view ?? 'issues');
    ?>
    <!-- Desktop Table View -->
    <table class="table table-hover mb-0 d-none d-md-table align-middle">
        <thead class="table-light">
            <tr>
                <th style="width: 28%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'message', $sort, $dir, $customTagFilter ?? []) ?>" class="text-decoration-none text-dark" aria-label="Sort by Issue Description">
                        Issue Description <?= getSortIcon('message', $sort, $dir) ?>
                    </a>
                </th>
                <?php if (!($hideCategory ?? false)): ?>
                <th style="width: 14%">Category</th>
                <?php endif; ?>

                <?php if (!($hideEngine ?? false)): ?>
                <th style="width: 10%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'source_engines', $sort, $dir, $customTagFilter ?? []) ?>" class="text-decoration-none text-dark" aria-label="Sort by Engine">
                        Engine <?= getSortIcon('source_engines', $sort, $dir) ?>
                    </a>
                </th>
                <?php endif; ?>
                <th style="width: 14%">
                    Workload Allocation <i class="bi bi-info-circle text-muted ms-1 small" data-bs-toggle="tooltip" data-bs-placement="top" title="Breakdown of occurrences by team classification tag (Editorial, Software Dev, Design, etc.)."></i>
                </th>
                <th class="text-center" style="width: 8%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'page_count', $sort, $dir, $customTagFilter ?? []) ?>" class="text-decoration-none text-dark" aria-label="Sort by Pages">
                        Pages <?= getSortIcon('page_count', $sort, $dir) ?>
                    </a>
                </th>
                <?php 
                $isInsightsView = (isset($view) && $view === 'insights');
                $colHeader = $isInsightsView ? 'Scope' : 'Template';
                $colTitle = $isInsightsView ? 'Distribution scope across site and asset infrastructure' : 'Issues that appear in shared template components across multiple pages';
                ?>
                <th class="text-center" style="width: 8%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'template_instances', $sort, $dir, $customTagFilter ?? []) ?>" class="text-decoration-none text-dark" title="<?= htmlspecialchars($colTitle) ?>" aria-label="Sort by <?= htmlspecialchars($colHeader) ?>">
                        <?= htmlspecialchars($colHeader) ?> <?= getSortIcon('template_instances', $sort, $dir) ?>
                    </a>
                </th>
                <th class="text-center" style="width: 8%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'total_count', $sort, $dir, $customTagFilter ?? []) ?>" class="text-decoration-none text-dark" aria-label="Sort by Total Instances">
                        Instances <?= getSortIcon('total_count', $sort, $dir) ?>
                    </a>
                </th>
                <th class="text-center" style="width: 10%">
                    Site Score Lift <i class="bi bi-info-circle text-muted ms-1 small" role="img" data-bs-toggle="tooltip" data-bs-placement="top" title="Estimated increase in overall site score across all scanned pages if this issue is resolved everywhere." aria-label="Site Score Lift Explanation"></i>
                </th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($siteIssues) > 0): ?>
                <?php foreach ($siteIssues as $issue): 
                    $tplStats = $siteTemplateBreakdown[$issue['code']] ?? ['template_instances' => 0, 'unique_instances' => (int)($issue['total_count'] ?? 0), 'template_fingerprints' => 0, 'max_shared_pages' => 0];
                    $tplCount = $tplStats['template_instances'];
                    $uniqCount = $tplStats['unique_instances'];
                    $auditScope = \App\ViolationRepository::getAuditScope($issue['code'], '', $issue['source_engines'] ?? ($view ?? ''));
                ?>
                <tr>
                    <td>
                        <div class="fw-bold text-dark">
                            <?php 
                                $baseUrl = "/site/{$site['id']}";
                                $detailUrl = "{$baseUrl}/issues/" . urlencode($issue['code']) . "/";
                                if (isset($view) && $view !== 'issues') {
                                    $detailUrl = "{$baseUrl}/{$view}/" . urlencode($issue['code']) . "/";
                                }
                            ?>
                            <a href="<?= $detailUrl ?>" class="text-decoration-none text-dark">
                                <?= htmlspecialchars($issue['message']) ?>
                            </a>
                        </div>
                    </td>
                    <?php if (!($hideCategory ?? false)): ?>
                    <td>
                        <?php
                        $rawTags = explode(',', $issue['wcag_criteria']);
                        $uniqueTags = array_unique(array_map('trim', $rawTags));
                        $displayBadges = [];
                        $levels = [];

                        foreach ($uniqueTags as $t) {
                            if (empty($t)) continue;
                            
                            $label = $t;
                            $badgeClass = 'bg-secondary';
                            
                        // Map to readable labels
                        if (str_contains($t, 'wcag')) {
                            if (str_ends_with($t, 'aaa')) { $label = "WCAG AAA"; $badgeClass = 'bg-primary'; }
                            elseif (str_ends_with($t, 'aa')) { $label = "WCAG AA"; $badgeClass = 'bg-warning text-dark'; }
                            elseif (str_ends_with($t, 'a')) { $label = "WCAG A"; $badgeClass = 'bg-danger'; }
                            else continue;
                        } elseif ($t === 'best-practice') { 
                            $label = 'Best Practices'; $badgeClass = 'bg-success';
                        } elseif ($t === 'brand-value') { 
                            $label = 'Brand Values'; $badgeClass = 'bg-purple';
                        }
                        elseif ($t === 'Performance') { $label = 'Performance'; $badgeClass = 'bg-info text-dark'; }
                        elseif ($t === 'Best Practices') { $label = 'Best Practices'; $badgeClass = 'bg-success'; }
                        elseif ($t === 'SEO') { $label = 'SEO'; $badgeClass = 'bg-primary'; }
                        elseif (str_starts_with($t, 'coga-')) {
                            $cogaMap = [
                                'coga-readability' => 'Readability & Language',
                                'coga-navigation'  => 'Navigation & Flow',
                                'coga-clarity'     => 'Visual Clarity',
                                'coga-structure'   => 'Structure & Headings',
                                'coga-attention'   => 'Focus & Attention'
                            ];
                            $label = $cogaMap[$t] ?? ucfirst(str_replace('coga-', '', $t));
                            $badgeClass = 'bg-info text-dark';
                        }
                        elseif ($t === 'neurodivergence') { $label = 'Cognitive'; $badgeClass = 'bg-info text-dark'; }
                        elseif ($t === 'level-page') { $levels[] = '<span class="badge bg-light text-dark border small">Page</span>'; continue; }
                        elseif ($t === 'level-element') { $levels[] = '<span class="badge bg-light text-dark border small">Element</span>'; continue; }
                        elseif ($t === 'section508') { $label = 'Section 508'; }
                        elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                        elseif ($t === 'visual-stability') { $label = 'Visual Stability'; $badgeClass = 'bg-info text-dark'; }
                        elseif ($t === 'interaction-dynamics') { $label = 'Interaction Problem'; $badgeClass = 'bg-info text-dark'; }
                        elseif ($t === 'journey-error' || $t === 'journey-errority') { $label = 'Journey Error'; $badgeClass = 'bg-danger'; }
                        elseif (str_starts_with($t, 'cat.')) continue;
                        
                        $displayBadges[$label] = $badgeClass;
                    }

                    $desiredOrder = ["Performance", "SEO", "Brand Values", "Readability & Language", "Navigation & Flow", "Visual Clarity", "Structure & Headings", "Focus & Attention", "Cognitive", "Best Practices", "WCAG A", "WCAG AA", "WCAG AAA", "Section 508", "Needs Review", "Visual Stability", "Interaction Problem", "Journey Error"];
                    $found = false;
                    foreach ($desiredOrder as $lbl) {
                            if (isset($displayBadges[$lbl])) {
                                echo "<span class=\"badge {$displayBadges[$lbl]} me-1\">" . htmlspecialchars($lbl) . "</span>";
                                $found = true;
                                break; // Show primary category badge cleanly
                            }
                        }
                        
                        if (!$found) {
                             echo '<span class="text-muted small">-</span>';
                        }
                        ?>
                    </td>
                    <?php endif; ?>

                    <?php if (!($hideEngine ?? false)): ?>
                    <td>
                        <?php
                        $engines = explode(',', $issue['source_engines'] ?? '');
                        sort($engines);
                        
                        foreach ($engines as $engine) {
                            $engine = trim($engine);
                            if (!$engine) continue;
                            
                            $lensLabels = [
                                'static'          => ['label' => 'Static accessibility', 'class' => 'bg-danger'],
                                'journey'         => ['label' => 'Journey accessibility', 'class' => 'bg-teal text-dark'],
                                'heuristic'       => ['label' => 'Heuristic accessibility', 'class' => 'bg-warning text-dark'],
                                'insights'        => ['label' => 'Lighthouse insights', 'class' => 'bg-dark text-white'],
                                'metadata'        => ['label' => 'Metadata and social insights', 'class' => 'bg-indigo text-white'],
                                'content'         => ['label' => 'Content insights', 'class' => 'bg-purple text-white'],
                                'values'          => ['label' => 'Brand Values', 'class' => 'bg-pink text-white'],
                                'neurodivergence' => ['label' => 'Neurodivergence', 'class' => 'bg-info text-dark'],
                                'coga'            => ['label' => 'Cognitive & COGA', 'class' => 'bg-info text-dark']
                            ];
                            
                            $l = $lensLabels[$engine] ?? ['label' => ucfirst($engine), 'class' => 'bg-secondary'];
                            echo "<span class='badge {$l['class']} me-1'>{$l['label']}</span>";
                        }
                        ?>
                    </td>
                    <?php endif; ?>
                    <?php
                    // Workload distribution calculation
                    $bData = $issueTagBreakdown[$issue['code']] ?? ['_total' => (int)$issue['total_count'], '_untagged' => (int)$issue['total_count']];
                    $tot = max(1, (int)($bData['_total'] ?? $issue['total_count']));
                    $tooltipParts = [];
                    $segments = [];

                    foreach (($siteCustomTags ?? []) as $st) {
                        $cVal = (int)($bData[$st['slug']] ?? 0);
                        if ($cVal > 0) {
                            $pct = round(($cVal / $tot) * 100, 1);
                            $tooltipParts[] = htmlspecialchars($st['name']) . ": {$cVal} ({$pct}%)";
                            $segments[] = [
                                'name' => $st['name'],
                                'color' => $st['color'],
                                'count' => $cVal,
                                'pct' => $pct
                            ];
                        }
                    }
                    $untaggedVal = (int)($bData['_untagged'] ?? 0);
                    if ($untaggedVal > 0) {
                        $pct = round(($untaggedVal / $tot) * 100, 1);
                        $tooltipParts[] = "Untagged: {$untaggedVal} ({$pct}%)";
                        $segments[] = [
                            'name' => 'Untagged',
                            'color' => '#dee2e6',
                            'count' => $untaggedVal,
                            'pct' => $pct
                        ];
                    }
                    $fullTooltip = !empty($tooltipParts) ? implode(' &bull; ', $tooltipParts) : "Untagged: {$tot}";
                    ?>
                    <td>
                        <div class="d-flex flex-column gap-1" style="min-width: 120px;">
                            <!-- GitHub-style Segmented Horizontal Distribution Bar -->
                            <div class="progress" style="height: 8px; border-radius: 6px; overflow: hidden; background-color: #dee2e6; cursor: pointer;" data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="<?= $fullTooltip ?>">
                                <?php foreach ($segments as $seg): ?>
                                    <div class="progress-bar" role="progressbar" style="width: <?= $seg['pct'] ?>%; background-color: <?= htmlspecialchars($seg['color']) ?>;" aria-valuenow="<?= $seg['count'] ?>" aria-valuemin="0" aria-valuemax="<?= $tot ?>"></div>
                                <?php endforeach; ?>
                            </div>
                            <div class="d-flex justify-content-between align-items-center small text-muted" style="font-size: 0.72rem;">
                                <span class="text-truncate" style="max-width: 95px;" title="<?= $fullTooltip ?>">
                                    <?php 
                                    if (count($segments) === 1 && $segments[0]['name'] === 'Untagged') {
                                        echo '<span class="text-muted opacity-75">Untagged</span>';
                                    } elseif (!empty($segments)) {
                                        $primarySeg = null;
                                        foreach ($segments as $s) {
                                            if ($s['name'] !== 'Untagged') { $primarySeg = $s; break; }
                                        }
                                        if ($primarySeg) {
                                            echo '<span style="color:' . htmlspecialchars($primarySeg['color']) . '; font-weight:600;">' . htmlspecialchars($primarySeg['name']) . ' (' . $primarySeg['count'] . ')</span>';
                                        }
                                    }
                                    ?>
                                </span>
                                <span class="badge bg-light text-dark border p-1" style="font-size: 0.65rem;" title="<?= $tot ?> total instances"><?= $tot ?></span>
                            </div>
                            <span class="visually-hidden"><?= $fullTooltip ?></span>
                        </div>
                    </td>
                    <td class="text-center">
                        <span class="text-dark fw-semibold"><?= number_format($issue['page_count']) ?></span>
                    </td>
                    <td class="text-center">
                        <?php if ($auditScope === 'infrastructure'): ?>
                            <span class="badge bg-info-subtle text-info border border-info-subtle" title="Site-wide infrastructure issue affecting <?= number_format($issue['page_count']) ?> pages"><i class="bi bi-hdd-network me-1"></i>Site-Wide</span>
                        <?php elseif ($auditScope === 'asset_pipeline'): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle" title="Global asset pipeline issue affecting <?= number_format($issue['page_count']) ?> pages"><i class="bi bi-diagram-3 me-1"></i>Global Asset</span>
                        <?php elseif ($tplCount > 0): ?>
                            <span class="text-primary fw-semibold" title="<?= number_format($tplCount) ?> instances across <?= $tplStats['max_shared_pages'] ?> pages share this template component."><?= number_format($tplCount) ?></span>
                        <?php else: ?>
                            <span class="text-muted small">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <span class="text-dark fw-semibold"><?= number_format($issue['total_count']) ?></span>
                    </td>
                    <td class="text-center">
                        <?php $lift = $siteLifts[$issue['code']] ?? 0; ?>
                        <?php if ($lift > 0): ?>
                            <span class="text-success fw-semibold">+<?= $lift ?> pts</span>
                        <?php else: ?>
                            <span class="text-muted small">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8" class="text-center py-5 text-success">No issues found! Great job.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Mobile Stacked Card View -->
    <div class="d-md-none">
        <?php if (count($siteIssues) > 0): ?>
            <div class="list-group list-group-flush">
                <?php foreach ($siteIssues as $issue): 
                    $tplStats = $siteTemplateBreakdown[$issue['code']] ?? ['template_instances' => 0, 'unique_instances' => (int)($issue['total_count'] ?? 0), 'template_fingerprints' => 0, 'max_shared_pages' => 0];
                    $tplCount = $tplStats['template_instances'];
                    $uniqCount = $tplStats['unique_instances'];
                    $auditScope = \App\ViolationRepository::getAuditScope($issue['code'], '', $issue['source_engines'] ?? ($view ?? ''));

                    $bData = $issueTagBreakdown[$issue['code']] ?? ['_total' => (int)$issue['total_count'], '_untagged' => (int)$issue['total_count']];
                    $tot = max(1, (int)($bData['_total'] ?? $issue['total_count']));
                    $tooltipParts = [];
                    $segments = [];

                    foreach (($siteCustomTags ?? []) as $st) {
                        $cVal = (int)($bData[$st['slug']] ?? 0);
                        if ($cVal > 0) {
                            $pct = round(($cVal / $tot) * 100, 1);
                            $tooltipParts[] = htmlspecialchars($st['name']) . ": {$cVal}";
                            $segments[] = [
                                'name' => $st['name'],
                                'color' => $st['color'],
                                'count' => $cVal,
                                'pct' => $pct
                            ];
                        }
                    }
                    $untaggedVal = (int)($bData['_untagged'] ?? 0);
                    if ($untaggedVal > 0) {
                        $pct = round(($untaggedVal / $tot) * 100, 1);
                        $tooltipParts[] = "Untagged: {$untaggedVal}";
                        $segments[] = [
                            'name' => 'Untagged',
                            'color' => '#dee2e6',
                            'count' => $untaggedVal,
                            'pct' => $pct
                        ];
                    }
                    $fullTooltip = implode(' &bull; ', $tooltipParts);
                ?>
                    <?php 
                        $baseUrl = "/site/{$site['id']}";
                        $detailUrl = "{$baseUrl}/issues/" . urlencode($issue['code']) . "/";
                        if (isset($view) && $view !== 'issues') {
                            $detailUrl = "{$baseUrl}/{$view}/" . urlencode($issue['code']) . "/";
                        }
                    ?>
                    <div class="list-group-item p-3">
                        <div class="mb-2">
                            <a href="<?= $detailUrl ?>" class="text-decoration-none text-dark fw-bold d-block mb-2" style="font-size: 0.95rem; line-height: 1.4;">
                                <?= htmlspecialchars($issue['message']) ?>
                            </a>
                        </div>
                        
                        <div class="d-flex flex-wrap gap-1 align-items-center mb-2">
                            <?php if (!($hideCategory ?? false)): ?>
                                <?php
                                $rawTags = explode(',', $issue['wcag_criteria']);
                                $uniqueTags = array_unique(array_map('trim', $rawTags));
                                $displayBadges = [];
                                foreach ($uniqueTags as $t) {
                                    if (empty($t)) continue;
                                    $label = $t;
                                    $badgeClass = 'bg-secondary';
                                    if (str_contains($t, 'wcag')) {
                                        if (str_ends_with($t, 'aaa')) { $label = "WCAG AAA"; $badgeClass = 'bg-primary'; }
                                        elseif (str_ends_with($t, 'aa')) { $label = "WCAG AA"; $badgeClass = 'bg-warning text-dark'; }
                                        elseif (str_ends_with($t, 'a')) { $label = "WCAG A"; $badgeClass = 'bg-danger'; }
                                        else continue;
                                    } elseif ($t === 'best-practice') { 
                                        $label = 'Best Practices'; $badgeClass = 'bg-success';
                                    } elseif ($t === 'brand-value') { 
                                        $label = 'Brand Values'; $badgeClass = 'bg-purple';
                                    }
                                    elseif ($t === 'Performance') { $label = 'Performance'; $badgeClass = 'bg-info text-dark'; }
                                    elseif ($t === 'Best Practices') { $label = 'Best Practices'; $badgeClass = 'bg-success'; }
                                    elseif ($t === 'SEO') { $label = 'SEO'; $badgeClass = 'bg-primary'; }
                                    elseif ($t === 'section508') { $label = 'Section 508'; }
                                    elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                    elseif ($t === 'visual-stability') { $label = 'Visual Stability'; $badgeClass = 'bg-info text-dark'; }
                                    elseif ($t === 'interaction-dynamics') { $label = 'Interaction Problem'; $badgeClass = 'bg-info text-dark'; }
                                    elseif ($t === 'journey-error' || $t === 'journey-errority') { $label = 'Journey Error'; $badgeClass = 'bg-danger'; }
                                    
                                    $displayBadges[$label] = $badgeClass;
                                }
                                $desiredOrder = ["Performance", "Brand Values", "Best Practices", "SEO", "WCAG A", "WCAG AA", "WCAG AAA", "Section 508", "Needs Review", "Visual Stability", "Interaction Problem", "Journey Error"];
                                foreach ($desiredOrder as $lbl) {
                                    if (isset($displayBadges[$lbl])) {
                                        echo "<span class=\"badge {$displayBadges[$lbl]} me-1\" style=\"font-size: 0.75rem;\">" . htmlspecialchars($lbl) . "</span>";
                                    }
                                }
                                ?>
                            <?php endif; ?>

                            <?php if (!($hideEngine ?? false)): ?>
                                <?php
                                $engines = explode(',', $issue['source_engines'] ?? '');
                                sort($engines);
                                foreach ($engines as $engine) {
                                    $engine = trim($engine);
                                    if (!$engine) continue;
                                    $lensLabels = [
                                        'static'          => ['label' => 'Static accessibility', 'class' => 'bg-danger'],
                                        'journey'         => ['label' => 'Journey accessibility', 'class' => 'bg-teal text-dark'],
                                        'heuristic'       => ['label' => 'Heuristic accessibility', 'class' => 'bg-warning text-dark'],
                                        'insights'        => ['label' => 'Lighthouse insights', 'class' => 'bg-dark text-white'],
                                        'metadata'        => ['label' => 'Metadata and social insights', 'class' => 'bg-indigo text-white'],
                                        'content'         => ['label' => 'Content insights', 'class' => 'bg-purple text-white'],
                                        'values'          => ['label' => 'Brand Values', 'class' => 'bg-pink text-white'],
                                        'neurodivergence' => ['label' => 'Neurodivergence', 'class' => 'bg-info text-dark'],
                                        'coga'            => ['label' => 'Cognitive & COGA', 'class' => 'bg-info text-dark']
                                    ];
                                    $l = $lensLabels[$engine] ?? ['label' => ucfirst($engine), 'class' => 'bg-secondary'];
                                    echo "<span class='badge {$l['class']} me-1' style=\"font-size: 0.75rem;\">{$l['label']}</span>";
                                }
                                ?>
                            <?php endif; ?>
                        </div>

                        <!-- Mobile Workload Distribution Bar -->
                        <div class="mb-3">
                            <div class="progress" style="height: 6px; border-radius: 4px; overflow: hidden; background-color: #dee2e6;">
                                <?php foreach ($segments as $seg): ?>
                                    <div class="progress-bar" role="progressbar" style="width: <?= $seg['pct'] ?>%; background-color: <?= htmlspecialchars($seg['color']) ?>;"></div>
                                <?php endforeach; ?>
                            </div>
                            <div class="small text-muted mt-1" style="font-size: 0.75rem;">
                                <?= $fullTooltip ?>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted pt-2 border-top">
                            <div>
                                <span class="fw-bold text-dark" style="font-size: 0.85rem;"><?= number_format($issue['page_count']) ?></span> pages <span class="opacity-75">(avg)</span>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <?php if ($auditScope === 'infrastructure'): ?>
                                    <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1" style="font-size: 0.8rem;" title="Site-wide infrastructure issue">
                                        <i class="bi bi-hdd-network me-1"></i>Site-Wide
                                    </span>
                                <?php elseif ($auditScope === 'asset_pipeline'): ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1" style="font-size: 0.8rem;" title="Global asset pipeline issue">
                                        <i class="bi bi-diagram-3 me-1"></i>Global Asset
                                    </span>
                                <?php elseif ($tplCount > 0): ?>
                                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-1" style="font-size: 0.8rem;" title="<?= number_format($tplCount) ?> template instances">
                                        <i class="bi bi-grid-1x2-fill me-1"></i><?= number_format($tplCount) ?> tpl
                                    </span>
                                <?php endif; ?>
                                <span class="badge bg-secondary rounded-pill px-2 py-1" style="font-size: 0.8rem;"><?= number_format($issue['total_count']) ?> instances</span>
                            </div>
                            <?php $mLift = $siteLifts[$issue['code']] ?? 0; ?>
                            <?php if ($mLift > 0): ?>
                                <div>
                                    <span class="text-success fw-bold">+<?= $mLift ?> pts lift</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="text-center py-5 text-success">No issues found! Great job.</div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof initTableIssueFilter === 'function') {
        initTableIssueFilter({
            input: '#issueFilterInput',
            tbody: 'table.d-none.d-md-table tbody',
            colIndex: 0,
            clearBtn: '#issueFilterClear'
        });
    }
});
</script>
