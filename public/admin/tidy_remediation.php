<?php
/**
 * @file tidy_remediation.php
 * @description Web Admin interface for reviewing and approving remediation rule updates.
 */
require_once __DIR__ . '/../includes/init.php';
$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$service = new \App\RemediationTidyService($db);

$selectedSiteId = isset($_GET['site_id']) && $_GET['site_id'] !== '' ? (int)$_GET['site_id'] : null;

// Handle AJAX Single or Batch Approval / Deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'approve_single') {
        $ruleId = (int)($_POST['rule_id'] ?? 0);
        $newStatus = trim($_POST['new_status'] ?? '');
        $newJustification = trim($_POST['new_justification'] ?? '');

        if ($ruleId > 0 && !empty($newStatus)) {
            $success = $service->updateSingle($ruleId, $newStatus, $newJustification);
            if (isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => $success, 'message' => "Rule #{$ruleId} updated successfully."]);
                exit;
            }
            $_SESSION['tidy_flash'] = ['type' => 'success', 'msg' => "Rule #{$ruleId} updated successfully."];
        }
        header("Location: /admin/tidy_remediation.php" . ($selectedSiteId ? "?site_id={$selectedSiteId}" : ''));
        exit;
    }

    if ($action === 'delete_single') {
        $ruleId = (int)($_POST['rule_id'] ?? 0);
        if ($ruleId > 0) {
            $success = $service->deleteRule($ruleId);
            if (isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => $success, 'message' => "Remediation rule #{$ruleId} deleted."]);
                exit;
            }
            $_SESSION['tidy_flash'] = ['type' => 'success', 'msg' => "Remediation rule #{$ruleId} deleted."];
        }
        header("Location: /admin/tidy_remediation.php" . ($selectedSiteId ? "?site_id={$selectedSiteId}" : ''));
        exit;
    }

    if ($action === 'approve_batch') {
        $selectedItems = $_POST['items'] ?? [];
        $approvedUpdates = [];
        
        if (is_array($selectedItems)) {
            foreach ($selectedItems as $item) {
                $ruleId = (int)($item['id'] ?? 0);
                if ($ruleId > 0 && !empty($item['new_status'])) {
                    $approvedUpdates[] = [
                        'id' => $ruleId,
                        'status' => trim($item['new_status']),
                        'justification' => trim($item['new_justification'] ?? '')
                    ];
                }
            }
        }

        try {
            $updatedCount = $service->applyApproved($approvedUpdates);
            if (isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'count' => $updatedCount, 'message' => "Successfully updated {$updatedCount} rule(s)."]);
                exit;
            }
            $_SESSION['tidy_flash'] = ['type' => 'success', 'msg' => "Successfully updated {$updatedCount} rule(s)."];
        } catch (\Throwable $e) {
            if (isset($_GET['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                exit;
            }
            $_SESSION['tidy_flash'] = ['type' => 'danger', 'msg' => "Error updating rules: " . $e->getMessage()];
        }
        header("Location: /admin/tidy_remediation.php" . ($selectedSiteId ? "?site_id={$selectedSiteId}" : ''));
        exit;
    }

    if ($action === 'delete_batch') {
        $selectedItems = $_POST['items'] ?? [];
        $ids = [];
        if (is_array($selectedItems)) {
            foreach ($selectedItems as $item) {
                $ruleId = (int)($item['id'] ?? (is_numeric($item) ? $item : 0));
                if ($ruleId > 0) $ids[] = $ruleId;
            }
        }
        try {
            $deletedCount = $service->deleteBatch($ids);
            if (isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'count' => $deletedCount, 'message' => "Successfully deleted {$deletedCount} rule(s)."]);
                exit;
            }
            $_SESSION['tidy_flash'] = ['type' => 'success', 'msg' => "Successfully deleted {$deletedCount} rule(s)."];
        } catch (\Throwable $e) {
            if (isset($_GET['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                exit;
            }
            $_SESSION['tidy_flash'] = ['type' => 'danger', 'msg' => "Error deleting rules: " . $e->getMessage()];
        }
        header("Location: /admin/tidy_remediation.php" . ($selectedSiteId ? "?site_id={$selectedSiteId}" : ''));
        exit;
    }
}

