<?php
/**
 * @file site_issues.php
 * @description Primary view for the site-wide issue list, categorized by WCAG criteria and severity.
 * 
 * @package FourCore\UI\Views
 * @author  FourCore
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
                    <h6 class="dropdown-header">Select Tags</h6>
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
                    <span class="badge bg-secondary me-1"><?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1">&times;</a></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </form>
</div>

<!-- ISSUES VIEW -->
<div class="card-body p-0">
    <?php
    // Calculate Header Counts
    $uniqueIssuesCount = count($siteIssues);
    $totalInstancesCount = array_sum(array_column($siteIssues, 'total_count'));
    ?>
    <table class="table table-hover mb-0">
        <thead class="table-light">
            <tr>
                <th style="width: 35%">
                    <a href="<?= getSortUrl($site['id'], 'issues', $wcagFilter, 'message', $sort, $dir) ?>" class="text-decoration-none text-dark">
                        Issue Description <?= getSortIcon('message', $sort, $dir) ?>
                    </a>
                    <span class="badge bg-secondary rounded-pill ms-1"><?= $uniqueIssuesCount ?></span>
                </th>
                <?php if (!($hideCategory ?? false)): ?>
                <th style="width: 15%">Category</th>
                <?php endif; ?>
                <?php if (!($hideLevel ?? false)): ?>
                <th style="width: 10%">Level</th>
                <?php endif; ?>
                <?php if (!($hideEngine ?? false)): ?>
                <th style="width: 10%">
                    <a href="<?= getSortUrl($site['id'], 'issues', $wcagFilter, 'source_engines', $sort, $dir) ?>" class="text-decoration-none text-dark">
                        Engine <?= getSortIcon('source_engines', $sort, $dir) ?>
                    </a>
                </th>
                <?php endif; ?>
                <th class="text-center" style="width: 10%">
                    <a href="<?= getSortUrl($site['id'], 'issues', $wcagFilter, 'page_count', $sort, $dir) ?>" class="text-decoration-none text-dark">
                        Pages <?= getSortIcon('page_count', $sort, $dir) ?>
                    </a>
                </th>
                <th class="text-center" style="width: 10%">
                    <a href="<?= getSortUrl($site['id'], 'issues', $wcagFilter, 'total_count', $sort, $dir) ?>" class="text-decoration-none text-dark">
                        Instances <?= getSortIcon('total_count', $sort, $dir) ?>
                    </a>
                    <span class="badge bg-secondary rounded-pill ms-1"><?= $totalInstancesCount ?></span>
                </th>
                <th style="width: 10%"></th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($siteIssues) > 0): ?>
                <?php foreach ($siteIssues as $issue): ?>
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
                        <!-- Code hidden as per user request -->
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
                            if (str_ends_with($t, 'aaa')) { $label = "Level AAA"; $badgeClass = 'bg-primary'; }
                            elseif (str_ends_with($t, 'aa')) { $label = "Level AA"; $badgeClass = 'bg-warning text-dark'; }
                            elseif (str_ends_with($t, 'a')) { $label = "Level A"; $badgeClass = 'bg-danger'; }
                            else continue;
                        } elseif ($t === 'best-practice') { 
                            // Hide generic "Best Practice" label as requested
                            continue; 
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

                    $desiredOrder = ["Performance", "Best Practices", "SEO", "Level A", "Level AA", "Level AAA", "Section 508", "Needs Review", "Visual Stability", "Interaction Problem", "Journey Error"];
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
                    <?php if (!($hideLevel ?? false)): ?>
                    <td>
                        <?php 
                        if (empty($levels)) {
                            echo '<span class="text-muted small">-</span>';
                        } else {
                            echo implode(' ', $levels);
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
                                'static' => ['label' => 'Static', 'class' => 'bg-danger'],
                                'journey' => ['label' => 'Journey', 'class' => 'bg-info text-dark'],
                                'heuristic' => ['label' => 'Heuristic', 'class' => 'bg-warning text-dark'],
                                'insights' => ['label' => 'Insights', 'class' => 'bg-dark'],
                                'metadata' => ['label' => 'Metadata', 'class' => 'bg-purple'],
                                'content' => ['label' => 'Content', 'class' => 'bg-primary']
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
                        <div class="fs-5 fw-bold"><?= number_format($issue['total_count']) ?></div>
                    </td>
                    <td class="text-end">
                        <a href="/site/<?= $site['id'] ?>/issues/<?= urlencode($issue['code']) ?>/index.php" 
                           class="btn btn-sm btn-outline-primary">
                            Details
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" class="text-center py-5 text-success">No issues found! Great job.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
