<?php
/**
 * @file site_pages.php
 * @description Comprehensive list of scanned pages with multi-engine issue counts and pagination support.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 */
// Support both direct include (from site.php) and AJAX include (from site_pages_render.php)
$currentFilter = $filter ?? $_GET['filter'] ?? 'scannable';
$activeClass = $currentFilter === 'scannable' ? 'active' : '';
$discClass = $currentFilter === 'discovered' ? 'active' : '';

$limit = $limit ?? $_GET['limit'] ?? 25;
$currentPage = $currentPage ?? $_GET['page'] ?? 1;
$sort = $sort ?? $_GET['sort'] ?? 'url';
$dir = $dir ?? $_GET['dir'] ?? 'ASC';
$search = $search ?? $_GET['search'] ?? '';

function getSortIcon($targetSort, $currentSort, $currentDir) {
    if ($targetSort !== $currentSort) return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1"></i>';
    return strtoupper($currentDir) === 'ASC' 
        ? '<i class="bi bi-arrow-up text-primary ms-1"></i>' 
        : '<i class="bi bi-arrow-down text-primary ms-1"></i>';
}

if (!($isAjax ?? false)): ?>
<div id="pagesTableContainer">
<?php endif; ?>

<div class="card-header d-flex align-items-center justify-content-between">
    <ul class="nav nav-tabs card-header-tabs">
        <li class="nav-item">
            <a class="nav-link <?= $activeClass ?>" href="javascript:void(0)" onclick="refreshPages({filter: 'scannable', page: 1})">
                Active Pages
                <?php if (($activeCount ?? 0) > 0): ?>
                    <span class="badge bg-secondary ms-1"><?= $activeCount ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $discClass ?>" href="javascript:void(0)" onclick="refreshPages({filter: 'discovered', page: 1})">
                Discovered
                <?php if (($discoveredCount ?? 0) > 0): ?>
                    <span class="badge bg-warning text-dark ms-1"><?= $discoveredCount ?></span>
                <?php endif; ?>
            </a>
        </li>
    </ul>
    <div>
        <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 shadow-sm" data-bs-toggle="modal" data-bs-target="#addPagesModal">
            <i class="bi bi-plus-circle"></i> <span>Add Page(s)</span>
        </button>
    </div>
</div>