// Flash messages
$flash = $_SESSION['tidy_flash'] ?? null;
unset($_SESSION['tidy_flash']);

// Fetch sites for filter dropdown
$sitesStmt = $db->getPdo()->query("SELECT id, name FROM sites ORDER BY name ASC");
$allSites = $sitesStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch pending recommendations
$pendingChanges = $service->analyze($selectedSiteId);

$view = 'admin_remediation_tidy';
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin', 'url' => '/admin/index.php'],
    ['label' => 'Remediation Dictionary', 'url' => '/admin/remediation/index.php'],
    ['label' => 'Review Remediation Data']
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row align-items-center mb-4">
    <div class="col">
        <h1 class="h3 mb-1">
            <i class="bi bi-shield-check text-primary me-2"></i>Review &amp; Approve Remediation Rules
        </h1>
        <p class="text-muted small mb-0">
            Review proposed updates to legacy remediation data item-by-item. You can adjust the proposed status and vendor notes before approving each rule.
        </p>
    </div>
    <div class="col-auto">
        <form method="GET" class="d-flex align-items-center gap-2">
            <label for="filter_site_id" class="small text-muted text-nowrap">Filter Site:</label>
            <select name="site_id" id="filter_site_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All Sites</option>
                <?php foreach ($allSites as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $selectedSiteId === (int)$s['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-sm mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($flash['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Basis of Decisions Accordion -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-2 cursor-pointer" data-bs-toggle="collapse" data-bs-target="#decisionBasisCollapse" aria-expanded="false">
        <div class="d-flex justify-content-between align-items-center">
            <span class="small fw-bold text-dark">
                <i class="bi bi-question-circle text-primary me-1"></i>On what basis are these recommendations made?
            </span>
            <i class="bi bi-chevron-down text-muted small"></i>
        </div>
    </div>
    <div id="decisionBasisCollapse" class="collapse">
        <div class="card-body bg-light border-top p-3 small text-muted">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="card p-3 h-100 bg-white border">
                        <div class="fw-bold text-dark mb-1"><i class="bi bi-tag text-info me-1"></i>1. Vendor Attribution</div>
                        <div>Detects vendor keywords (e.g. <em>Shopify</em>, <em>JudgeMe</em>, <em>Faire</em>, <em>Google Maps</em>, <em>OpenStreetMap</em>) in freeform notes and proposes structuring them into <code>[VendorName]</code> so they render in public statements under dedicated vendor badges.</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-3 h-100 bg-white border">
                        <div class="fw-bold text-dark mb-1"><i class="bi bi-shield-x text-warning me-1"></i>2. Non-Accessibility Separation</div>
                        <div>Identifies brand guidelines (<code>brand-value-*</code>), SEO rules, or profanity (<code>coga-profane</code>) previously marked as <em>Won't Fix</em>. It proposes <strong>Internal Accepted Risk</strong> so they remain discounted internally without creating false legal claims under PSBAR Regulation 7.</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-3 h-100 bg-white border">
                        <div class="fw-bold text-dark mb-1"><i class="bi bi-file-earmark-text text-primary me-1"></i>3. Formal Statutory Terms</div>
                        <div>Upgrades legacy <em>Won't Fix</em> selections on true WCAG accessibility barriers to <strong>Disproportionate Burden (PSBAR Reg 7)</strong>, ensuring standard legal compliance.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<form id="batchApprovalForm" method="POST" action="/admin/tidy_remediation.php<?= $selectedSiteId ? "?site_id={$selectedSiteId}" : '' ?>">
    <input type="hidden" name="action" value="approve_batch">

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary rounded-pill" id="pendingCountBadge"><?= count($pendingChanges) ?></span>
                <span class="fw-bold">Proposed Updates Awaiting Approval</span>
            </div>
            <?php if (!empty($pendingChanges)): ?>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnSelectAll">
                        <i class="bi bi-check-all me-1"></i>Select All
                    </button>
                    <button type="submit" class="btn btn-sm btn-success shadow-sm" id="btnApproveBatch" disabled>
                        <i class="bi bi-check-circle-fill me-1"></i>Accept Selected (<span id="selectedCountSpan">0</span>)
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger shadow-sm" id="btnDeleteBatch" disabled>
                        <i class="bi bi-trash me-1"></i>Delete Selected
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-body p-0">
            <?php if (empty($pendingChanges)): ?>
                <div class="text-center py-5">
                    <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-3"></i>
                    <h5 class="fw-bold">No Remediation Rules Need Updating</h5>
                    <p class="text-muted small mb-0">All existing remediation rules have standard status classifications and clean vendor attributions.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="approvalTable">
                        <thead class="table-light small">
                            <tr>
                                <th style="width: 40px;" class="text-center">
                                    <input type="checkbox" class="form-check-input" id="masterCheckbox" title="Select all items">
                                </th>
                                <th style="width: 24%;">Rule Context</th>
                                <th style="width: 18%;">Recommendation Basis</th>
                                <th style="width: 20%;">Review Status</th>
                                <th style="width: 23%;">Review Vendor / Justification</th>
                                <th style="width: 15%;" class="text-end pe-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingChanges as $idx => $c): ?>
                                <tr class="review-row" id="row-<?= $c['id'] ?>">
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input item-check" 
                                               name="items[<?= $idx ?>][id]" value="<?= $c['id'] ?>" 
                                               data-row-id="<?= $c['id'] ?>">
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-1 mb-1">
                                            <span class="badge bg-secondary-subtle text-secondary border font-monospace" style="font-size: 0.7rem;">#<?= $c['id'] ?></span>
                                            <span class="fw-bold small text-dark"><?= htmlspecialchars($c['site_name']) ?></span>
                                        </div>
                                        <div class="small font-monospace text-primary mb-1"><?= htmlspecialchars($c['issue_code']) ?></div>
                                        <div class="d-flex align-items-center gap-1">
                                            <span class="badge bg-light text-muted border" style="font-size: 0.65rem;"><?= htmlspecialchars($c['scope']) ?></span>
                                            <?php if (!empty($c['page_url'])): ?>
                                                <span class="text-muted text-truncate small" style="max-width: 200px;" title="<?= htmlspecialchars($c['page_url']) ?>">
                                                    <i class="bi bi-link-45deg"></i><?= htmlspecialchars(parse_url($c['page_url'], PHP_URL_PATH) ?: '/') ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php foreach ($c['reasons'] as $r): ?>
                                            <div class="badge bg-info-subtle text-info border border-info-subtle mb-1 text-wrap text-start d-block" style="font-size: 0.72rem; line-height: 1.3;">
                                                <i class="bi bi-info-circle me-1"></i><?= htmlspecialchars($r) ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td>
                                        <div class="mb-1">
                                            <span class="text-muted extra-small">Current:</span>
                                            <span class="badge bg-secondary opacity-75" style="font-size: 0.7rem;"><?= htmlspecialchars($c['old_status']) ?></span>
                                        </div>
                                        <select class="form-select form-select-sm" name="items[<?= $idx ?>][new_status]" id="status-<?= $c['id'] ?>">
                                            <optgroup label="Remediation Actions">
                                                <option value="remediated" <?= $c['new_status'] === 'remediated' ? 'selected' : '' ?>>Remediated / Fixed</option>
                                                <option value="false_positive" <?= $c['new_status'] === 'false_positive' ? 'selected' : '' ?>>False Positive</option>
                                                <option value="misidentified" <?= $c['new_status'] === 'misidentified' ? 'selected' : '' ?>>Misidentified</option>
                                            </optgroup>
                                            <optgroup label="Accessibility Statement Exemptions (Public)">
                                                <option value="third_party" <?= $c['new_status'] === 'third_party' ? 'selected' : '' ?>>Third-Party Component (Section 6c)</option>
                                                <option value="user_generated" <?= $c['new_status'] === 'user_generated' ? 'selected' : '' ?>>User-Generated Content (Section 6c)</option>
                                                <option value="disproportionate_burden" <?= $c['new_status'] === 'disproportionate_burden' ? 'selected' : '' ?>>Disproportionate Burden (Reg 7 - Section 6b)</option>
                                            </optgroup>
                                            <optgroup label="Internal Decisions">
                                                <option value="accepted_risk" <?= $c['new_status'] === 'accepted_risk' ? 'selected' : '' ?>>Internal Accepted Risk (Not in public statement)</option>
                                            </optgroup>
                                        </select>
                                    </td>
                                    <td>
                                        <?php if (!empty($c['old_justification'])): ?>
                                            <div class="mb-1">
                                                <span class="text-muted extra-small">Original note:</span>
                                                <div class="small text-muted text-truncate" style="max-width: 260px;" title="<?= htmlspecialchars($c['old_justification']) ?>">
                                                    <em><?= htmlspecialchars($c['old_justification']) ?></em>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <input type="text" class="form-control form-control-sm" 
                                               name="items[<?= $idx ?>][new_justification]" 
                                               id="justification-<?= $c['id'] ?>" 
                                               value="<?= htmlspecialchars($c['new_justification']) ?>"
                                               placeholder="e.g. [VendorName] Details...">
                                    </td>
                                    <td class="text-end pe-3">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-success btn-approve-single" 
                                                    data-id="<?= $c['id'] ?>" title="Accept and update this rule">
                                                <i class="bi bi-check-lg"></i> Accept
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary btn-dismiss-row" 
                                                    data-id="<?= $c['id'] ?>" title="Ignore (keep current rule without changes)">
                                                <i class="bi bi-slash-circle"></i> Ignore
                                            </button>
                                            <button type="button" class="btn btn-outline-danger btn-delete-single" 
                                                    data-id="<?= $c['id'] ?>" title="Delete remediation rule entirely (restore issue to active)">
                                                <i class="bi bi-trash"></i> Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const masterCheckbox = document.getElementById('masterCheckbox');
    const itemCheckboxes = document.querySelectorAll('.item-check');
    const btnApproveBatch = document.getElementById('btnApproveBatch');
    const btnDeleteBatch = document.getElementById('btnDeleteBatch');
    const selectedCountSpan = document.getElementById('selectedCountSpan');
    const btnSelectAll = document.getElementById('btnSelectAll');
    const pendingCountBadge = document.getElementById('pendingCountBadge');

    function updateSelectionCount() {
        const checked = document.querySelectorAll('.item-check:checked');
        const count = checked.length;
        if (selectedCountSpan) selectedCountSpan.textContent = count;
        if (btnApproveBatch) btnApproveBatch.disabled = (count === 0);
        if (btnDeleteBatch) btnDeleteBatch.disabled = (count === 0);
        if (masterCheckbox) {
            masterCheckbox.checked = (count > 0 && count === itemCheckboxes.length);
            masterCheckbox.indeterminate = (count > 0 && count < itemCheckboxes.length);
        }
    }

    if (masterCheckbox) {
        masterCheckbox.addEventListener('change', function() {
            itemCheckboxes.forEach(cb => {
                const row = cb.closest('tr');
                if (row && row.style.display !== 'none') {
                    cb.checked = masterCheckbox.checked;
                }
            });
            updateSelectionCount();
        });
    }

    if (btnSelectAll) {
        btnSelectAll.addEventListener('click', function() {
            const allChecked = Array.from(itemCheckboxes).every(cb => cb.checked);
            itemCheckboxes.forEach(cb => cb.checked = !allChecked);
            updateSelectionCount();
        });
    }

    itemCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateSelectionCount);
    });

    // Individual Accept Button via AJAX
    document.querySelectorAll('.btn-approve-single').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const id = this.dataset.id;
            const statusEl = document.getElementById('status-' + id);
            const justEl = document.getElementById('justification-' + id);
            const row = document.getElementById('row-' + id);

            const newStatus = statusEl ? statusEl.value : '';
            const newJust = justEl ? justEl.value : '';

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

            const formData = new FormData();
            formData.append('action', 'approve_single');
            formData.append('rule_id', id);
            formData.append('new_status', newStatus);
            formData.append('new_justification', newJust);

            fetch('/admin/tidy_remediation.php?ajax=1', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (row) {
                        row.style.transition = 'all 0.4s ease';
                        row.style.opacity = '0';
                        row.style.transform = 'translateY(-10px)';
                        setTimeout(() => {
                            row.remove();
                            decrementBadge();
                            updateSelectionCount();
                            checkEmptyState();
                        }, 400);
                    }
                } else {
                    alert('Error: ' + (data.error || 'Failed to update rule'));
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-check-lg"></i> Accept';
                }
            })
            .catch(err => {
                alert('Request failed: ' + err);
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-check-lg"></i> Accept';
            });
        });
    });

    // Individual Delete Button via AJAX
    document.querySelectorAll('.btn-delete-single').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const id = this.dataset.id;
            const row = document.getElementById('row-' + id);

            if (!confirm('Are you sure you want to permanently delete remediation rule #' + id + '? The affected issue will be restored to active status.')) {
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

            const formData = new FormData();
            formData.append('action', 'delete_single');
            formData.append('rule_id', id);

            fetch('/admin/tidy_remediation.php?ajax=1', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (row) {
                        row.style.transition = 'all 0.4s ease';
                        row.style.opacity = '0';
                        row.style.transform = 'translateY(-10px)';
                        setTimeout(() => {
                            row.remove();
                            decrementBadge();
                            updateSelectionCount();
                            checkEmptyState();
                        }, 400);
                    }
                } else {
                    alert('Error: ' + (data.error || 'Failed to delete rule'));
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-trash"></i> Delete';
                }
            })
            .catch(err => {
                alert('Request failed: ' + err);
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-trash"></i> Delete';
            });
        });
    });

    // Batch Delete Button via AJAX
    if (btnDeleteBatch) {
        btnDeleteBatch.addEventListener('click', function(e) {
            e.preventDefault();
            const checked = document.querySelectorAll('.item-check:checked');
            if (checked.length === 0) return;

            if (!confirm('Are you sure you want to permanently delete ' + checked.length + ' remediation rule(s)? Affected issues will be restored to active status.')) {
                return;
            }

            btnDeleteBatch.disabled = true;
            btnDeleteBatch.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Deleting...';

            const formData = new FormData();
            formData.append('action', 'delete_batch');
            checked.forEach((cb, idx) => {
                formData.append('items[' + idx + '][id]', cb.value);
            });

            fetch('/admin/tidy_remediation.php?ajax=1', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    checked.forEach(cb => {
                        const row = cb.closest('tr');
                        if (row) {
                            row.style.transition = 'all 0.3s ease';
                            row.style.opacity = '0';
                            setTimeout(() => row.remove(), 300);
                        }
                    });
                    setTimeout(() => {
                        if (pendingCountBadge) {
                            const cur = parseInt(pendingCountBadge.textContent, 10) || 0;
                            pendingCountBadge.textContent = Math.max(0, cur - checked.length);
                        }
                        updateSelectionCount();
                        checkEmptyState();
                    }, 350);
                } else {
                    alert('Error: ' + (data.error || 'Failed to delete batch'));
                    btnDeleteBatch.disabled = false;
                    btnDeleteBatch.innerHTML = '<i class="bi bi-trash me-1"></i>Delete Selected';
                }
            })
            .catch(err => {
                alert('Request failed: ' + err);
                btnDeleteBatch.disabled = false;
                btnDeleteBatch.innerHTML = '<i class="bi bi-trash me-1"></i>Delete Selected';
            });
        });
    }

    // Dismiss row (keep as-is without database change)
    document.querySelectorAll('.btn-dismiss-row').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const id = this.dataset.id;
            const row = document.getElementById('row-' + id);
            if (row) {
                row.style.transition = 'all 0.3s ease';
                row.style.opacity = '0';
                setTimeout(() => {
                    row.remove();
                    decrementBadge();
                    updateSelectionCount();
                    checkEmptyState();
                }, 350);
            }
        });
    });

    function decrementBadge() {
        if (pendingCountBadge) {
            const cur = parseInt(pendingCountBadge.textContent, 10) || 0;
            pendingCountBadge.textContent = Math.max(0, cur - 1);
        }
    }

    function checkEmptyState() {
        const remainingRows = document.querySelectorAll('.review-row');
        if (remainingRows.length === 0) {
            const tableCard = document.querySelector('.card-body');
            if (tableCard) {
                tableCard.innerHTML = `
                    <div class="text-center py-5">
                        <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-3"></i>
                        <h5 class="fw-bold">All Remediation Rules Reviewed!</h5>
                        <p class="text-muted small mb-0">No further remediation records require attention.</p>
                    </div>
                `;
            }
            if (btnApproveBatch) btnApproveBatch.remove();
            if (btnDeleteBatch) btnDeleteBatch.remove();
            if (btnSelectAll) btnSelectAll.remove();
        }
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
