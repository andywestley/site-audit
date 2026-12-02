<?php
/**
 * @file edit.php
 * @description Admin edit page for a specific remediation dictionary entry.
 */
require_once __DIR__ . '/../../includes/init.php';
$auth = getAuth();
$auth->requireLogin();

$engine = $_GET['engine'] ?? null;
$code = $_GET['code'] ?? null;

if (!$engine || !$code) {
    header('Location: index.php');
    exit;
}

$remediationService = new \App\RemediationService();
$dictionary = $remediationService->getAllData();

if (!isset($dictionary[$engine][$code])) {
    abort404("The remediation dictionary entry for {$engine}:{$code} could not be found.", "Remediation Entry Not Found", "bi-tools");
}

$entry = $dictionary[$engine][$code];
$success = false;
$error = null;

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $description = $_POST['description'] ?? '';
    $remediation = $_POST['remediation'] ?? '';
    
    // Process references
    $references = [];
    if (isset($_POST['ref_titles']) && is_array($_POST['ref_titles'])) {
        foreach ($_POST['ref_titles'] as $idx => $title) {
            $url = $_POST['ref_urls'][$idx] ?? '';
            if (!empty($title) && !empty($url)) {
                $references[] = ['title' => $title, 'url' => $url];
            }
        }
    }

    // Update dictionary
    $dictionary[$engine][$code]['description'] = $description;
    $dictionary[$engine][$code]['remediation'] = $remediation;
    $dictionary[$engine][$code]['references'] = $references;

    // Save back to file
    $jsonPath = __DIR__ . '/../../../config/remediation_dictionary.json';
    if (file_put_contents($jsonPath, json_encode($dictionary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))) {
        $success = true;
        $entry = $dictionary[$engine][$code];
    } else {
        $error = "Failed to write to dictionary file. Check permissions.";
    }
}

$view = 'admin_remediation';
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin', 'url' => '/admin/index.php'],
    ['label' => 'Remediation Dictionary', 'url' => 'index.php'],
    ['label' => 'Edit: ' . $code]
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="row mb-4">
    <div class="col">
        <h1 class="h3 mb-1">Edit Remediation Entry</h1>
        <p class="text-muted small">Update content for <strong><?= htmlspecialchars($code) ?></strong> in the <strong><?= htmlspecialchars($engine) ?></strong> engine.</p>
    </div>
    <div class="col-auto">
        <a href="index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Cancel
        </a>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success border-0 shadow-sm d-flex align-items-center mb-4">
        <i class="bi bi-check-circle-fill fs-4 me-3"></i>
        <div>Dictionary updated successfully!</div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center mb-4">
        <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
        <div><?= htmlspecialchars($error) ?></div>
    </div>
<?php endif; ?>

<form action="" method="POST">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="mb-4">
                        <label class="form-label fw-bold text-uppercase small text-muted">Technical Description & Impact</label>
                        <textarea name="description" class="form-control" rows="5" required placeholder="Explain why this is an issue and how it impacts users..."><?= htmlspecialchars($entry['description'] ?? '') ?></textarea>
                        <div class="form-text">Used to explain the problem in reports and UI headers.</div>
                    </div>
                    
                    <div class="mb-0">
                        <label class="form-label fw-bold text-uppercase small text-muted">Remediation Steps</label>
                        <textarea name="remediation" class="form-control" rows="6" required placeholder="Provide clear, actionable steps to fix the issue..."><?= htmlspecialchars($entry['remediation'] ?? '') ?></textarea>
                        <div class="form-text">Use backticks for code blocks (e.g. `alt=""`). This appears in the 'Recommended Solution' area.</div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-uppercase small text-muted">External References & Examples</h6>
                    <button type="button" class="btn btn-sm btn-outline-success" onclick="addReference()">
                        <i class="bi bi-plus-circle"></i> Add Reference
                    </button>
                </div>
                <div class="card-body">
                    <div id="referencesContainer">
                        <?php 
                        $refs = $entry['references'] ?? [];
                        if (empty($refs)) $refs = [['title' => '', 'url' => '']];
                        foreach ($refs as $idx => $ref): 
                        ?>
                        <div class="reference-item mb-3 border p-3 rounded bg-light-subtle position-relative">
                            <button type="button" class="btn-close position-absolute top-0 end-0 m-2" 
                                    onclick="this.parentElement.remove()" <?= count($refs) === 1 ? 'style="display:none"' : '' ?>></button>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label small fw-bold">Link Title</label>
                                    <input type="text" name="ref_titles[]" class="form-control form-control-sm" 
                                           value="<?= htmlspecialchars($ref['title']) ?>" placeholder="e.g. WCAG 2.1 Understanding...">
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small fw-bold">URL</label>
                                    <input type="url" name="ref_urls[]" class="form-control form-control-sm" 
                                           value="<?= htmlspecialchars($ref['url']) ?>" placeholder="https://...">
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (empty($entry['references'])): ?>
                        <div id="noRefsHint" class="text-center py-3 text-muted italic small">No references added yet.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm sticky-top" style="top: 20px;">
                <div class="card-body">
                    <h6 class="fw-bold text-uppercase small text-muted mb-3">Context</h6>
                    <table class="table table-sm small mb-4">
                        <tr>
                            <td class="text-muted">Engine</td>
                            <td class="fw-bold"><?= strtoupper($engine) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Code</td>
                            <td class="fw-bold font-monospace"><?= htmlspecialchars($code) ?></td>
                        </tr>
                        <?php if (isset($entry['impact_score'])): ?>
                        <tr>
                            <td class="text-muted">Base Impact</td>
                            <td class="fw-bold text-danger"><?= $entry['impact_score'] ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-2"></i> Save Changes
                        </button>
                        <a href="index.php" class="btn btn-light">Discard Changes</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<template id="refTemplate">
    <div class="reference-item mb-3 border p-3 rounded bg-light-subtle position-relative">
        <button type="button" class="btn-close position-absolute top-0 end-0 m-2" onclick="this.parentElement.remove()"></button>
        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label small fw-bold">Link Title</label>
                <input type="text" name="ref_titles[]" class="form-control form-control-sm" placeholder="e.g. WCAG 2.1 Understanding...">
            </div>
            <div class="col-md-7">
                <label class="form-label small fw-bold">URL</label>
                <input type="url" name="ref_urls[]" class="form-control form-control-sm" placeholder="https://...">
            </div>
        </div>
    </div>
</template>

<script>
function addReference() {
    const container = document.getElementById('referencesContainer');
    const template = document.getElementById('refTemplate');
    const hint = document.getElementById('noRefsHint');
    if (hint) hint.remove();
    
    const clone = template.content.cloneNode(true);
    container.appendChild(clone);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
