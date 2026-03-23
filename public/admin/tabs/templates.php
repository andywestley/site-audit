<?php
// public/admin/tabs/templates.php
?>
<div class="tab-pane fade" id="templates" role="tabpanel">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5>Audit Report Templates</h5>
            <p class="text-muted small mb-0">Manage and validate DOCX templates used for Word export jobs. Templates are located in <code>/templates/*.docx</code>.</p>
        </div>
        <a href="/DOCX_TEMPLATE_GUIDE.md" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-book me-1"></i> View Template Guide</a>
    </div>
    
    <?php if (isset($validationResult)): ?>
        <div class="card mb-4 border-<?= empty($validationResult['missing']) ? 'success' : 'warning' ?> shadow-sm">
            <div class="card-header bg-<?= empty($validationResult['missing']) ? 'success' : 'warning' ?> text-white py-2">
                <h6 class="mb-0 small fw-bold"><i class="bi bi-check-circle-fill me-2"></i> Validation Results: <?= htmlspecialchars($validationResult['name']) ?></h6>
            </div>
            <div class="card-body py-3">
                <div class="row text-center mb-3">
                    <div class="col-4">
                        <div class="h4 mb-0 text-success"><?= $validationResult['found'] ?></div>
                        <div class="extra-small text-muted text-uppercase">Placeholders Found</div>
                    </div>
                    <div class="col-4">
                        <div class="h4 mb-0 text-<?= empty($validationResult['missing']) ? 'dark' : 'info' ?>"><?= count($validationResult['missing']) ?></div>
                        <div class="extra-small text-muted text-uppercase">Recommended Not Found</div>
                    </div>
                    <div class="col-4">
                        <div class="h4 mb-0 text-dark"><?= count($validationResult['extra']) ?></div>
                        <div class="extra-small text-muted text-uppercase">Custom / Extra</div>
                    </div>
                </div>

                <?php if (!empty($validationResult['missing'])): ?>
                    <div class="alert alert-info py-2 mb-2 border-0 bg-light">
                        <h6 class="mb-1 small fw-bold text-dark"><i class="bi bi-info-circle-fill me-2"></i> Recommended Placeholders Not Found:</h6>
                        <div class="extra-small mb-2">
                            The following standard placeholders are missing. These are optional but typical for a full report:
                        </div>
                        <div class="extra-small">
                            <?php foreach($validationResult['missing'] as $m) echo "<span class='badge bg-white text-muted border me-1 mb-1'>\${{$m}}</span>"; ?>
                        </div>
                        <div class="extra-small mt-2 text-muted">Note: Dynamic table rows (e.g. <code>\${i_message}</code>) MUST be inside a table row and correctly formatted as a single string to enable cloning.</div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success py-2 mb-2">
                        <h6 class="mb-0 small fw-bold text-success"><i class="bi bi-check-all me-2"></i> All standard placeholders are present!</h6>
                    </div>
                <?php endif; ?>

                <?php if (!empty($validationResult['extra'])): ?>
                    <div class="mt-2">
                        <h6 class="mb-1 small fw-bold text-muted">Extra Placeholders / Unrecognized:</h6>
                        <div class="extra-small">
                            <?php foreach($validationResult['extra'] as $e) echo "<span class='badge bg-light text-dark border me-1 mb-1'>\${{$e}}</span>"; ?>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="mt-2 text-end">
                    <button class="btn btn-sm btn-outline-secondary" onclick="this.closest('.card').remove()">Dismiss</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead class="table-light">
                <tr>
                    <th>Template Name</th>
                    <th>Type Hint</th>
                    <th>Size</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                    $rootPath = dirname(__DIR__, 3);
                    $tplDir = $rootPath . DIRECTORY_SEPARATOR . 'templates';
                    
                    $files = [];
                    if (is_dir($tplDir)) {
                        $allFiles = scandir($tplDir);
                        foreach ($allFiles as $f) {
                            if (str_ends_with(strtolower($f), '.docx')) {
                                $files[] = $f;
                            }
                        }
                    }
                    
                    if (empty($files)):
                ?>
                    <tr><td colspan="4" class="text-center py-4 text-muted">No .docx templates found in /templates/.</td></tr>
                <?php else: ?>
                    <?php foreach ($files as $name): 
                        $type = str_contains($name, 'overview') ? 'overview' : (str_contains($name, 'engine') ? 'engine' : 'page');
                    ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><i class="bi bi-file-earmark-word me-2 text-primary"></i><?= htmlspecialchars($name) ?></div>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= ucfirst($type) ?></span></td>
                            <td class="small text-muted"><?= round(filesize($tplDir . DIRECTORY_SEPARATOR . $name) / 1024, 1) ?> KB</td>
                            <td class="text-end">
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="validate_template">
                                    <input type="hidden" name="template_name" value="<?= htmlspecialchars($name) ?>">
                                    <input type="hidden" name="template_type" value="<?= $type ?>">
                                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Validate</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
