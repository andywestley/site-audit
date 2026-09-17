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

function getSortUrl($site_id, $view, $wcagFilter, $targetSort, $currentSort, $currentDir) {
    $newDir = ($targetSort === $currentSort && strtoupper($currentDir) === 'ASC') ? 'DESC' : 'ASC';
    $url = "/site/$site_id/$view/index.php?sort=$targetSort&dir=$newDir";
    foreach ($wcagFilter as $f) {
        $url .= "&wcag_filter[]=" . urlencode($f);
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
                <!-- Multi-select Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php 
                            $count = count($wcagFilter);
                            if ($count === 0) echo "All Criteria";
                            elseif ($count === 1) echo "1 Tag Selected";
                            else echo "$count Tags Selected";
                        ?>
                    </button>
                    <div class="dropdown-menu p-3" aria-labelledby="filterDropdown" style="min-width: 300px; max-height: 400px; overflow-y: auto;">
                        <span class="dropdown-header">Select Tags</span>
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
            
            <?php if(!empty($wcagFilter)): ?>
                <div class="col-auto">
                    <?php foreach($wcagFilter as $f): ?>
                        <span class="badge bg-secondary me-1"><?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1" aria-label="Remove filter <?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?>">&times;</a></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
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
    <table class="table table-hover mb-0 d-none d-md-table">
        <thead class="table-light">
            <tr>
                <th style="width: 30%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'message', $sort, $dir) ?>" class="text-decoration-none text-dark" aria-label="Sort by Issue Description">
                        Issue Description <?= getSortIcon('message', $sort, $dir) ?>
                    </a>
                    <span class="badge bg-secondary rounded-pill ms-1"><?= $uniqueIssuesCount ?></span>
                </th>
                <?php if (!($hideCategory ?? false)): ?>
                <th style="width: 14%">Category</th>
                <?php endif; ?>

                <?php if (!($hideEngine ?? false)): ?>
                <th style="width: 10%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'source_engines', $sort, $dir) ?>" class="text-decoration-none text-dark" aria-label="Sort by Engine">
                        Engine <?= getSortIcon('source_engines', $sort, $dir) ?>
                    </a>
                </th>
                <?php endif; ?>
                <th class="text-center" style="width: 9%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'page_count', $sort, $dir) ?>" class="text-decoration-none text-dark" aria-label="Sort by Pages">
                        Pages <?= getSortIcon('page_count', $sort, $dir) ?>
                    </a>
                </th>
                <th class="text-center" style="width: 11%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'template_instances', $sort, $dir) ?>" class="text-decoration-none text-dark" title="Issues that appear in shared template components across multiple pages" aria-label="Sort by Template Instances">
                        Template <?= getSortIcon('template_instances', $sort, $dir) ?>
                    </a>
                    <span class="badge bg-primary rounded-pill ms-1" title="Total shared template instances"><?= number_format($totalTemplateInstances) ?></span>
                </th>
                <th class="text-center" style="width: 11%">
                    <a href="<?= getSortUrl($site['id'], $view ?? 'issues', $wcagFilter, 'total_count', $sort, $dir) ?>" class="text-decoration-none text-dark" aria-label="Sort by Total Instances">
                        Instances <?= getSortIcon('total_count', $sort, $dir) ?>
                    </a>
                    <span class="badge bg-secondary rounded-pill ms-1"><?= number_format($totalInstancesCount) ?></span>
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

                    $desiredOrder = ["Performance", "Brand Values", "Best Practices", "SEO", "WCAG A", "WCAG AA", "WCAG AAA", "Section 508", "Needs Review", "Visual Stability", "Interaction Problem", "Journey Error"];
                    $found = false;
                    foreach ($desiredOrder as $lbl) {
                            if (isset($displayBadges[$lbl])) {
                                echo "<span class=\"badge {$displayBadges[$lbl]} me-1\">" . htmlspecialchars($lbl) . "</span>";
                                $found = true;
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
                    <td class="text-center">
                        <div class="fs-5 fw-bold"><?= number_format($issue['page_count']) ?></div>
                        <div class="small text-muted">avg</div>
                    </td>
                    <td class="text-center">
                        <?php if ($tplCount > 0): ?>
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2.5 py-1" data-bs-toggle="tooltip" data-bs-placement="top" title="<?= number_format($tplCount) ?> instances across <?= $tplStats['max_shared_pages'] ?> pages share this template component. Resolving in the template fixes all <?= number_format($tplCount) ?> instances.">
                                <i class="bi bi-grid-1x2-fill me-1"></i><?= number_format($tplCount) ?>
                            </span>
                        <?php else: ?>
                            <span class="text-muted small">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <div class="fs-5 fw-bold"><?= number_format($issue['total_count']) ?></div>
                        <?php if ($tplCount > 0 && $uniqCount > 0): ?>
                            <div class="small text-muted" style="font-size: 0.75rem;" title="<?= number_format($tplCount) ?> template / <?= number_format($uniqCount) ?> unique"><?= number_format($tplCount) ?> tpl &bull; <?= number_format($uniqCount) ?> uniq</div>
                        <?php elseif ($tplCount > 0): ?>
                            <div class="small text-primary" style="font-size: 0.75rem;">all template</div>
                        <?php else: ?>
                            <div class="small text-muted" style="font-size: 0.75rem;">all unique</div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php $lift = $siteLifts[$issue['code']] ?? 0; ?>
                        <?php if ($lift > 0): ?>
                            <span class="text-success fw-bold">+<?= $lift ?></span> <span class="small text-muted">pts</span>
                        <?php else: ?>
                            <span class="text-muted small">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="7" class="text-center py-5 text-success">No issues found! Great job.</td></tr>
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
                        
                        <div class="d-flex flex-wrap gap-1 align-items-center mb-3">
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

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted pt-2 border-top">
                            <div>
                                <span class="fw-bold text-dark" style="font-size: 0.85rem;"><?= number_format($issue['page_count']) ?></span> pages <span class="opacity-75">(avg)</span>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <?php if ($tplCount > 0): ?>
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
