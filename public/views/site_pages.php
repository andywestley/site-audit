<?php
$currentFilter = $_GET['filter'] ?? 'scannable';
$activeClass = $currentFilter === 'scannable' ? 'active' : '';
$discClass = $currentFilter === 'discovered' ? 'active' : '';

$limit = $limit ?? 25;
$page = $currentPage ?? 1;
$sort = $sort ?? 'url';
$dir = $dir ?? 'ASC';

function getSortUrl($site_id, $filter, $limit, $pageVal, $targetSort, $currentSort, $currentDir, $search = '') {
    $newDir = ($targetSort === $currentSort && strtoupper($currentDir) === 'ASC') ? 'DESC' : 'ASC';
    $url = "site.php?id=$site_id&view=pages&filter=$filter&limit=$limit&page=1&sort=$targetSort&dir=$newDir";
    if ($search) $url .= "&search=" . urlencode($search);
    return $url;
}

function getSortIcon($targetSort, $currentSort, $currentDir) {
    if ($targetSort !== $currentSort) return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1"></i>';
    return strtoupper($currentDir) === 'ASC' 
        ? '<i class="bi bi-arrow-up text-primary ms-1"></i>' 
        : '<i class="bi bi-arrow-down text-primary ms-1"></i>';
}
?>

<div class="card-header">
    <ul class="nav nav-tabs card-header-tabs">
        <li class="nav-item">
            <a class="nav-link <?= $activeClass ?>" href="site.php?id=<?= $site_id ?>&view=pages&filter=scannable<?= $search ? '&search='.urlencode($search) : '' ?>">Active Pages</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $discClass ?>" href="site.php?id=<?= $site_id ?>&view=pages&filter=discovered<?= $search ? '&search='.urlencode($search) : '' ?>">
                Discovered
                <?php if ($currentFilter === 'discovered' && $totalFilteredPages > 0): ?>
                    <span class="badge bg-secondary ms-1"><?= $totalFilteredPages ?></span>
                <?php endif; ?>
            </a>
        </li>
    </ul>
</div>