<div class="card-body p-0">
    <form method="get" action="index.php" id="pageForm">
        <input type="hidden" name="filter" value="<?= htmlspecialchars($currentFilter) ?>">
        <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
        <input type="hidden" name="dir" value="<?= htmlspecialchars($dir) ?>">
        <input type="hidden" name="limit" value="<?= htmlspecialchars($limit) ?>">


        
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
                    <button type="submit" name="action" value="approve_all_discovered" class="btn btn-sm btn-outline-success" onclick="return confirm('Approve and queue ALL <?= $discoveredCount ?? count($pages) ?> discovered pages for scanning?');">
                        <i class="bi bi-check-all"></i> Approve All
                    </button>
                    <button type="submit" name="action" value="delete_pages" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete selected pages?');">
                        <i class="bi bi-trash"></i> Delete Selected
                    </button>
                    <div class="vr mx-2"></div>
                <?php endif; ?>
                
                <div class="input-group input-group-sm position-relative" style="width: 260px;">
                    <span class="input-group-text" id="searchIconContainer">
                        <i class="bi bi-search" id="searchIcon"></i>
                        <span class="spinner-border spinner-border-sm d-none" id="searchSpinner"></span>
                    </span>
                    <input type="text" id="pathFilter" name="search" class="form-control pe-4" placeholder="Filter URL (plain or /regex/)..." value="<?= htmlspecialchars($search ?? '') ?>">
                    <button type="button" id="btnClearPathFilter" class="btn btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-1 p-0 text-decoration-none <?= empty($search) ? 'd-none' : '' ?>" style="z-index: 5;" aria-label="Clear filter">
                        <i class="bi bi-x-circle-fill"></i>
                    </button>
                </div>

                <div class="vr mx-2"></div>

                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted text-nowrap">Rows:</span>
                    <select class="form-select form-select-sm" style="width: auto;" onchange="refreshPages({limit: this.value, page: 1})">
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
                        <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: 1})" aria-label="First">
                            <span aria-hidden="true">&laquo;&laquo;</span>
                        </a>
                    </li>
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $currentPage - 1 ?>})" aria-label="Previous">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>
                    
                    <?php 
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPagesCount, $currentPage + 2);
                    for ($i = $startPage; $i <= $endPage; $i++): 
                    ?>
                        <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                            <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $i ?>})"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>

                    <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                        <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $currentPage + 1 ?>})" aria-label="Next">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                    <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                        <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $totalPagesCount ?>})" aria-label="Last">
                            <span aria-hidden="true">&raquo;&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>

        <!-- Desktop Table View -->
        <div class="table-responsive d-none d-md-block">
            <table class="table table-sm table-hover mb-0 align-middle" style="font-size: 0.85rem;">
                <thead class="table-light">
                    <tr>
                        <?php if ($currentFilter === 'discovered'): ?>
                            <th style="width: 40px;" class="text-center">
                                <input type="checkbox" id="selectAll" class="form-check-input">
                            </th>
                        <?php endif; ?>
                        <th data-sortable="true">
                            <a href="javascript:void(0)" onclick="refreshPages({sort: 'url', dir: '<?= ($sort === 'url' && $dir === 'ASC') ? 'DESC' : 'ASC' ?>'})" class="text-decoration-none text-dark">
                                Target URL <?= getSortIcon('url', $sort, $dir) ?>
                            </a>
                        </th>
                        <th class="text-center border-start bg-light" style="width: 7%">Issues <span class="small opacity-50 fw-normal">U/I</span></th>
                        <th class="text-center border-start text-danger" style="width: 7%">Static <span class="small opacity-50 fw-normal">U/I</span></th>
                        <th class="text-center border-start text-teal" style="width: 7%">Journey <span class="small opacity-50 fw-normal">U/I</span></th>
                        <th class="text-center border-start text-warning" style="width: 7%">Heuristic <span class="small opacity-50 fw-normal">U/I</span></th>
                        <th class="text-center border-start text-dark" style="width: 7%">Insights <span class="small opacity-50 fw-normal">U/I</span></th>
                        <th class="text-center border-start text-indigo" style="width: 7%">Metadata <span class="small opacity-50 fw-normal">U/I</span></th>
                        <th class="text-center border-start text-purple" style="width: 7%">Content <span class="small opacity-50 fw-normal">U/I</span></th>
                        <th class="text-center border-start text-info" style="width: 7%">Neuro <span class="small opacity-50 fw-normal">U/I</span></th>

                        <th data-sortable="true" class="text-center border-start text-pink" style="width: 7%">
                            <a href="javascript:void(0)" onclick="refreshPages({sort: 'values_score', dir: '<?= ($sort === 'values_score' && $dir === 'ASC') ? 'DESC' : 'ASC' ?>'})" class="text-decoration-none text-pink d-block">
                                Brand <?= getSortIcon('values_score', $sort, $dir) ?>
                            </a>
                        </th>
                        <th class="text-center border-start">Dur</th>
                        <th class="text-center border-start">Last Scan</th>
                        <th class="text-end border-start">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($pages) > 0): ?>
                        <?php foreach ($pages as $p): ?>
                        <?php $isJourney = str_starts_with($p['url'], 'JOURNEY:'); ?>
                        <tr>
                            <?php if ($currentFilter === 'discovered'): ?>
                                <td class="text-center">
                                    <input type="checkbox" name="page_ids[]" value="<?= $p['id'] ?>" class="form-check-input page-select">
                                </td>
                            <?php endif; ?>
                            <td>
                                <a href="/site/<?= $site_id ?>/pages/<?= $p['id'] ?>/" class="text-decoration-none fw-bold">
                                    <?php if ($isJourney): ?>
                                        <i class="bi bi-diagram-3 me-1 text-info"></i>
                                    <?php endif; ?>
                                    <span class="text-break d-inline-block" style="max-width: 400px;"><?= htmlspecialchars(formatUrlPath($p['url'], $site['base_url'])) ?></span>
                                </a>
                                <?= renderPageQueueBadge($p['status'] ?? null) ?>
                            </td>
                            
                            <!-- TOTALS -->
                            <td class="text-center border-start bg-light">
                                <span class="fs-6 fw-bold"><?= $p['distinct_issue_count'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['issue_count'] ?? 0 ?></span>
                            </td>
                            
                            <!-- STATIC -->
                            <td class="text-center border-start">
                                <span class="fs-6 fw-bold"><?= $p['count_static_unique'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['count_static_instances'] ?? 0 ?></span>
                            </td>

                            <!-- JOURNEY -->
                            <td class="text-center border-start">
                                <span class="fs-6 fw-bold"><?= $p['count_journey_unique'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['count_journey_instances'] ?? 0 ?></span>
                            </td>
                            
                            <!-- HEURISTIC -->
                            <td class="text-center border-start">
                                <span class="fs-6 fw-bold"><?= $p['count_heuristic_unique'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['count_heuristic_instances'] ?? 0 ?></span>
                            </td>
                            
                            <!-- INSIGHTS -->
                            <td class="text-center border-start">
                                <span class="fs-6 fw-bold"><?= $p['count_insights_unique'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['count_insights_instances'] ?? 0 ?></span>
                            </td>

                            <!-- METADATA -->
                            <td class="text-center border-start">
                                <span class="fs-6 fw-bold"><?= $p['count_metadata_unique'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['count_metadata_instances'] ?? 0 ?></span>
                            </td>

                            <!-- CONTENT -->
                            <td class="text-center border-start">
                                <span class="fs-6 fw-bold"><?= $p['count_content_unique'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['count_content_instances'] ?? 0 ?></span>
                            </td>

                            <!-- NEURODIVERGENT -->
                            <td class="text-center border-start">
                                <span class="fs-6 fw-bold"><?= $p['count_neurodivergence_unique'] ?? 0 ?></span>
                                <span class="small text-muted">/ <?= $p['count_neurodivergence_instances'] ?? 0 ?></span>
                            </td>
                            
                            <td class="text-center border-start">
                                <?php 
                                    $vScore = $p['values_score'] ?? null;
                                    echo ($vScore !== null) ? "<span class=\"fs-6 fw-bold text-pink\">$vScore%</span>" : '<span class="text-muted small">-</span>';
                                ?>
                            </td>
                            <td class="text-center small border-start">
                                <?= !empty($p['last_scan_duration']) ? number_format($p['last_scan_duration'] / 1000, 1) . 's' : '-' ?>
                            </td>
                            <td class="text-center small text-muted border-start">
                                <?php if (isPageQueued($p['status'] ?? null)): ?>
                                    <span class="text-warning-emphasis fw-semibold"><?= ($p['status'] ?? '') === 'processing' ? 'Scanning...' : 'Queued' ?></span>
                                <?php elseif (($p['status'] ?? '') === 'error' || ($p['status'] ?? '') === 'unscannable'): ?>
                                    <span class="text-danger fw-semibold" title="<?= htmlspecialchars($p['last_checked'] ? 'Failed on ' . date('M j, H:i', strtotime($p['last_checked'])) : 'Scan failed') ?>">
                                        <i class="bi bi-exclamation-circle me-1"></i>Failed
                                    </span>
                                <?php else: ?>
                                    <?= !empty($p['last_checked']) ? '<span class="utc-time" data-format="friendly" data-utc="' . htmlspecialchars($p['last_checked']) . '">' . htmlspecialchars(date('M j, H:i', strtotime($p['last_checked']))) . '</span>' : 'Never' ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end border-start">
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                        Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item queue-high-priority" href="#" data-id="<?= $p['id'] ?>"><i class="bi bi-lightning-fill text-warning me-2"></i>Queue (High Priority)</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="/site/<?= $site_id ?>/pages/<?= $p['id'] ?>/">View Full Report</a></li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?= $currentFilter === 'discovered' ? 14 : 13 ?>" class="text-center py-4 text-muted">
                                <?php if ($currentFilter === 'discovered'): ?>
                                    <div class="py-2">
                                        <i class="bi bi-check2-circle text-success fs-3 d-block mb-2"></i>
                                        No discovered pages waiting for approval.
                                    </div>
                                <?php elseif (($discoveredCount ?? 0) > 0): ?>
                                    <div class="py-3">
                                        <i class="bi bi-compass text-warning fs-3 d-block mb-2"></i>
                                        <p class="mb-1 text-dark fw-semibold">No active pages currently scannable.</p>
                                        <p class="text-muted small mb-3">Found <strong><?= $discoveredCount ?></strong> discovered page(s) waiting in the Discovered queue.</p>
                                        <button type="button" class="btn btn-sm btn-primary" onclick="refreshPages({filter: 'discovered', page: 1})">
                                            <i class="bi bi-box-arrow-in-right me-1"></i> View &amp; Approve <?= $discoveredCount ?> Discovered Page(s)
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="py-2">
                                        No pages found.
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Mobile Stacked Card View -->
        <div class="d-md-none border-top">
            <?php if (count($pages) > 0): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($pages as $p): ?>
                    <?php $isJourney = str_starts_with($p['url'], 'JOURNEY:'); ?>
                    <div class="list-group-item p-3">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <?php if ($currentFilter === 'discovered'): ?>
                                    <input type="checkbox" name="page_ids[]" value="<?= $p['id'] ?>" class="form-check-input page-select flex-shrink-0">
                                <?php endif; ?>
                                <a href="/site/<?= $site_id ?>/pages/<?= $p['id'] ?>/" class="text-decoration-none fw-bold text-dark text-break" style="font-size: 0.95rem;">
                                    <?php if ($isJourney): ?>
                                        <i class="bi bi-diagram-3 me-1 text-info"></i>
                                    <?php endif; ?>
                                    <?= htmlspecialchars(formatUrlPath($p['url'], $site['base_url'])) ?>
                                </a>
                                <?= renderPageQueueBadge($p['status'] ?? null) ?>
                            </div>
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                    Actions
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                    <li><a class="dropdown-item queue-high-priority" href="#" data-id="<?= $p['id'] ?>"><i class="bi bi-lightning-fill text-warning me-2"></i>Queue (High Priority)</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="/site/<?= $site_id ?>/pages/<?= $p['id'] ?>/">View Full Report</a></li>
                                </ul>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-1 align-items-center mb-3">
                            <span class="badge bg-light text-dark border" style="font-size: 0.75rem;">
                                Total: <?= $p['distinct_issue_count'] ?? 0 ?> / <?= $p['issue_count'] ?? 0 ?>
                            </span>
                            <?php if ($p['count_static_unique'] ?? 0): ?>
                                <span class="badge bg-danger" style="font-size: 0.75rem;">Static: <?= $p['count_static_unique'] ?>/<?= $p['count_static_instances'] ?></span>
                            <?php endif; ?>
                            <?php if ($p['count_journey_unique'] ?? 0): ?>
                                <span class="badge bg-teal text-white" style="font-size: 0.75rem;">Journey: <?= $p['count_journey_unique'] ?>/<?= $p['count_journey_instances'] ?></span>
                            <?php endif; ?>
                            <?php if ($p['count_heuristic_unique'] ?? 0): ?>
                                <span class="badge bg-warning text-dark" style="font-size: 0.75rem;">Heur: <?= $p['count_heuristic_unique'] ?>/<?= $p['count_heuristic_instances'] ?></span>
                            <?php endif; ?>
                            <?php if ($p['count_insights_unique'] ?? 0): ?>
                                <span class="badge bg-dark" style="font-size: 0.75rem;">Insights: <?= $p['count_insights_unique'] ?>/<?= $p['count_insights_instances'] ?></span>
                            <?php endif; ?>
                            <?php if ($p['count_metadata_unique'] ?? 0): ?>
                                <span class="badge bg-indigo text-white" style="font-size: 0.75rem;">Meta: <?= $p['count_metadata_unique'] ?>/<?= $p['count_metadata_instances'] ?></span>
                            <?php endif; ?>
                            <?php if ($p['count_content_unique'] ?? 0): ?>
                                <span class="badge bg-purple text-white" style="font-size: 0.75rem;">Content: <?= $p['count_content_unique'] ?>/<?= $p['count_content_instances'] ?></span>
                            <?php endif; ?>
                            <?php if ($p['count_neurodivergence_unique'] ?? 0): ?>
                                <span class="badge bg-info text-white" style="font-size: 0.75rem;">Neuro: <?= $p['count_neurodivergence_unique'] ?>/<?= $p['count_neurodivergence_instances'] ?></span>
                            <?php endif; ?>
                            <?php 
                                $vScore = $p['values_score'] ?? null;
                                if ($vScore !== null): ?>
                                    <span class="badge bg-pink text-white" style="font-size: 0.75rem;">Resonance: <?= $vScore ?>%</span>
                                <?php endif; ?>
                        </div>

                        <div class="d-flex justify-content-between align-items-center small text-muted pt-2 border-top">
                            <div>
                                <?php if (($p['status'] ?? '') === 'error' || ($p['status'] ?? '') === 'unscannable'): ?>
                                    <span class="text-danger fw-semibold"><i class="bi bi-exclamation-circle me-1"></i>Scan Failed</span>
                                <?php else: ?>
                                    Last checked: <?= !empty($p['last_checked']) ? '<span class="utc-time" data-format="friendly" data-utc="' . htmlspecialchars($p['last_checked']) . '">' . htmlspecialchars(date('M j, H:i', strtotime($p['last_checked']))) . '</span>' : 'Never' ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <i class="bi bi-stopwatch"></i> <?= !empty($p['last_scan_duration']) ? number_format($p['last_scan_duration'] / 1000, 1) . 's' : '-' ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-4 text-muted p-3">
                    <?php if ($currentFilter === 'discovered'): ?>
                        <div class="py-2">
                            <i class="bi bi-check2-circle text-success fs-3 d-block mb-2"></i>
                            No discovered pages waiting for approval.
                        </div>
                    <?php elseif (($discoveredCount ?? 0) > 0): ?>
                        <div class="py-3">
                            <i class="bi bi-compass text-warning fs-3 d-block mb-2"></i>
                            <p class="mb-1 text-dark fw-semibold">No active pages currently scannable.</p>
                            <p class="text-muted small mb-3">Found <strong><?= $discoveredCount ?></strong> discovered page(s) waiting in the Discovered queue.</p>
                            <button type="button" class="btn btn-sm btn-primary" onclick="refreshPages({filter: 'discovered', page: 1})">
                                <i class="bi bi-box-arrow-in-right me-1"></i> View &amp; Approve <?= $discoveredCount ?> Discovered Page(s)
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="py-2">
                            No pages found.
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </form>
    
    <?php if ($totalPagesCount > 1): ?>
    <div class="p-3 border-top d-flex justify-content-end">
        <nav aria-label="Page navigation bottom">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: 1})" aria-label="First">
                        <span aria-hidden="true">&laquo;&laquo;</span>
                    </a>
                </li>
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $currentPage - 1 ?>})" aria-label="Previous">
                        <span aria-hidden="true">&laquo;</span>
                    </a>
                </li>
                
                <?php 
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPagesCount, $currentPage + 2);
                for ($i = $startPage; $i <= $endPage; $i++): 
                ?>
                    <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $i ?>})"><?= $i ?></a>
                    </li>
                <?php endfor; ?>

                <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                    <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $currentPage + 1 ?>})" aria-label="Next">
                        <span aria-hidden="true">&raquo;</span>
                    </a>
                </li>
                <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                    <a class="page-link" href="javascript:void(0)" onclick="refreshPages({page: <?= $totalPagesCount ?>})" aria-label="Last">
                        <span aria-hidden="true">&raquo;&raquo;</span>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>


