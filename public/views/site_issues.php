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
                <th style="width: 40%">Issue Description <span class="badge bg-secondary rounded-pill ms-1"><?= $uniqueIssuesCount ?></span></th>
                <th style="width: 15%">Category</th>
                <th style="width: 10%">Source</th>
                <th class="text-center" style="width: 15%">Impact / Pages</th>
                <th class="text-center" style="width: 10%">Instances <span class="badge bg-secondary rounded-pill ms-1"><?= $totalInstancesCount ?></span></th>
                <th style="width: 10%"></th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($siteIssues) > 0): ?>
                <?php foreach ($siteIssues as $issue): ?>
                <tr>
                    <td>
                        <div class="fw-bold text-dark">
                            <a href="site.php?id=<?= $site['id'] ?>&view=pages&filter_issue=<?= urlencode($issue['code']) ?>" class="text-decoration-none text-dark">
                                <?= htmlspecialchars($issue['message']) ?>
                            </a>
                        </div>
                        <div class="small text-muted font-monospace"><?= htmlspecialchars($issue['code']) ?></div>
                    </td>
                    <td>
                        <?php
                        $tags = explode(',', $issue['wcag_criteria']);
                        foreach ($tags as $t) {
                            $t = trim($t);
                            if (!$t || preg_match('/^wcag\d{3}$/', $t)) continue;
                            
                            $cls = 'bg-secondary';
                            if (str_contains($t, 'wcag')) {
                                if (str_ends_with($t, 'aaa')) $cls = 'bg-primary';
                                elseif (str_ends_with($t, 'aa')) $cls = 'bg-warning text-dark';
                                elseif (str_ends_with($t, 'a')) $cls = 'bg-danger';
                            }
                            if ($t === 'best-practice') $cls = 'bg-success';
                            if ($t === 'review-item') $cls = 'bg-warning text-dark border border-dark';
                            
                            echo "<span class='badge $cls me-1'>" . htmlspecialchars($t) . "</span>";
                        }
                        ?>
                    </td>
                    <td>
                        <?php
                        $src = $issue['source_type'] ?? 'static';
                        $badgeCls = 'bg-secondary';
                        $icon = 'bi-code-slash';
                        
                        if ($src === 'journey') { $badgeCls = 'bg-purple text-white'; $icon = 'bi-diagram-3'; }
                        if ($src === 'heuristic') { $badgeCls = 'bg-info text-dark'; $icon = 'bi-eye'; }
                        ?>
                        <span class="badge <?= $badgeCls ?>">
                            <i class="bi <?= $icon ?> me-1"></i> <?= ucfirst($src) ?>
                        </span>
                    </td>
                    <td class="text-center">
                        <div class="fs-5 fw-bold"><?= number_format($issue['page_count']) ?></div>
                        <div class="small text-muted">avg</div>
                    </td>
                    <td class="text-center">
                        <div class="fs-5 fw-bold"><?= number_format($issue['total_count']) ?></div>
                    </td>
                    <td class="text-end">
                        <a href="site.php?id=<?= $site['id'] ?>&view=pages&filter_issue=<?= urlencode($issue['code']) ?>" 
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
