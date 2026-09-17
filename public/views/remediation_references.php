<?php
/**
 * @file remediation_references.php
 * @description View fragment to render structured references from the remediation dictionary.
 * 
 * @var array $references
 */
if (!empty($references)): ?>
<div class="mt-4">
    <h3 class="text-uppercase text-muted small fw-bold mb-3">Helpful Resources</h3>
    <div class="row g-2">
        <?php foreach ($references as $ref): 
            $isExample = (stripos($ref['title'] ?? '', 'example') !== false);
            $icon = $isExample ? 'bi-play-circle' : 'bi-box-arrow-up-right';
            $btnClass = $isExample ? 'btn-outline-success' : 'btn-outline-primary';
        ?>
        <div class="col-md-6 col-lg-4">
            <a href="<?= htmlspecialchars($ref['url']) ?>" target="_blank" class="btn <?= $btnClass ?> w-100 text-start d-flex align-items-center justify-content-between py-2 shadow-sm">
                <span class="text-truncate small"><?= htmlspecialchars($ref['title']) ?></span>
                <i class="bi <?= $icon ?> ms-2"></i>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
