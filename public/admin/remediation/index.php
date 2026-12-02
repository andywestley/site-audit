<?php
/**
 * @file index.php
 * @description Admin listing page for the Remediation Dictionary.
 */
require_once __DIR__ . '/../../includes/init.php';
$auth = getAuth();
$auth->requireLogin();

$remediationService = new \App\RemediationService();
$dictionary = $remediationService->getAllData();

$view = 'admin_remediation';
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin', 'url' => '/admin/index.php'],
    ['label' => 'Remediation Dictionary']
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="row align-items-center mb-4">
    <div class="col">
        <h1 class="h3 mb-0">Remediation Dictionary</h1>
        <p class="text-muted small mb-0">Manage technical descriptions, remediation advice, and external references for all engines.</p>
    </div>
    <div class="col-auto d-flex align-items-center gap-2">
        <a href="/admin/tidy_remediation.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-magic me-1"></i>Clean Up Remediation Rules
        </a>
        <div class="input-group input-group-sm">
            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search"></i></span>
            <input type="text" id="dictionarySearch" class="form-control border-start-0" placeholder="Search codes or text...">
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($dictionary as $engine => $codes): ?>
        <div class="col-12">
            <div class="card border-0 shadow-sm overflow-hidden">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center cursor-pointer" 
                     data-bs-toggle="collapse" data-bs-target="#engine-<?= $engine ?>">
                    <div class="d-flex align-items-center">
                        <span class="badge bg-dark me-3"><?= strtoupper($engine) ?></span>
                        <h5 class="mb-0"><?= ucfirst($engine) ?> Engine</h5>
                    </div>
                    <div>
                        <span class="badge bg-light text-dark border me-2"><?= count($codes) ?> Codes</span>
                        <i class="bi bi-chevron-down text-muted"></i>
                    </div>
                </div>
                <div id="engine-<?= $engine ?>" class="collapse show">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 250px;">Code / ID</th>
                                    <th>Description / Impact</th>
                                    <th style="width: 150px;" class="text-center">References</th>
                                    <th style="width: 100px;" class="text-end pe-4">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($codes as $code => $data): 
                                    $hasContent = !empty($data['description']) && !empty($data['remediation']);
                                    $refCount = count($data['references'] ?? []);
                                ?>
                                <tr class="dictionary-row" data-search="<?= htmlspecialchars(strtolower($code . ' ' . ($data['description']??'') . ' ' . ($data['remediation']??''))) ?>">
                                    <td>
                                        <div class="fw-bold font-monospace small"><?= htmlspecialchars($code) ?></div>
                                        <?php if (!$hasContent): ?>
                                            <span class="badge bg-warning text-dark x-small px-1" style="font-size: 0.6rem;">MISSING CONTENT</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="text-truncate" style="max-width: 500px;" title="<?= htmlspecialchars($data['description'] ?? '') ?>">
                                            <?php if (!empty($data['description'])): ?>
                                                <?= htmlspecialchars(substr($data['description'], 0, 120)) ?><?= strlen($data['description'] ?? '') > 120 ? '...' : '' ?>
                                            <?php else: ?>
                                                <span class="text-muted italic small">No content backfilled yet</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($refCount > 0): ?>
                                            <span class="badge rounded-pill bg-info"><?= $refCount ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-4">
                                        <a href="edit.php?engine=<?= urlencode($engine) ?>&code=<?= urlencode($code) ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil"></i> Edit
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
document.getElementById('dictionarySearch').addEventListener('input', function(e) {
    const term = e.target.value.toLowerCase();
    const rows = document.querySelectorAll('.dictionary-row');
    
    rows.forEach(row => {
        const text = row.getAttribute('data-search');
        if (text.includes(term)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
    
    // Hide headers if no rows visible in that section
    document.querySelectorAll('.collapse').forEach(collapse => {
        const visibleRows = collapse.querySelectorAll('.dictionary-row:not([style*="display: none"])');
        const card = collapse.closest('.card');
        if (visibleRows.length === 0 && term !== '') {
            card.style.display = 'none';
        } else {
            card.style.display = '';
        }
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