</div>


<?php if (!($isAjax ?? false)): ?>
</div>

<script>
(function() {
    // Current state
    let state = {
        id: '<?= $site_id ?>',
        filter: '<?= $currentFilter ?>',
        limit: '<?= $limit ?>',
        page: '<?= $currentPage ?>',
        sort: '<?= $sort ?>',
        dir: '<?= $dir ?>',
        search: '<?= addslashes($search ?? '') ?>'
    };

    window.refreshPages = function(newParams) {
        state = { ...state, ...newParams };
        
        const container = document.getElementById('pagesTableContainer');
        const icon = document.getElementById('searchIcon');
        const spinner = document.getElementById('searchSpinner');
        
        container.style.opacity = '0.5';
        container.style.pointerEvents = 'none';
        
        if (icon && spinner) {
            icon.classList.add('d-none');
            spinner.classList.remove('d-none');
        }

        const query = new URLSearchParams(state).toString();
        fetch('/api/site_pages_render.php?' + query)
            .then(res => res.text())
            .then(html => {
                container.innerHTML = html;
                container.style.opacity = '1';
                container.style.pointerEvents = 'auto';
                
                // No need to reset icons here because internalHTML replacement 
                // will reset the container to the non-loading state from PHP
                
                // Update URL without reload to keep shareable links
                let newUrl = window.location.pathname;
                
                // Construct clean path-based URL for paging
                if (state.page > 1) {
                    // Check if we already have /page/ in the path
                    if (newUrl.includes('/page/')) {
                        newUrl = newUrl.replace(/\/page\/[0-9]+\/?/, '/page/' + state.page + '/');
                    } else {
                        newUrl = newUrl.replace(/\/?$/, '/page/' + state.page + '/');
                    }
                } else {
                    // Remove /page/N/ if we're on page 1
                    newUrl = newUrl.replace(/\/page\/[0-9]+\/?$/, '/');
                }
                
                // Ensure it ends with a slash if appropriate
                if (!newUrl.endsWith('/') && !newUrl.includes('?')) newUrl += '/';

                // Add other params as query string
                const queryParams = new URLSearchParams({...state});
                queryParams.delete('page');
                queryParams.delete('id'); // ID is in the path
                
                const queryString = queryParams.toString();
                if (queryString) {
                    newUrl += '?' + queryString;
                }

                window.history.replaceState(state, '', newUrl);

                // Restore focus to search input if it was active
                const filterInput = document.getElementById('pathFilter');
                if (filterInput) {
                    filterInput.focus();
                    // Put cursor at end
                    const val = filterInput.value;
                    filterInput.value = '';
                    filterInput.value = val;
                }
            })
            .catch(err => {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Failed to refresh pages', { error: err.message });
                container.style.opacity = '1';
                container.style.pointerEvents = 'auto';
                if (icon && spinner) {
                    icon.classList.remove('d-none');
                    spinner.classList.add('d-none');
                }
                if (typeof window.showToast !== 'undefined') window.showToast('Failed to update table.', 'danger');
            });
    };

    // Re-bind Select All for the new HTML
    document.addEventListener('change', function(e) {
        if (e.target.id === 'selectAll') {
            document.querySelectorAll('.page-select').forEach(cb => cb.checked = e.target.checked);
        }
    });

    // Handle Enter key on path filter
    document.addEventListener('keydown', function(e) {
        if (e.target.id === 'pathFilter' && (e.key === 'Enter' || e.keyCode === 13)) {
            e.preventDefault();
            refreshPages({ search: e.target.value.trim(), page: 1 });
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target.id === 'pathFilter') {
            const clearBtn = document.getElementById('btnClearPathFilter');
            if (clearBtn) {
                clearBtn.classList.toggle('d-none', !e.target.value.trim());
            }
        }
    });

    document.addEventListener('click', function(e) {
        const clearBtn = e.target.closest('#btnClearPathFilter');
        if (clearBtn) {
            const input = document.getElementById('pathFilter');
            if (input) {
                input.value = '';
                clearBtn.classList.add('d-none');
                refreshPages({ search: '', page: 1 });
            }
        }
    });

    // Re-bind Rescan buttons
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.rescan-single-page, .queue-high-priority');
        if (btn) {
            const id = btn.getAttribute('data-id');
            const isHighPriority = btn.classList.contains('queue-high-priority');
            
            btn.disabled = true;
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

            fetch('/api/queue_scan.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ 
                    page_id: id,
                    priority: isHighPriority ? 'high' : 'normal'
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast !== 'undefined') window.showToast(isHighPriority ? 'Page queued as HIGH PRIORITY.' : 'Page queued for re-scan.', 'success');
                    refreshPages({}); // Refresh the current view
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + (data.error || 'Unknown error'), 'danger');
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            });
        }
    });

    // Handle Add Pages Modal Form Submission
    const addPagesForm = document.getElementById('addPagesForm');
    if (addPagesForm) {
        addPagesForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const textarea = document.getElementById('manualPagesInput');
            const queueCheck = document.getElementById('queueImmediatelyCheck');
            const alertBox = document.getElementById('addPagesAlert');
            const submitBtn = document.getElementById('btnSubmitAddPages');
            const submitBtnText = document.getElementById('btnSubmitAddPagesText');

            const urls = textarea.value.trim();
            if (!urls) {
                alertBox.className = 'alert alert-danger';
                alertBox.textContent = 'Please enter at least one URL or relative path.';
                alertBox.classList.remove('d-none');
                return;
            }

            // Disable button and show spinner
            submitBtn.disabled = true;
            submitBtnText.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Adding...';
            alertBox.classList.add('d-none');

            fetch('/api/add_pages.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    site_id: '<?= $site_id ?>',
                    urls: urls,
                    queue_now: queueCheck ? queueCheck.checked : true,
                    priority: (queueCheck && queueCheck.checked) ? 10 : 0
                })
            })
            .then(res => res.json().then(data => ({ status: res.status, ok: res.ok, data })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    textarea.value = '';
                    const modalEl = document.getElementById('addPagesModal');
                    if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                        const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                        if (modalInstance) modalInstance.hide();
                    }

                    if (typeof window.showToast !== 'undefined') {
                        window.showToast(data.message || 'Pages added successfully.', 'success');
                    }
                    
                    // Refresh pages table
                    refreshPages({});
                } else {
                    let errMsg = data.error || 'Failed to add pages.';
                    if (data.invalid && data.invalid.length > 0) {
                        errMsg += ' Invalid entries: ' + data.invalid.map(i => i.url + ' (' + i.reason + ')').join(', ');
                    }
                    alertBox.className = 'alert alert-danger';
                    alertBox.textContent = errMsg;
                    alertBox.classList.remove('d-none');
                }
            })
            .catch(err => {
                alertBox.className = 'alert alert-danger';
                alertBox.textContent = 'Network or server error occurred: ' + err.message;
                alertBox.classList.remove('d-none');
            })
            .finally(() => {
                submitBtn.disabled = false;
                submitBtnText.textContent = 'Add and Queue Pages';
            });
        });
    }

})();
</script>

