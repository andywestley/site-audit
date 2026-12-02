<?php
/**
 * @file terms.php
 * @description View for reviewing unique flagged words/terms across a site with options to approve site-wide or leave to be fixed.
 * 
 * @package Site Audit\Site\Content
 * @author  Site Audit
 */

require_once __DIR__ . '/../boot.php';

$contentService = new \App\ContentInsightService();
$summary = $contentService->getFlaggedTermsForSite($db->getPdo(), (int)$site['id']);

$terms = $summary['terms'];
$totalUnique = $summary['total_unique'];
$totalOccurrences = $summary['total_occurrences'];
$flaggedCount = $summary['flagged_count'];
$approvedCount = $summary['approved_count'];

$highlightWord = trim($_GET['highlight'] ?? '');
$initialFilterCode = trim($_GET['filter_code'] ?? '');
$initialFilterStatus = trim($_GET['filter_status'] ?? 'all');

$breadcrumbs[] = ['label' => 'Content & Quality', 'url' => "/site/content/?site_id=" . $site['id']];
$breadcrumbs[] = ['label' => 'Flagged Terms Review'];

require_once __DIR__ . '/../../includes/header.php';
?>

<?php require __DIR__ . '/../../views/section_header.php'; ?>
<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <a href="/site/content/?site_id=<?= (int)$site['id'] ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Content Engine
        </a>
        <a href="/site/<?= (int)$site['id'] ?>/settings/" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-gear me-1"></i> Site Settings
        </a>
    </div>
    <div class="text-muted small">
        <i class="bi bi-info-circle me-1"></i> Terms approved here apply site-wide and are saved in the site's allowed terms.
    </div>
</div>

<!-- Header & Explanation Banner -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <h1 class="h4 fw-bold mb-1 text-dark">
                    <i class="bi bi-card-checklist text-primary me-2"></i> Flagged Content Words &amp; Terms Review
                </h1>
                <p class="text-muted mb-0">
                    Review unique words and phrases flagged across <strong><?= htmlspecialchars($site['name']) ?></strong> for plain language, inclusive terminology, profanities, filler words, or word overuse. You can approve words site-wide or leave them to be fixed.
                </p>
            </div>
            <div class="d-flex gap-2">
                <a href="/site/<?= (int)$site['id'] ?>/settings/#accordion-content" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-sliders me-1"></i> Manage Allowlist in Settings
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Metric Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body p-3">
                <div class="text-muted text-uppercase small fw-bold">Unique Flagged Terms</div>
                <div class="fs-2 fw-bold text-dark my-1" id="statTotalUnique"><?= number_format($totalUnique) ?></div>
                <small class="text-muted">Distinct words / phrases</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-danger">
            <div class="card-body p-3">
                <div class="text-muted text-uppercase small fw-bold">Active Flagged Instances</div>
                <div class="fs-2 fw-bold text-dark my-1" id="statTotalOccurrences"><?= number_format($totalOccurrences) ?></div>
                <small class="text-muted">Occurrences across site</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body p-3">
                <div class="text-muted text-uppercase small fw-bold">To Be Fixed</div>
                <div class="fs-2 fw-bold text-warning my-1" id="statFlaggedCount"><?= number_format($flaggedCount) ?></div>
                <small class="text-muted">Currently active / pending</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body p-3">
                <div class="text-muted text-uppercase small fw-bold">Approved Site-Wide</div>
                <div class="fs-2 fw-bold text-success my-1" id="statApprovedCount"><?= number_format($approvedCount) ?></div>
                <small class="text-muted">In site allowlist</small>
            </div>
        </div>
    </div>
</div>

