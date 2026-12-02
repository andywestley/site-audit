<?php
/**
 * @file flagged_terms_modal.php
 * @description Reusable modal dialog for batch reviewing and approving flagged content terms across a site.
 * 
 * @package Site Audit\Includes
 * @author  Site Audit
 */

if (!isset($contentService)) {
    $contentService = new \App\ContentInsightService();
}

$modalSiteId = (int)($site['id'] ?? 0);
if ($modalSiteId > 0 && isset($db)) {
    $modalData = $contentService->getFlaggedTermsForSite($db->getPdo(), $modalSiteId);
} else {
    $modalData = ['total_unique' => 0, 'total_occurrences' => 0, 'flagged_count' => 0, 'approved_count' => 0, 'terms' => []];
}

$mTerms = $modalData['terms'];
$mTotalUnique = $modalData['total_unique'];
$mTotalOccurrences = $modalData['total_occurrences'];
$mFlaggedCount = $modalData['flagged_count'];
$mApprovedCount = $modalData['approved_count'];
?>

<!-- Flagged Terms Batch Approval Modal -->
<div class="modal fade" id="flaggedTermsModal" tabindex="-1" aria-labelledby="flaggedTermsModalLabel" aria-hidden="true" data-site-id="<?= $modalSiteId ?>">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content shadow border-0">
            <!-- Modal Header -->
            <div class="modal-header bg-light py-3 border-bottom">
                <div>
                    <h2 class="modal-title h5 fw-bold mb-0 text-dark" id="flaggedTermsModalLabel">
                        <i class="bi bi-card-checklist text-primary me-2"></i> Review All Flagged Terms Across Site
                    </h2>
                    <small class="text-muted">
                        Complete site-wide list of unique flagged words for <strong><?= htmlspecialchars($site['name'] ?? 'Site') ?></strong>. Approve site-wide or leave to be fixed.
                    </small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body p-3 p-md-4">
                <!-- Alert Box / Toast Banner -->
                <div id="modalAlertBox" class="alert alert-success d-none py-2 px-3 mb-3 small d-flex align-items-center justify-content-between shadow-sm" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill fs-5 text-success" id="modalAlertIcon"></i>
                        <span id="modalAlertMsg"></span>
                    </div>
                    <button type="button" class="btn-close btn-sm" aria-label="Close" onclick="document.getElementById('modalAlertBox').classList.add('d-none')"></button>
                </div>

                <!-- Summary Metric Cards -->
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-3">
                        <div class="card border-0 shadow-sm border-start border-3 border-primary bg-light">
                            <div class="card-body p-2 text-center">
                                <span class="text-muted small text-uppercase fw-semibold d-block">Unique Terms</span>
                                <span class="fs-4 fw-bold text-dark" id="modalStatTotalUnique"><?= number_format($mTotalUnique) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="card border-0 shadow-sm border-start border-3 border-danger bg-light">
                            <div class="card-body p-2 text-center">
                                <span class="text-muted small text-uppercase fw-semibold d-block">Active Instances</span>
                                <span class="fs-4 fw-bold text-dark" id="modalStatTotalOccurrences"><?= number_format($mTotalOccurrences) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="card border-0 shadow-sm border-start border-3 border-warning bg-light">
                            <div class="card-body p-2 text-center">
                                <span class="text-muted small text-uppercase fw-semibold d-block">To Fix</span>
                                <span class="fs-4 fw-bold text-warning" id="modalStatFlaggedCount"><?= number_format($mFlaggedCount) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="card border-0 shadow-sm border-start border-3 border-success bg-light">
                            <div class="card-body p-2 text-center">
                                <span class="text-muted small text-uppercase fw-semibold d-block">Approved Site-Wide</span>
                                <span class="fs-4 fw-bold text-success" id="modalStatApprovedCount"><?= number_format($mApprovedCount) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter & Bulk Actions Bar -->
                <div class="card border-0 bg-light p-2 mb-3 shadow-sm">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <!-- Filters -->
                        <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                            <div class="input-group input-group-sm" style="max-width: 250px;">
                                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" id="modalTermSearchInput" class="form-control border-start-0" placeholder="Filter terms or reason..." aria-label="Search terms">
                                <button class="btn btn-outline-secondary d-none" type="button" id="modalBtnClearSearch"><i class="bi bi-x"></i></button>
                            </div>

                            <div class="btn-group btn-group-sm" role="group" aria-label="Filter status">
                                <button type="button" class="btn btn-outline-warning text-dark js-modal-filter-status active" data-status="flagged">
                                    To Fix (<span class="js-modal-cnt-flagged"><?= $mFlaggedCount ?></span>)
                                </button>
                                <button type="button" class="btn btn-outline-secondary js-modal-filter-status" data-status="all">
                                    All (<span class="js-modal-cnt-all"><?= $mTotalUnique ?></span>)
                                </button>
                                <button type="button" class="btn btn-outline-success js-modal-filter-status" data-status="approved">
                                    Approved (<span class="js-modal-cnt-approved"><?= $mApprovedCount ?></span>)
                                </button>
                            </div>

                            <select id="modalRuleScopeFilter" class="form-select form-select-sm" style="max-width: 210px;" aria-label="Filter by rule type">
                                <option value="">All Rule Types</option>
                                <option value="coga-simplify">Plain Language / Jargon</option>
                                <option value="coga-equality">Inclusive Language</option>
                                <option value="coga-profane">Profanity</option>
                                <option value="coga-cliches">Clichés &amp; Idioms</option>
                                <option value="coga-intensify">Filler Words</option>
                                <option value="coga-overuse">Word Overuse</option>
                            </select>
                        </div>

                        <!-- Bulk Actions Toolbar -->
                        <div id="modalBulkActionsToolbar" class="d-none align-items-center gap-2 flex-wrap">
                            <span class="badge bg-primary px-2 py-1 fs-6"><span id="modalSelectedCount">0</span> selected</span>
                            <button type="button" id="modalBtnBulkApprove" class="btn btn-sm btn-success shadow-sm">
                                <i class="bi bi-patch-check me-1"></i> Approve Selected
                            </button>
                            <button type="button" id="modalBtnBulkLeave" class="btn btn-sm btn-outline-secondary shadow-sm">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Leave to Fix
                            </button>
                            <button type="button" id="modalBtnBulkDeselect" class="btn btn-sm btn-link text-muted p-0 ms-1">
                                Clear
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Terms Table -->
                <div class="table-responsive border rounded bg-white">
                    <table class="table table-hover align-middle mb-0" id="modalTermsTable" style="font-size: 0.875rem;">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 40px;" class="text-center">
                                    <input class="form-check-input" type="checkbox" id="modalSelectAllCheckbox" aria-label="Select all terms">
                                </th>
                                <th style="min-width: 160px;">Word / Flagged Term</th>
                                <th style="min-width: 240px;">Flag Reason &amp; Rule</th>
                                <th style="min-width: 120px;" class="text-center">Occurrences</th>
                                <th style="min-width: 110px;" class="text-center">Status</th>
                                <th style="min-width: 170px;" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="modalTermsTableBody">
                            <?php if (empty($mTerms)): ?>
                            <tr id="modalNoTermsRow">
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="bi bi-check-circle-fill text-success fs-2 d-block mb-2"></i>
                                    <strong>No flagged terms found across the site!</strong>
                                    <div class="small">All content vocabulary conforms to current NLP cognitive rules.</div>
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($mTerms as $idx => $t): 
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
                                <tr class="js-modal-term-row"
                                    id="modal-term-row-<?= $idx ?>"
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
                                        <input class="form-check-input js-modal-term-checkbox" type="checkbox"
                                               value="<?= htmlspecialchars($t['word'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-key="<?= htmlspecialchars($t['key']) ?>"
                                               data-word-lower="<?= htmlspecialchars($t['word_lower'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-scope="<?= htmlspecialchars($t['scope']) ?>"
                                               aria-label="Select '<?= htmlspecialchars($t['word']) ?>'">
                                    </td>

                                    <!-- Word / Flagged Term -->
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-light text-dark border font-monospace fs-6 px-2 py-1 shadow-sm">
                                                <?= htmlspecialchars($t['word']) ?>
                                            </span>
                                            <span class="badge <?= $scopeClass ?> fw-normal" style="font-size: 0.7rem;">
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
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.68rem;">
                                                <code><?= htmlspecialchars($t['code']) ?></code>
                                            </span>
                                            <?php if (!empty($t['expected'])): ?>
                                                <span class="badge bg-light text-success border border-success-subtle small fw-normal" style="font-size: 0.72rem;">
                                                    <i class="bi bi-arrow-right-short"></i> Suggestions: <?= htmlspecialchars(implode(', ', array_slice($t['expected'], 0, 3))) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <!-- Occurrences -->
                                    <td class="text-center">
                                        <?php if ($t['occurrences'] > 0): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-bold fs-6">
                                                <?= number_format($t['occurrences']) ?>
                                            </span>
                                            <div class="small text-muted mt-1">
                                                <?php if ($t['pages_count'] > 0): ?>
                                                    <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted" data-bs-toggle="collapse" data-bs-target="#modal-pages-collapse-<?= $idx ?>" aria-expanded="false">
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
                                        <div class="collapse text-start mt-2" id="modal-pages-collapse-<?= $idx ?>">
                                            <div class="p-2 bg-light rounded border small" style="max-height: 100px; overflow-y: auto;">
                                                <ul class="list-unstyled mb-0">
                                                    <?php foreach ($t['pages'] as $pg): ?>
                                                        <li class="text-truncate mb-1">
                                                            <a href="/site/issues/occurrence.php?site_id=<?= $modalSiteId ?>&page_id=<?= (int)$pg['page_id'] ?>&code=<?= urlencode($t['code']) ?>" class="text-decoration-none" target="_blank" title="<?= htmlspecialchars($pg['url']) ?>">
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
                                    <td class="text-center js-modal-status-cell">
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
                                    <td class="text-end js-modal-actions-cell">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <?php if ($isApproved): ?>
                                                <button type="button" class="btn btn-outline-secondary js-modal-btn-single"
                                                        data-action="remove"
                                                        data-word="<?= htmlspecialchars($t['word'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-scope="<?= htmlspecialchars($t['scope']) ?>"
                                                        title="Remove from allowed terms so it is flagged for fixing">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Leave to Fix
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-success js-modal-btn-single"
                                                        data-action="approve"
                                                        data-word="<?= htmlspecialchars($t['word'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-scope="<?= htmlspecialchars($t['scope']) ?>"
                                                        title="Approve '<?= htmlspecialchars($t['word']) ?>' site-wide and remove all matching issues">
                                                    <i class="bi bi-patch-check me-1"></i> Approve Site-Wide
                                                </button>
                                            <?php endif; ?>

                                            <?php if (!empty($t['pages'][0]['page_id'])): ?>
                                                <a href="/site/issues/occurrence.php?site_id=<?= $modalSiteId ?>&page_id=<?= (int)$t['pages'][0]['page_id'] ?>&code=<?= urlencode($t['code']) ?>" class="btn btn-light border text-muted" title="View occurrences in scan report" target="_blank">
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

            <!-- Modal Footer -->
            <div class="modal-footer bg-light py-2 d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    <a href="/site/content/terms.php?site_id=<?= $modalSiteId ?>" class="text-decoration-none" target="_blank">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Open in dedicated full page
                    </a>
                </div>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Script -->
