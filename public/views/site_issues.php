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
                        <a href="site.php?id=<?= $site['id'] ?>&view=issues" class="btn btn-sm btn-light">Reset</a>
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
                <th data-type="text">Issue Description <span class="badge bg-secondary rounded-pill ms-1"><?= $uniqueIssuesCount ?></span></th>
                <th data-type="text">Issue breakdown</th>
                <th data-type="text">Scope</th>
                <th class="text-center" data-type="numeric">Pages Affected</th>
                <th class="text-center" data-type="numeric">Total Instances <span class="badge bg-secondary rounded-pill ms-1"><?= $totalInstancesCount ?></span></th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($siteIssues) > 0): ?>
                <?php foreach ($siteIssues as $issue): ?>
                <tr>
                    <td>
                        <?php
                        // 1. Pre-process tags 
                        $tags = !empty($issue['wcag_criteria']) ? explode(',', $issue['wcag_criteria']) : [];
                        
                        // Use Repository for Consistent SC Numbering (e.g. 1.1.1)
                        $scNumbers = $repo->mapIssueToCriteria($issue['wcag_criteria']);
                        
                        // Filter tags for badges (exclude the specific SC tags like wcag111)
                        $displayTags = [];
                        foreach ($tags as $t) {
                            $t = trim($t);
                            if (empty($t)) continue;
                            // If it looks like a specific SC tag (wcag123), skip it for badge display
                            if (preg_match('/^wcag\d{3}$/', $t)) continue;
                            if (!in_array($t, $displayTags)) $displayTags[] = $t;
                        }
                        ?>
                        
                        <!-- Violation Title + SC -->
                        <div class="fw-bold">
                            <a href="site_issue.php?site_id=<?= $site_id ?>&code=<?= $issue['code'] ?>" class="text-decoration-none text-danger">
                                <?= htmlspecialchars($issue['message']) ?>
                            </a>
                        </div>
                        <small class="text-muted font-monospace"><?= htmlspecialchars($issue['code']) ?></small>
                    </td>
                    <td>
                        <?php 
                        // 2. Render simplified badges
                        if (!empty($displayTags)) {
                            foreach($displayTags as $t) {
                                $label = $t;
                                $badgeClass = 'bg-secondary';
                                
                                // Map to readable labels and colors
                                if (str_contains($t, 'wcag')) {
                                    // 1. Identify Version for Label
                                    $ver = '2.0';
                                    if (str_contains($t, '21')) $ver = '2.1';
                                    if (str_contains($t, '22')) $ver = '2.2';
                                    
                                    // 2. Identify Level
                                    // Check AAA first (longest match)
                                    if (str_ends_with($t, 'aaa')) {
                                        $label = "WCAG $ver AAA";
                                        $badgeClass = 'bg-primary';
                                    } elseif (str_ends_with($t, 'aa')) {
                                        $label = "WCAG $ver AA";
                                        $badgeClass = 'bg-warning text-dark';
                                    } elseif (str_ends_with($t, 'a')) { 
                                        // This handles wcag2a, wcag21a, wcag22a correctly now
                                        $label = "WCAG $ver A";
                                        $badgeClass = 'bg-danger';
                                    } else {
                                        // Skip specific SC tags that somehow got here (though filtered above)
                                        continue; 
                                    }
                                    
                                    $levelName = substr($label, strrpos($label, ' ')+1); // Expects "A", "AA", "AAA"
                                    $label = "Level $levelName"; // "Level A"

                                } elseif ($t === 'best-practice') {
                                    $label = 'Best Practice';
                                    $badgeClass = 'bg-success';
                                } elseif ($t === 'section508') {
                                    $label = 'Section 508';
                                    $badgeClass = 'bg-secondary';
                                } elseif ($t === 'review-item') {
                                    $label = 'Needs Review';
                                    $badgeClass = 'bg-warning text-dark border border-dark';
                                } elseif (str_starts_with($t, 'cat.')) {
                                    continue;
                                }

                                echo "<span class=\"badge $badgeClass me-1\">" . htmlspecialchars($label) . "</span>";
                            }
                        } else {
                            echo '<span class="text-muted">-</span>';
                        }
                        ?>
                    </td>
                    <td class="text-center">
                        <?php 
                        // Scope / Impact Calculation
                        $impactScore = 0;
                        $badge = '';
                        // Use $totalPages defined in Controller
                        if (isset($totalPages) && $totalPages > 0) {
                            $impactScore = ($issue['page_count'] / $totalPages) * 100;
                            
                            // Use Thresholds defined in Controller
                            $tmplThresh = $tmplThresh ?? 80;
                            $contThresh = $contThresh ?? 10;
                            
                            if ($impactScore >= $tmplThresh) {
                                $badge = '<span class="badge bg-purple text-white" style="background-color: #6f42c1;" title="Appears on >'.$tmplThresh.'% of pages">Template</span>';
                            } elseif ($impactScore <= $contThresh) {
                                $badge = '<span class="badge bg-info text-dark" title="Appears on <'.$contThresh.'% of pages">Content</span>';
                            }
                        }
                        
                        if ($badge) {
                            echo $badge . '<br><small class="text-muted">' . round($impactScore, 0) . '% impact</small>'; 
                        } else {
                            echo '<span class="text-muted small">Common</span><br><small class="text-muted">' . round($impactScore, 0) . '% impact</small>';
                        }
                        ?>
                    </td>
                    <td class="text-center"><?= $issue['page_count'] ?></td>
                    <td class="text-center"><?= $issue['total_count'] ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5" class="text-center py-5 text-success">No issues found! Great job.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
