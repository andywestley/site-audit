<?php
// public/admin/tabs/templates.php
?>
<div class="tab-pane fade" id="templates" role="tabpanel">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5>Audit Report Templates</h5>
            <p class="text-muted small mb-0">Manage and validate DOCX templates used for Word export jobs. Templates are located in <code>/templates/*.docx</code>.</p>
        </div>
        <a href="/docs/docx-template-guide.md" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-book me-1"></i> View Template Guide</a>
    </div>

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
                        $isActive = (isset($validationResult) && $validationResult['name'] === $name);
                    ?>
                        <tr class="<?= $isActive ? 'table-info' : '' ?>">
                            <td>
                                <div class="fw-bold"><i class="bi bi-file-earmark-word me-2 text-primary"></i><?= htmlspecialchars($name) ?></div>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= ucfirst($type) ?></span></td>
                            <td class="small text-muted"><?= file_exists($tplDir . DIRECTORY_SEPARATOR . $name) ? round(filesize($tplDir . DIRECTORY_SEPARATOR . $name) / 1024, 1) : '?' ?> KB</td>
                            <td class="text-end">
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="validate_template">
                                    <input type="hidden" name="template_name" value="<?= htmlspecialchars($name) ?>">
                                    <input type="hidden" name="template_type" value="<?= $type ?>">
                                    <button type="submit" class="btn <?= $isActive ? 'btn-info' : 'btn-primary' ?> btn-sm">
                                        <i class="bi bi-search me-1"></i> Validate
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php if ($isActive): 
                            $hasMismatched = !empty($validationResult['mismatched']);
                            $hasMissing = !empty($validationResult['missing']);
                            $borderColor = $hasMismatched ? 'danger' : ($hasMissing ? 'warning' : 'success');
                        ?>
                            <tr>
                                <td colspan="4" class="p-0 border-0 bg-light">
                                    <div class="card m-2 border-<?= $borderColor ?> shadow-sm">
                                        <div class="card-header bg-<?= $borderColor ?> text-white py-1">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <h6 class="mb-0 extra-small fw-bold"><i class="bi bi-shield-check me-2"></i> Integrity Check: <?= htmlspecialchars($name) ?></h6>
                                                <button type="button" class="btn-close btn-close-white" style="font-size: 0.5rem;" onclick="this.closest('tr').remove()"></button>
                                            </div>
                                        </div>
                                        <div class="card-body py-2">
                                            <div class="row text-center mb-2">
                                                <div class="col-4 border-end">
                                                    <div class="h5 mb-0 text-success fw-bold"><?= $validationResult['found'] ?></div>
                                                    <div class="extra-small text-muted text-uppercase">Placeholders In Use</div>
                                                </div>
                                                <div class="col-4 border-end">
                                                    <div class="h5 mb-0 text-<?= $hasMissing ? 'info' : 'dark' ?> fw-bold"><?= count($validationResult['missing']) ?></div>
                                                    <div class="extra-small text-muted text-uppercase">Standard (Unused)</div>
                                                </div>
                                                <div class="col-4">
                                                    <div class="h5 mb-0 text-<?= $hasMismatched ? 'danger' : 'dark' ?> fw-bold"><?= count($validationResult['mismatched']) ?></div>
                                                    <div class="extra-small text-muted text-uppercase">Structural Errors</div>
                                                </div>
                                            </div>

                                            <?php if ($hasMismatched): ?>
                                                <div class="alert alert-danger py-2 mb-2 border-0">
                                                    <h6 class="mb-1 extra-small fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i> Mismatched Block Tags (Fix Required):</h6>
                                                    <ul class="extra-small mb-0">
                                                        <?php foreach($validationResult['mismatched'] as $m): ?>
                                                            <li><strong>${<?= $m['tag'] ?>}</strong>: Found <?= $m['open'] ?> open vs <?= $m['close'] ?> close.</li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            <?php endif; ?>

                                            <?php if ($hasMissing): ?>
                                                <div class="alert alert-info py-2 mb-0 border-0 bg-white border">
                                                    <h6 class="mb-1 extra-small fw-bold text-dark"><i class="bi bi-info-circle-fill me-2"></i> Standard Placeholders (Optional/Not in use):</h6>
                                                    <div class="extra-small mb-1 text-muted">These common placeholders were not detected in this template:</div>
                                                    <div class="extra-small">
                                                        <?php foreach($validationResult['missing'] as $m) echo "<span class='badge bg-light text-muted border me-1 mb-1'>\${{$m}}</span>"; ?>
                                                    </div>
                                                </div>
                                            <?php elseif (!$hasMismatched): ?>
                                                <div class="alert alert-success py-1 mb-0 small text-center">
                                                    <i class="bi bi-check-all me-1"></i> Excellent! All standard placeholders and structures are valid.
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