<script>
(function() {
    const modalEl = document.getElementById('flaggedTermsModal');
    if (!modalEl) return;

    const modalSiteId = parseInt(modalEl.dataset.siteId || '0', 10);
    const searchInput = document.getElementById('modalTermSearchInput');
    const clearSearchBtn = document.getElementById('modalBtnClearSearch');
    const ruleFilter = document.getElementById('modalRuleScopeFilter');
    const statusBtns = modalEl.querySelectorAll('.js-modal-filter-status');
    const tableBody = document.getElementById('modalTermsTableBody');
    const rows = Array.from(modalEl.querySelectorAll('.js-modal-term-row'));
    const selectAllCb = document.getElementById('modalSelectAllCheckbox');
    const bulkToolbar = document.getElementById('modalBulkActionsToolbar');
    const selectedCountSpan = document.getElementById('modalSelectedCount');
    const btnBulkApprove = document.getElementById('modalBtnBulkApprove');
    const btnBulkLeave = document.getElementById('modalBtnBulkLeave');
    const btnBulkDeselect = document.getElementById('modalBtnBulkDeselect');

    let currentStatusFilter = 'flagged';

    // Show inline alert in modal
    function showModalAlert(msg, type) {
        type = type || 'success';
        const box = document.getElementById('modalAlertBox');
        const text = document.getElementById('modalAlertMsg');
        const icon = document.getElementById('modalAlertIcon');
        if (!box || !text) {
            alert(msg);
            return;
        }

        box.className = `alert alert-${type} py-2 px-3 mb-3 small d-flex align-items-center justify-content-between shadow-sm`;
        if (icon) {
            icon.className = type === 'success' 
                ? 'bi bi-check-circle-fill fs-5 text-success me-2' 
                : 'bi bi-exclamation-triangle-fill fs-5 text-danger me-2';
        }
        text.textContent = msg;
        box.classList.remove('d-none');

        const modalBody = modalEl.querySelector('.modal-body');
        if (modalBody) {
            modalBody.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    // Filter table rows
    function applyModalFilters() {
        const query = (searchInput.value || '').toLowerCase().trim();
        const selectedCode = (ruleFilter.value || '').toLowerCase().trim();

        let visibleCount = 0;
        rows.forEach(row => {
            const word = (row.dataset.wordLower || row.dataset.word || '').toLowerCase();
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

        if (clearSearchBtn) {
            clearSearchBtn.classList.toggle('d-none', !query);
        }

        let emptyRow = document.getElementById('modalNoResultsFilteredRow');
        if (visibleCount === 0 && rows.length > 0) {
            if (!emptyRow) {
                emptyRow = document.createElement('tr');
                emptyRow.id = 'modalNoResultsFilteredRow';
                emptyRow.innerHTML = '<td colspan="6" class="text-center py-4 text-muted"><i class="bi bi-search me-1"></i> No matching terms found for active filter.</td>';
                tableBody.appendChild(emptyRow);
            }
            emptyRow.classList.remove('d-none');
        } else if (emptyRow) {
            emptyRow.classList.add('d-none');
        }

        updateModalSelectionState();
    }

    // Modal shown event
    modalEl.addEventListener('show.bs.modal', function(e) {
        const triggerBtn = e.relatedTarget;
        const highlightTerm = triggerBtn ? (triggerBtn.dataset.highlightTerm || '') : '';

        // Reset search and rule filter
        searchInput.value = '';
        ruleFilter.value = '';

        // Default to 'flagged' (To Fix) view so actionable items are shown
        currentStatusFilter = 'flagged';

        // Clear any previous highlights
        rows.forEach(r => {
            r.classList.remove('table-warning', 'table-success', 'border-2', 'border-primary');
        });

        // Hide any previous alert banner
        const alertBox = document.getElementById('modalAlertBox');
        if (alertBox) alertBox.classList.add('d-none');

        // If a specific term was clicked, check its status
        if (highlightTerm) {
            const termLower = highlightTerm.toLowerCase().trim();
            const matchedRow = rows.find(r => (r.dataset.wordLower || r.dataset.word || '').toLowerCase().trim() === termLower);
            if (matchedRow) {
                if (matchedRow.dataset.status === 'approved') {
                    currentStatusFilter = 'all';
                }
                matchedRow.classList.add('table-warning');
                setTimeout(() => {
                    matchedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 200);
            }
        }

        statusBtns.forEach(b => b.classList.toggle('active', b.dataset.status === currentStatusFilter));
        applyModalFilters();
    });

    if (searchInput) searchInput.addEventListener('input', applyModalFilters);
    if (clearSearchBtn) {
        clearSearchBtn.addEventListener('click', function() {
            searchInput.value = '';
            applyModalFilters();
        });
    }
    if (ruleFilter) ruleFilter.addEventListener('change', applyModalFilters);

    statusBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            statusBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentStatusFilter = this.dataset.status || 'flagged';
            applyModalFilters();
        });
    });

    // Selection Handling
    function updateModalSelectionState() {
        const visibleChecked = Array.from(modalEl.querySelectorAll('.js-modal-term-row:not(.d-none) .js-modal-term-checkbox:checked'));
        const visibleAll = Array.from(modalEl.querySelectorAll('.js-modal-term-row:not(.d-none) .js-modal-term-checkbox'));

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
            modalEl.querySelectorAll('.js-modal-term-row:not(.d-none) .js-modal-term-checkbox').forEach(cb => {
                cb.checked = isChecked;
            });
            updateModalSelectionState();
        });
    }

    modalEl.addEventListener('change', function(e) {
        if (e.target.classList.contains('js-modal-term-checkbox')) {
            updateModalSelectionState();
        }
    });

    if (btnBulkDeselect) {
        btnBulkDeselect.addEventListener('click', function(e) {
            e.preventDefault();
            modalEl.querySelectorAll('.js-modal-term-checkbox').forEach(cb => cb.checked = false);
            updateModalSelectionState();
        });
    }

    // Refresh KPI Counts
    function refreshModalMetrics() {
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

        const statTotalUnique = document.getElementById('modalStatTotalUnique');
        const statTotalOcc = document.getElementById('modalStatTotalOccurrences');
        const statFlagged = document.getElementById('modalStatFlaggedCount');
        const statApproved = document.getElementById('modalStatApprovedCount');

        if (statTotalUnique) statTotalUnique.textContent = totalUnique.toLocaleString();
        if (statTotalOcc) statTotalOcc.textContent = totalOcc.toLocaleString();
        if (statFlagged) statFlagged.textContent = flagged.toLocaleString();
        if (statApproved) statApproved.textContent = approved.toLocaleString();

        const cntAll = modalEl.querySelector('.js-modal-cnt-all');
        const cntFlagged = modalEl.querySelector('.js-modal-cnt-flagged');
        const cntApproved = modalEl.querySelector('.js-modal-cnt-approved');
        if (cntAll) cntAll.textContent = totalUnique;
        if (cntFlagged) cntFlagged.textContent = flagged;
        if (cntApproved) cntApproved.textContent = approved;
    }

    // Update Row DOM on Status Change
    function updateModalRowStatus(row, newStatus) {
        row.dataset.status = newStatus;
        const word = row.dataset.word;
        const scope = row.dataset.scope;
        const statusCell = row.querySelector('.js-modal-status-cell');
        const actionsCell = row.querySelector('.js-modal-actions-cell');
        const cb = row.querySelector('.js-modal-term-checkbox');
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
                        <button type="button" class="btn btn-outline-secondary js-modal-btn-single"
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
                        <button type="button" class="btn btn-outline-success js-modal-btn-single"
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

    // Execute API Action
    function executeModalTermsAction(items, action, onDone) {
        if (!items || items.length === 0) {
            if (onDone) onDone(null);
            return;
        }

        const params = new URLSearchParams();
        params.append('site_id', modalSiteId);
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
                            updateModalRowStatus(r, newStatus);
                        }
                    });

                    // If on occurrence page and term was approved, remove matching cards on page
                    if (action === 'approve') {
                        document.querySelectorAll('.js-instance-card').forEach(card => {
                            const cardWord = (card.dataset.flaggedWord || '').toLowerCase().trim();
                            if (cardWord === targetLower) {
                                card.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
                                card.style.opacity = '0';
                                card.style.transform = 'scale(0.95)';
                                setTimeout(() => card.remove(), 400);
                            }
                        });
                    }
                });

                refreshModalMetrics();
                applyModalFilters();
                updateModalSelectionState();

                showModalAlert(data.message || (action === 'approve' ? 'Term(s) approved site-wide!' : 'Term(s) left to be fixed.'), 'success');
            } else {
                showModalAlert(data.error || 'Failed to update terms.', 'danger');
            }
            if (onDone) onDone(data);
        })
        .catch(err => {
            showModalAlert(err.message || 'Network error while communicating with server.', 'danger');
            if (onDone) onDone(null);
        });
    }

    // Single Row Click
    modalEl.addEventListener('click', function(e) {
        const btn = e.target.closest('.js-modal-btn-single');
        if (btn) {
            e.preventDefault();
            const action = btn.dataset.action;
            const word = decodeURIComponent(btn.dataset.word || '');
            const scope = decodeURIComponent(btn.dataset.scope || 'all');
            const row = btn.closest('.js-modal-term-row');
            const rowKey = row ? row.dataset.key : '';

            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>';

            executeModalTermsAction([{ key: rowKey, word: word, scope: scope }], action, function() {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            });
        }
    });

    // Bulk Approve
    if (btnBulkApprove) {
        btnBulkApprove.addEventListener('click', function() {
            const checkedBoxes = Array.from(modalEl.querySelectorAll('.js-modal-term-row:not(.d-none) .js-modal-term-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            const items = checkedBoxes.map(cb => {
                const row = cb.closest('.js-modal-term-row');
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

            executeModalTermsAction(items, 'approve', function() {
                btnBulkApprove.disabled = false;
                btnBulkApprove.innerHTML = origHtml;
                modalEl.querySelectorAll('.js-modal-term-checkbox').forEach(cb => cb.checked = false);
                updateModalSelectionState();
            });
        });
    }

    // Bulk Leave to Fix
    if (btnBulkLeave) {
        btnBulkLeave.addEventListener('click', function() {
            const checkedBoxes = Array.from(modalEl.querySelectorAll('.js-modal-term-row:not(.d-none) .js-modal-term-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            const items = checkedBoxes.map(cb => {
                const row = cb.closest('.js-modal-term-row');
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

            executeModalTermsAction(items, 'remove', function() {
                btnBulkLeave.disabled = false;
                btnBulkLeave.innerHTML = origHtml;
                modalEl.querySelectorAll('.js-modal-term-checkbox').forEach(cb => cb.checked = false);
                updateModalSelectionState();
            });
        });
    }
})();
</script>