<!-- Modal: Add Pages Manually -->
<div class="modal fade" id="addPagesModal" tabindex="-1" aria-labelledby="addPagesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h2 class="modal-title h5 d-flex align-items-center gap-2" id="addPagesModalLabel">
                    <i class="bi bi-plus-circle-fill text-primary"></i>
                    <span>Add Pages to Audit Queue</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addPagesForm" method="post" action="./">
                <input type="hidden" name="action" value="add_pages">
                <div class="modal-body p-4">
                    <div class="alert alert-light border d-flex align-items-center justify-content-between p-2 px-3 mb-3 small">
                        <div>
                            <span class="text-muted me-1">Site Base URL:</span>
                            <code class="fw-bold"><?= htmlspecialchars($site['base_url'] ?? '') ?></code>
                        </div>
                        <span class="badge bg-light text-secondary border">Relative or Absolute URLs</span>
                    </div>

                    <div id="addPagesAlert" class="alert d-none" role="alert"></div>

                    <div class="mb-3">
                        <label for="manualPagesInput" class="form-label fw-semibold">
                            Page URLs or Paths <span class="text-danger">*</span>
                        </label>
                        <textarea class="form-control font-monospace" id="manualPagesInput" name="urls" rows="6" placeholder="/about-us&#10;/services/audit&#10;https://example.com/blog/new-post" style="font-size: 0.9rem;" required></textarea>
                        <div class="form-text small text-muted mt-1">
                            Enter one URL or path per line. Relative paths (e.g. <code>/contact</code>) will automatically resolve to the site domain.
                        </div>
                    </div>

                    <div class="p-3 bg-light rounded-2 border">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="queueImmediatelyCheck" name="queue_now" value="1" checked>
                            <label class="form-check-label fw-semibold" for="queueImmediatelyCheck">
                                Queue for immediate scan (High Priority)
                            </label>
                            <div class="text-muted small">
                                When enabled, added pages will be prioritized at the front of the queue so the worker processes them immediately.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light px-4 py-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitAddPages" class="btn btn-primary d-inline-flex align-items-center gap-2">
                        <i class="bi bi-cloud-plus-fill"></i>
                        <span id="btnSubmitAddPagesText">Add and Queue Pages</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