<div class="card-body p-0">
    <form method="post" action="site.php?id=<?= $site_id ?>" id="pageForm">


        
        <div class="p-2 bg-light border-bottom d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <?php if ($currentFilter === 'discovered' && count($pages) > 0): ?>
                    <div class="form-check ms-2">
                        <input class="form-check-input" type="checkbox" id="selectAll">
                        <label class="form-check-label" for="selectAll">Select All</label>
                    </div>
                    <div class="vr mx-2"></div>
                    <button type="submit" name="action" value="approve_pages" class="btn btn-sm btn-success">
                        <i class="bi bi-check-lg"></i> Approve Selected
                    </button>
                    <button type="submit" name="action" value="delete_pages" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete selected pages?');">
                        <i class="bi bi-trash"></i> Delete Selected
                    </button>
                    <div class="vr mx-2"></div>
                <?php endif; ?>
                
                <div class="input-group input-group-sm" style="width: 250px;">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" id="pathFilter" class="form-control" placeholder="Filter by path..." value="<?= htmlspecialchars($search ?? '') ?>" onkeyup="if(event.key === 'Enter') location.href='site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=' + encodeURIComponent(this.value)">
                </div>

                <div class="vr mx-2"></div>

                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted text-nowrap">Rows:</span>
                    <select class="form-select form-select-sm" style="width: auto;" onchange="location.href='site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=<?= urlencode($search ?? '') ?>&limit=' + this.value">
                        <?php foreach ([10, 25, 50, 100, 250] as $l): ?>
                            <option value="<?= $l ?>" <?= $limit == $l ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($totalPagesCount > 1): ?>
            <nav aria-label="Page navigation">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=<?= urlencode($search ?? '') ?>&page=1" aria-label="First">
                            <span aria-hidden="true">&laquo;&laquo;</span>
                        </a>
                    </li>
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&page=<?= $currentPage - 1 ?>" aria-label="Previous">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>
                    
                    <?php 
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPagesCount, $currentPage + 2);
                    for ($i = $startPage; $i <= $endPage; $i++): 
                    ?>
                        <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                            <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>

                    <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                        <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&page=<?= $currentPage + 1 ?>" aria-label="Next">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                    <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                        <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&page=<?= $totalPagesCount ?>" aria-label="Last">
                            <span aria-hidden="true">&raquo;&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <?php if ($currentFilter === 'discovered'): ?>
                            <th width="40" data-no-sort="true"></th>
                        <?php endif; ?>
                        <th data-no-sort="true">
                            <a href="<?= getSortUrl($site_id, $currentFilter, $limit, $currentPage, 'url', $sort, $dir, $search) ?>" class="text-decoration-none text-dark">
                                URL <?= getSortIcon('url', $sort, $dir) ?>
                            </a>
                        </th>
                        <th data-no-sort="true">
                            <a href="<?= getSortUrl($site_id, $currentFilter, $limit, $currentPage, 'issue_count', $sort, $dir, $search) ?>" class="text-decoration-none text-dark">
                                Issues <?= getSortIcon('issue_count', $sort, $dir) ?>
                            </a>
                        </th>
                        <th data-type="text">Issue categories</th>
                        <th data-sortable="true">
                            <a href="<?= getSortUrl($site_id, $currentFilter, $limit, $currentPage, 'interactivity_score', $sort, $dir, $search) ?>" class="text-decoration-none text-dark">
                                Interactivity <?= getSortIcon('interactivity_score', $sort, $dir) ?>
                            </a>
                        </th>
                        <th data-no-sort="true">
                            <a href="<?= getSortUrl($site_id, $currentFilter, $limit, $currentPage, 'last_scan_duration', $sort, $dir, $search) ?>" class="text-decoration-none text-dark">
                                Time <?= getSortIcon('last_scan_duration', $sort, $dir) ?>
                            </a>
                        </th>
                        <th data-no-sort="true">
                            <a href="<?= getSortUrl($site_id, $currentFilter, $limit, $currentPage, 'last_checked', $sort, $dir, $search) ?>" class="text-decoration-none text-dark">
                                Last Checked <?= getSortIcon('last_checked', $sort, $dir) ?>
                            </a>
                        </th>
                        <th class="text-end" data-no-sort="true">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($pages) > 0): ?>
                        <?php foreach ($pages as $p): ?>
                        <tr>
                            <?php if ($currentFilter === 'discovered'): ?>
                                <td class="text-center">
                                    <input type="checkbox" name="page_ids[]" value="<?= $p['id'] ?>" class="form-check-input page-select">
                                </td>
                            <?php endif; ?>
                            <td>
                                <a href="page.php?id=<?= $p['id'] ?>" class="text-decoration-none fw-bold">
                                    <?= htmlspecialchars($p['url']) ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'scanned'): ?>
                                    <a href="page.php?id=<?= $p['id'] ?>" class="text-decoration-none">
                                        <?= $p['issue_count'] ?>
                                    </a>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border"><?= $p['status'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                if (!empty($p['all_tags'])) {
                                    $rawTags = explode(',', $p['all_tags']);
                                    $uniqueTags = array_unique(array_map('trim', $rawTags));
                                    $displayBadges = [];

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
                                        } elseif ($t === 'best-practice') { $label = 'Best Practice'; $badgeClass = 'bg-success'; }
                                        elseif ($t === 'section508') { $label = 'Section 508'; }
                                        elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                        elseif (str_starts_with($t, 'cat.')) continue;
                                        
                                        $displayBadges[$label] = $badgeClass;
                                    }

                                    $desiredOrder = ["Level A", "Level AA", "Level AAA", "Best Practice", "Section 508", "Needs Review"];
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
                                } else {
                                    echo '<span class="text-muted small">-</span>';
                                }
                                ?>
                            </td>
                            <td>
                                <?php 
                                    $iScore = $p['interactivity_score'] ?? null;
                                    if ($iScore !== null) {
                                        $badgeClass = 'bg-secondary';
                                        if ($iScore > 50) $badgeClass = 'bg-success';
                                        elseif ($iScore > 20) $badgeClass = 'bg-warning text-dark';
                                        
                                        $details = json_decode($p['interactivity_details'] ?? '{}', true);
                                        $title = "Score: $iScore";
                                        if ($details) {
                                            $parts = [];
                                            if (!empty($details['buttons'])) $parts[] = $details['buttons'] . " Buttons";
                                            if (!empty($details['inputs'])) $parts[] = $details['inputs'] . " Inputs";
                                            if (!empty($details['links'])) $parts[] = $details['links'] . " Links";
                                            $title = implode(', ', $parts);
                                        }
                                        
                                        echo "<span class='badge $badgeClass' title='" . htmlspecialchars($title) . "'>$iScore</span>";
                                    } else {
                                        echo '<span class="text-muted small">-</span>';
                                    }
                                ?>
                            </td>
                            <td data-sort="<?= $p['last_scan_duration'] ?? 0 ?>">
                                <?php if (!empty($p['last_scan_duration'])): ?>
                                    <span class="text-muted" title="<?= $p['last_scan_duration'] ?>ms">
                                        <i class="bi bi-stopwatch me-1"></i><?= number_format($p['last_scan_duration'] / 1000, 2) ?>s
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $p['last_checked'] ? htmlspecialchars($p['last_checked']) : '<span class="text-muted">Never</span>' ?></td>
                            <td class="text-end">
                                <?php if ($currentFilter === 'scannable'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-warning rescan-single-page" data-id="<?= $p['id'] ?>" title="Request manual scan">
                                        <i class="bi bi-arrow-clockwise"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?= $currentFilter === 'discovered' ? 7 : 6 ?>" class="text-center py-4 text-muted">
                                <?php if ($currentFilter === 'discovered'): ?>
                                    No discovered pages waiting for approval.
                                <?php else: ?>
                                    No pages found.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>
    
    <?php if ($totalPagesCount > 1): ?>
    <div class="p-3 border-top d-flex justify-content-end">
        <nav aria-label="Page navigation bottom">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=<?= urlencode($search ?? '') ?>&page=1" aria-label="First">
                        <span aria-hidden="true">&laquo;&laquo;</span>
                    </a>
                </li>
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=<?= urlencode($search ?? '') ?>&page=<?= $currentPage - 1 ?>" aria-label="Previous">
                        <span aria-hidden="true">&laquo;</span>
                    </a>
                </li>
                
                <?php 
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPagesCount, $currentPage + 2);
                for ($i = $startPage; $i <= $endPage; $i++): 
                ?>
                    <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=<?= urlencode($search ?? '') ?>&page=<?= $i ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>

                <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                    <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=<?= urlencode($search ?? '') ?>&page=<?= $currentPage + 1 ?>" aria-label="Next">
                        <span aria-hidden="true">&raquo;</span>
                    </a>
                </li>
                <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                    <a class="page-link" href="site.php?id=<?= $site_id ?>&view=pages&filter=<?= $currentFilter ?>&limit=<?= $limit ?>&sort=<?= $sort ?>&dir=<?= $dir ?>&search=<?= urlencode($search ?? '') ?>&page=<?= $totalPagesCount ?>" aria-label="Last">
                        <span aria-hidden="true">&raquo;&raquo;</span>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>


</div>


<script>
document.getElementById('selectAll')?.addEventListener('change', function() {
    document.querySelectorAll('.page-select').forEach(cb => cb.checked = this.checked);
});

document.querySelectorAll('.rescan-single-page').forEach(btn => {
    btn.addEventListener('click', function() {
        const id = this.getAttribute('data-id');
        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        fetch('api/queue_scan.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ page_id: id })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                alert('Page queued for re-scan.');
                location.reload();
            } else {
                alert('Error: ' + (data.error || 'Unknown error'));
                this.disabled = false;
                this.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
            }
        })
        .catch(() => {
            this.disabled = false;
            this.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
        });
    });
});

// Path Filtering Logic
// (Removed: filtering is now handled server-side via the search query parameter)
</script>