<!-- Filter Toolbar & Bulk Actions Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-3">
        <div class="row g-2 align-items-center justify-content-between">
            <!-- Search & Filters -->
            <div class="col-12 col-lg-8 d-flex flex-wrap align-items-center gap-2">
                <div class="input-group input-group-sm" style="max-width: 280px;">
                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" id="termSearchInput" class="form-control border-start-0" placeholder="Filter terms, reason, rule..." value="" aria-label="Search terms">
                    <button class="btn btn-outline-secondary d-none" type="button" id="btnClearSearch"><i class="bi bi-x"></i></button>
                </div>

                <div class="btn-group btn-group-sm" role="group" aria-label="Filter by approval status">
                    <button type="button" class="btn btn-outline-secondary js-filter-status active" data-status="all">
                        All (<span class="js-cnt-all"><?= $totalUnique ?></span>)
                    </button>
                    <button type="button" class="btn btn-outline-warning text-dark js-filter-status" data-status="flagged">
                        To Fix (<span class="js-cnt-flagged"><?= $flaggedCount ?></span>)
                    </button>
                    <button type="button" class="btn btn-outline-success js-filter-status" data-status="approved">
                        Approved (<span class="js-cnt-approved"><?= $approvedCount ?></span>)
                    </button>
                </div>

                <select id="ruleScopeFilter" class="form-select form-select-sm" style="max-width: 220px;" aria-label="Filter by rule">
                    <option value="" selected>All Rule Types</option>
                    <option value="coga-simplify">Plain Language / Jargon</option>
                    <option value="coga-equality">Inclusive Language</option>
                    <option value="coga-profane">Profanity</option>
                    <option value="coga-cliches">Clichés &amp; Idioms</option>
                    <option value="coga-intensify">Filler Words</option>
                    <option value="coga-overuse">Word Overuse</option>
                </select>
            </div>

            <!-- Bulk Toolbar (Dynamic) -->
            <div class="col-12 col-lg-4 d-flex justify-content-lg-end align-items-center gap-2">
                <div id="bulkActionsToolbar" class="d-none align-items-center gap-2 flex-wrap">
                    <span class="badge bg-primary px-2 py-1 fs-6"><span id="selectedCount">0</span> selected</span>
                    <button type="button" id="btnBulkApprove" class="btn btn-sm btn-success shadow-sm">
                        <i class="bi bi-patch-check me-1"></i> Approve Selected
                    </button>
                    <button type="button" id="btnBulkLeave" class="btn btn-sm btn-outline-secondary shadow-sm">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Leave to Fix
                    </button>
                    <button type="button" id="btnBulkDeselect" class="btn btn-sm btn-link text-muted p-0 ms-1">
                        Clear
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Main Terms Table Card -->
<div class="card shadow-sm border-0 mb-5">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="termsTable" style="font-size: 0.9rem;">
            <thead class="table-light">
                <tr>
                    <th style="width: 40px;" class="text-center">
                        <input class="form-check-input" type="checkbox" id="selectAllCheckbox" aria-label="Select all terms">
                    </th>
                    <th style="min-width: 170px;">Word / Flagged Term</th>
                    <th style="min-width: 260px;">Flag Reason &amp; Rule</th>
                    <th style="min-width: 140px;" class="text-center">Site Occurrences</th>
                    <th style="min-width: 130px;" class="text-center">Status</th>
                    <th style="min-width: 180px;" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="termsTableBody">
                <?php if (empty($terms)): ?>
                <tr id="noTermsRow">
                    <td colspan="6" class="text-center py-5 text-muted">
                        <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2"></i>
                        <strong>No flagged terms found across the site!</strong>
                        <div class="small">All content vocabulary conforms to current NLP readability and cognitive rules.</div>
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($terms as $idx => $t): 
                        $isHighlighted = $highlightWord && (strcasecmp($t['word'], $highlightWord) === 0 || str_contains(strtolower($t['word']), strtolower($highlightWord)));
                        $scopeClass = match ($t['scope']) {
                            'equality' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                            'simplify' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                            'profane' => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
                            'cliches' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                            'intensify' => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
                            'overuse' => 'bg-primary-subtle text-primary border border-primary-subtle',
                            default => 'bg-light text-dark border'
                        };
                        $isApproved = $t['status'] === 'approved';
                    ?>
                    <tr class="js-term-row <?= $isHighlighted ? 'table-warning' : '' ?>"
                        id="term-row-<?= $idx ?>"
                        data-key="<?= htmlspecialchars($t['key']) ?>"
                        data-word="<?= htmlspecialchars($t['word'], ENT_QUOTES, 'UTF-8') ?>"
                        data-word-lower="<?= htmlspecialchars($t['word_lower'], ENT_QUOTES, 'UTF-8') ?>"
                        data-code="<?= htmlspecialchars($t['code']) ?>"
                        data-scope="<?= htmlspecialchars($t['scope']) ?>"
                        data-status="<?= htmlspecialchars($t['status']) ?>"
                        data-occurrences="<?= (int)$t['occurrences'] ?>"
                        data-pages-count="<?= (int)$t['pages_count'] ?>">
                        
                        <!-- Checkbox -->
                        <td class="text-center">
                            <input class="form-check-input js-term-checkbox" type="checkbox"
                                   value="<?= htmlspecialchars($t['word'], ENT_QUOTES, 'UTF-8') ?>"
                                   data-key="<?= htmlspecialchars($t['key']) ?>"
                                   data-word-lower="<?= htmlspecialchars($t['word_lower'], ENT_QUOTES, 'UTF-8') ?>"
                                   data-scope="<?= htmlspecialchars($t['scope']) ?>"
                                   aria-label="Select '<?= htmlspecialchars($t['word']) ?>'">
                        </td>

                        <!-- Term / Flagged Word -->
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-light text-dark border font-monospace fs-6 px-2 py-1 shadow-sm">
                                    <?= htmlspecialchars($t['word']) ?>
                                </span>
                                <span class="badge <?= $scopeClass ?> fw-normal" style="font-size: 0.72rem;">
                                    <?= htmlspecialchars($t['scope_label']) ?>
                                </span>
                            </div>
                        </td>

                        <!-- Reason & Rule -->
                        <td>
                            <div class="fw-semibold text-dark small mb-1">
                                <?= htmlspecialchars($t['reason']) ?>
                            </div>
                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.7rem;">
                                    <code><?= htmlspecialchars($t['code']) ?></code>
                                </span>
                                <?php if (!empty($t['expected'])): ?>
                                    <span class="badge bg-light text-success border border-success-subtle small fw-normal">
                                        <i class="bi bi-arrow-right-short"></i> Suggestions: <?= htmlspecialchars(implode(', ', array_slice($t['expected'], 0, 3))) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Occurrences & Pages -->
                        <td class="text-center">
                            <?php if ($t['occurrences'] > 0): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-bold fs-6">
                                    <?= number_format($t['occurrences']) ?>
                                </span>
                                <div class="small text-muted mt-1">
                                    <?php if ($t['pages_count'] > 0): ?>
                                        <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted" data-bs-toggle="collapse" data-bs-target="#pages-collapse-<?= $idx ?>" aria-expanded="false">
                                            <i class="bi bi-link-45deg"></i> <?= $t['pages_count'] ?> <?= $t['pages_count'] === 1 ? 'page' : 'pages' ?> <i class="bi bi-chevron-down small"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border px-2 py-1">0 active</span>
                                <div class="small text-muted mt-1">Allowlisted</div>
                            <?php endif; ?>

                            <!-- Collapsible Pages List -->
                            <?php if (!empty($t['pages'])): ?>
                            <div class="collapse text-start mt-2" id="pages-collapse-<?= $idx ?>">
                                <div class="p-2 bg-light rounded border small">
                                    <div class="fw-bold text-muted mb-1" style="font-size: 0.75rem;">Pages Affected:</div>
                                    <ul class="list-unstyled mb-0" style="max-height: 120px; overflow-y: auto;">
                                        <?php foreach ($t['pages'] as $pg): ?>
                                            <li class="text-truncate mb-1">
                                                <a href="/site/issues/occurrence.php?site_id=<?= (int)$site['id'] ?>&page_id=<?= (int)$pg['page_id'] ?>&code=<?= urlencode($t['code']) ?>" class="text-decoration-none" target="_blank" title="<?= htmlspecialchars($pg['url']) ?>">
                                                    <i class="bi bi-box-arrow-up-right me-1 small"></i><?= htmlspecialchars($pg['url']) ?>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                            <?php endif; ?>
                        </td>

                        <!-- Status -->
                        <td class="text-center js-status-cell">
                            <?php if ($isApproved): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                    <i class="bi bi-patch-check-fill me-1"></i> Approved
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                    <i class="bi bi-exclamation-circle me-1"></i> To Fix
                                </span>
                            <?php endif; ?>
                        </td>

                        <!-- Actions -->
                        <td class="text-end js-actions-cell">
                            <div class="btn-group btn-group-sm" role="group">
                                <?php if ($isApproved): ?>
                                    <button type="button" class="btn btn-outline-secondary js-btn-single-action"
                                            data-action="remove"
                                            data-word="<?= htmlspecialchars($t['word'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-scope="<?= htmlspecialchars($t['scope']) ?>"
                                            title="Remove from allowed terms so it is flagged for fixing">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i> Leave to Fix
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-outline-success js-btn-single-action"
                                            data-action="approve"
                                            data-word="<?= htmlspecialchars($t['word'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-scope="<?= htmlspecialchars($t['scope']) ?>"
                                            title="Approve '<?= htmlspecialchars($t['word']) ?>' site-wide and remove all matching issues">
                                        <i class="bi bi-patch-check me-1"></i> Approve Site-Wide
                                    </button>
                                <?php endif; ?>

                                <?php if (!empty($t['pages'][0]['page_id'])): ?>
                                    <a href="/site/issues/occurrence.php?site_id=<?= (int)$site['id'] ?>&page_id=<?= (int)$t['pages'][0]['page_id'] ?>&code=<?= urlencode($t['code']) ?>" class="btn btn-light border text-muted" title="View occurrences in scanner occurrence view" target="_blank">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Floating Action Toast Notification Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;">
    <div id="actionToast" class="toast align-items-center text-white bg-dark border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body" id="toastMessage">
                Action completed.
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<!-- Inline JavaScript for Table Interaction and AJAX Approval -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const siteId = <?= (int)$site['id'] ?>;
    const searchInput = document.getElementById('termSearchInput');
    const clearSearchBtn = document.getElementById('btnClearSearch');
    const ruleFilter = document.getElementById('ruleScopeFilter');
    const statusBtns = document.querySelectorAll('.js-filter-status');
    const tableBody = document.getElementById('termsTableBody');
    const rows = Array.from(document.querySelectorAll('.js-term-row'));
    const selectAllCb = document.getElementById('selectAllCheckbox');
    const bulkToolbar = document.getElementById('bulkActionsToolbar');
    const selectedCountSpan = document.getElementById('selectedCount');
    const btnBulkApprove = document.getElementById('btnBulkApprove');
    const btnBulkLeave = document.getElementById('btnBulkLeave');
    const btnBulkDeselect = document.getElementById('btnBulkDeselect');

    let currentStatusFilter = '<?= htmlspecialchars($initialFilterStatus) ?>';

    // Show Toast Notification
    function showToast(message, isSuccess = true) {
        const toastEl = document.getElementById('actionToast');
        const msgEl = document.getElementById('toastMessage');
        msgEl.innerHTML = message;
        toastEl.className = 'toast align-items-center text-white border-0 shadow-lg ' + (isSuccess ? 'bg-success' : 'bg-danger');
        const toast = new bootstrap.Toast(toastEl, { delay: 3500 });
        toast.show();
    }

    // Filter table rows
    function applyFilters() {
        const query = (searchInput.value || '').toLowerCase().trim();
        const selectedCode = (ruleFilter.value || '').toLowerCase().trim();

        let visibleCount = 0;
        rows.forEach(row => {
            const word = (row.dataset.wordLower || '').toLowerCase();
            const code = (row.dataset.code || '').toLowerCase();
            const status = row.dataset.status || 'flagged';
            const rowText = row.innerText.toLowerCase();

            let matchQuery = !query || word.includes(query) || rowText.includes(query);
            let matchCode = !selectedCode || code === selectedCode;
            let matchStatus = currentStatusFilter === 'all' || status === currentStatusFilter;

            if (matchQuery && matchCode && matchStatus) {
                row.classList.remove('d-none');
                visibleCount++;
            } else {
                row.classList.add('d-none');
            }
        });

        // Toggle No Results Row if empty
        let emptyRow = document.getElementById('noResultsFilteredRow');
        if (visibleCount === 0 && rows.length > 0) {
            if (!emptyRow) {
                emptyRow = document.createElement('tr');
                emptyRow.id = 'noResultsFilteredRow';
                emptyRow.innerHTML = '<td colspan="6" class="text-center py-4 text-muted"><i class="bi bi-search me-1"></i> No matching terms found for the current search and filters.</td>';
                tableBody.appendChild(emptyRow);
            }
            emptyRow.classList.remove('d-none');
        } else if (emptyRow) {
            emptyRow.classList.add('d-none');
        }

        updateSelectionState();
    }

    // Search and Filter Events
    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }
    if (clearSearchBtn) {
        clearSearchBtn.addEventListener('click', function() {
            searchInput.value = '';
            clearSearchBtn.classList.add('d-none');
            applyFilters();
        });
    }
    if (ruleFilter) {
        ruleFilter.addEventListener('change', applyFilters);
    }
    statusBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            statusBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentStatusFilter = this.dataset.status || 'all';
            applyFilters();
        });
    });

    // Checkbox & Selection State
    function updateSelectionState() {
        const visibleChecked = Array.from(document.querySelectorAll('.js-term-row:not(.d-none) .js-term-checkbox:checked'));
        const visibleAll = Array.from(document.querySelectorAll('.js-term-row:not(.d-none) .js-term-checkbox'));

        const count = visibleChecked.length;
        if (selectedCountSpan) selectedCountSpan.textContent = count;

        if (count > 0) {
            bulkToolbar.classList.remove('d-none');
            bulkToolbar.classList.add('d-flex');
        } else {
            bulkToolbar.classList.add('d-none');
            bulkToolbar.classList.remove('d-flex');
        }

        if (selectAllCb) {
            selectAllCb.checked = visibleAll.length > 0 && visibleChecked.length === visibleAll.length;
            selectAllCb.indeterminate = visibleChecked.length > 0 && visibleChecked.length < visibleAll.length;
        }
    }

    if (selectAllCb) {
        selectAllCb.addEventListener('change', function() {
            const isChecked = this.checked;
            document.querySelectorAll('.js-term-row:not(.d-none) .js-term-checkbox').forEach(cb => {
                cb.checked = isChecked;
            });
            updateSelectionState();
        });
    }

    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('js-term-checkbox')) {
            updateSelectionState();
        }
    });

    if (btnBulkDeselect) {
        btnBulkDeselect.addEventListener('click', function(e) {
            e.preventDefault();
            document.querySelectorAll('.js-term-checkbox').forEach(cb => cb.checked = false);
            updateSelectionState();
        });
    }

    // Refresh KPI Metrics from Row Data
    function refreshMetrics() {
        let totalOcc = 0;
        let flagged = 0;
        let approved = 0;

        rows.forEach(r => {
            const occ = parseInt(r.dataset.occurrences || '0', 10);
            const st = r.dataset.status || 'flagged';
            if (st === 'approved') {
                approved++;
            } else {
                flagged++;
                totalOcc += occ;
            }
        });

        const totalUnique = rows.length;

        const statTotalUnique = document.getElementById('statTotalUnique');
        const statTotalOcc = document.getElementById('statTotalOccurrences');
        const statFlagged = document.getElementById('statFlaggedCount');
        const statApproved = document.getElementById('statApprovedCount');

        if (statTotalUnique) statTotalUnique.textContent = totalUnique.toLocaleString();
        if (statTotalOcc) statTotalOcc.textContent = totalOcc.toLocaleString();
        if (statFlagged) statFlagged.textContent = flagged.toLocaleString();
        if (statApproved) statApproved.textContent = approved.toLocaleString();

        const cntAll = document.querySelector('.js-cnt-all');
        const cntFlagged = document.querySelector('.js-cnt-flagged');
        const cntApproved = document.querySelector('.js-cnt-approved');
        if (cntAll) cntAll.textContent = totalUnique;
        if (cntFlagged) cntFlagged.textContent = flagged;
        if (cntApproved) cntApproved.textContent = approved;
    }

    // Update Single Row UI on Status Change
    function updateRowStatus(row, newStatus) {
        row.dataset.status = newStatus;
        const word = row.dataset.word;
        const scope = row.dataset.scope;
        const statusCell = row.querySelector('.js-status-cell');
        const actionsCell = row.querySelector('.js-actions-cell');
        const cb = row.querySelector('.js-term-checkbox');
        if (cb) cb.checked = false;

        if (newStatus === 'approved') {
            if (statusCell) {
                statusCell.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><i class="bi bi-patch-check-fill me-1"></i> Approved</span>';
            }
            const occCell = row.querySelector('td:nth-child(4)');
            if (occCell) {
                occCell.innerHTML = '<span class="badge bg-light text-muted border px-2 py-1">0 active</span><div class="small text-muted mt-1">Allowlisted</div>';
            }
            if (!row.dataset.origOccurrences) {
                row.dataset.origOccurrences = row.dataset.occurrences || '0';
            }
            row.dataset.occurrences = '0';

            if (actionsCell) {
                const existingViewLink = actionsCell.querySelector('a[href*="occurrence.php"]');
                const viewLinkHtml = existingViewLink ? existingViewLink.outerHTML : '';
                actionsCell.innerHTML = `
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-secondary js-btn-single-action"
                                data-action="remove" data-word="${encodeURIComponent(word)}" data-scope="${encodeURIComponent(scope)}"
                                title="Remove from allowed terms so it is flagged for fixing">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Leave to Fix
                        </button>
                        ${viewLinkHtml}
                    </div>
                `;
            }

            row.classList.add('table-success');
            setTimeout(() => row.classList.remove('table-success'), 1500);
        } else {
            if (statusCell) {
                statusCell.innerHTML = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1"><i class="bi bi-exclamation-circle me-1"></i> To Fix</span>';
            }
            const occCell = row.querySelector('td:nth-child(4)');
            const restoredOcc = parseInt(row.dataset.origOccurrences || '1', 10);
            if (occCell) {
                occCell.innerHTML = `<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-bold fs-6">${restoredOcc.toLocaleString()}</span>`;
            }
            row.dataset.occurrences = String(restoredOcc);

            if (actionsCell) {
                const existingViewLink = actionsCell.querySelector('a[href*="occurrence.php"]');
                const viewLinkHtml = existingViewLink ? existingViewLink.outerHTML : '';
                actionsCell.innerHTML = `
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-success js-btn-single-action"
                                data-action="approve" data-word="${encodeURIComponent(word)}" data-scope="${encodeURIComponent(scope)}"
                                title="Approve site-wide and remove matching issues">
                            <i class="bi bi-patch-check me-1"></i> Approve Site-Wide
                        </button>
                        ${viewLinkHtml}
                    </div>
                `;
            }

            row.classList.add('table-warning');
            setTimeout(() => row.classList.remove('table-warning'), 1500);
        }
    }

    // Process Terms via API
    function executeTermsAction(items, action, onDone) {
        if (!items || items.length === 0) {
            if (onDone) onDone(null);
            return;
        }

        const params = new URLSearchParams();
        params.append('site_id', siteId);
        params.append('action', action);
        params.append('words', JSON.stringify(items.map(it => ({
            word: it.word,
            scope: it.scope || 'all'
        }))));

        fetch('/api/allowlist_word.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString()
        })
        .then(r => {
            if (!r.ok) {
                return r.json().then(errData => { throw new Error(errData.error || ('Server error ' + r.status)); });
            }
            return r.json();
        })
        .then(data => {
            if (data.success) {
                const newStatus = action === 'approve' ? 'approved' : 'flagged';
                items.forEach(it => {
                    const targetLower = (it.word || '').toLowerCase().trim();
                    const targetKey = it.key || '';

                    rows.forEach(r => {
                        const rowWordLower = (r.dataset.wordLower || r.dataset.word || '').toLowerCase().trim();
                        const rowKey = r.dataset.key || '';
                        const matchesKey = targetKey && rowKey === targetKey;
                        const matchesWord = targetLower && rowWordLower === targetLower;

                        if (matchesKey || matchesWord) {
                            updateRowStatus(r, newStatus);
                        }
                    });
                });
                refreshMetrics();
                applyFilters();
                updateSelectionState();
                showToast(data.message || (action === 'approve' ? 'Terms approved successfully!' : 'Terms marked to fix.'), true);
            } else {
                showToast(data.error || 'Failed to update terms.', false);
            }
            if (onDone) onDone(data);
        })
        .catch(err => {
            showToast(err.message || 'Network error while communicating with server.', false);
            if (onDone) onDone(null);
        });
    }

    // Delegated Click for Row Action Buttons
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.js-btn-single-action');
        if (btn) {
            e.preventDefault();
            const action = btn.dataset.action;
            const word = decodeURIComponent(btn.dataset.word || '');
            const scope = decodeURIComponent(btn.dataset.scope || 'all');
            const row = btn.closest('.js-term-row');
            const rowKey = row ? row.dataset.key : '';

            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Updating...';

            executeTermsAction([{ key: rowKey, word: word, scope: scope }], action, function() {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            });
        }
    });

    // Bulk Approve Click Handler
    if (btnBulkApprove) {
        btnBulkApprove.addEventListener('click', function() {
            const checkedBoxes = Array.from(document.querySelectorAll('.js-term-row:not(.d-none) .js-term-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            const items = checkedBoxes.map(cb => {
                const row = cb.closest('.js-term-row');
                return {
                    rowId: row ? row.id : null,
                    key: cb.dataset.key || (row ? row.dataset.key : ''),
                    word: cb.value || (row ? row.dataset.word : ''),
                    scope: cb.dataset.scope || (row ? row.dataset.scope : 'all') || 'all'
                };
            });

            if (!confirm(`Are you sure you want to approve ${items.length} term(s) site-wide? Matching issues across all pages will be removed.`)) {
                return;
            }

            const origHtml = btnBulkApprove.innerHTML;
            btnBulkApprove.disabled = true;
            btnBulkApprove.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Approving...';

            executeTermsAction(items, 'approve', function() {
                btnBulkApprove.disabled = false;
                btnBulkApprove.innerHTML = origHtml;
                document.querySelectorAll('.js-term-checkbox').forEach(cb => cb.checked = false);
                updateSelectionState();
            });
        });
    }

    // Bulk Leave to Fix Click Handler
    if (btnBulkLeave) {
        btnBulkLeave.addEventListener('click', function() {
            const checkedBoxes = Array.from(document.querySelectorAll('.js-term-row:not(.d-none) .js-term-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            const items = checkedBoxes.map(cb => {
                const row = cb.closest('.js-term-row');
                return {
                    rowId: row ? row.id : null,
                    key: cb.dataset.key || (row ? row.dataset.key : ''),
                    word: cb.value || (row ? row.dataset.word : ''),
                    scope: cb.dataset.scope || (row ? row.dataset.scope : 'all') || 'all'
                };
            });

            if (!confirm(`Are you sure you want to remove ${items.length} term(s) from the allowlist so they are flagged to be fixed?`)) {
                return;
            }

            const origHtml = btnBulkLeave.innerHTML;
            btnBulkLeave.disabled = true;
            btnBulkLeave.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Updating...';

            executeTermsAction(items, 'remove', function() {
                btnBulkLeave.disabled = false;
                btnBulkLeave.innerHTML = origHtml;
                document.querySelectorAll('.js-term-checkbox').forEach(cb => cb.checked = false);
                updateSelectionState();
            });
        });
    }

    // Initial Filter Run
    applyFilters();

    <?php if ($highlightWord): ?>
    const hlWord = <?= json_encode(strtolower($highlightWord)) ?>;
    const targetRow = rows.find(r => (r.dataset.wordLower || '') === hlWord);
    if (targetRow) {
        setTimeout(() => {
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 150);
    }
    <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

