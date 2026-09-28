<?php
/**
 * @file remediated.php
 * @description View for remediated and ignored issues for a site.
 */
require_once __DIR__ . '/../boot.php';

$view = 'remediated';
$rawIssues = $repo->getRemediatedIssues($site_id);

$remediatedIssues = [];
$uniqueEngines = [];

foreach ($rawIssues as $issue) {
    $engine = 'Static';
    $st = $issue['source_type'] ?? '';
    $code = $issue['code'] ?? '';

    if (str_starts_with($issue['url'], 'JOURNEY:') || $st === 'journey') {
        $engine = 'Journey';
    } elseif ($st === 'values' || str_starts_with($code, 'brand-') || str_starts_with($code, 'BRAND_')) {
        $engine = 'Brand Values';
    } elseif ($st === 'coga' || str_starts_with($code, 'COGA_') || str_starts_with($code, 'coga-')) {
        $engine = 'Cognitive & COGA';
    } elseif ($st === 'neurodivergence' || str_starts_with($code, 'neuro-') || str_starts_with($code, 'NEURO_')) {
        $engine = 'Neurodivergence';
    } elseif ($st === 'heuristic') {
        $engine = 'Heuristic';
    } elseif (str_starts_with($code, 'BP.') || in_array($st, ['insight', 'lighthouse'])) {
        $engine = 'Insights';
    } elseif ($st === 'metadata' || str_starts_with($code, 'og-') || str_starts_with($code, 'twitter-') || str_starts_with($code, 'seo-')) {
        $engine = 'Metadata';
    } elseif ($st === 'content' || str_starts_with($code, 'nlp-') || str_starts_with($code, 'readability-')) {
        $engine = 'Content';
    }
    
    $issue['mapped_engine'] = $engine;
    $remediatedIssues[] = $issue;
    $uniqueEngines[$engine] = true;
}

$uniqueEngines = array_keys($uniqueEngines);
sort($uniqueEngines);

$breadcrumbs[] = ['label' => 'Issues', 'url' => "/site/$site_id/issues/"];
$breadcrumbs[] = ['label' => 'Remediated & Ignored'];

require_once __DIR__ . '/../../includes/header.php';
?>

<?php 
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<div class="mb-3">
    <a href="/site/<?= $site['id'] ?>/" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Back to Dashboard
    </a>
</div>

<div class="card shadow-sm mb-4 border-0">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-0">Remediated &amp; Ignored Issues</h5>
            <p class="text-muted small mb-0">The following issues have been manually discounted for this site.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <div class="input-group input-group-sm position-relative" style="min-width: 240px; max-width: 320px;">
                <span class="input-group-text bg-light text-muted border-end-0">
                    <i class="bi bi-search"></i>
                </span>
                <input type="text" id="remediatedUrlFilter" class="form-control form-control-sm border-start-0 pe-4" placeholder="Filter URL (plain or /regex/)..." aria-label="Filter by URL or regular expression">
                <button type="button" id="btnClearRemediatedUrlFilter" class="btn btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-1 p-0 text-decoration-none d-none" style="z-index: 5;" aria-label="Clear filter">
                    <i class="bi bi-x-circle-fill"></i>
                </button>
            </div>
            <div class="dropdown">
                <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" id="engineFilterDropdown" data-bs-toggle="dropdown" aria-expanded="false" data-bs-auto-close="outside">
                    <i class="bi bi-funnel"></i> Filter by Engine
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="engineFilterDropdown">
                    <?php foreach ($uniqueEngines as $engine): ?>
                        <li>
                            <div class="dropdown-item">
                                <div class="form-check m-0">
                                    <input class="form-check-input engine-filter-cb" type="checkbox" value="<?= htmlspecialchars($engine) ?>" id="filter_<?= htmlspecialchars($engine) ?>" checked>
                                    <label class="form-check-label w-100" style="cursor: pointer;" for="filter_<?= htmlspecialchars($engine) ?>">
                                        <?= htmlspecialchars($engine) ?>
                                    </label>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 25%">Issue</th>
                    <th style="width: 25%">Page / Context</th>
                    <th style="width: 10%">Engine</th>
                    <th style="width: 15%">Status</th>
                    <th style="width: 15%">Justification</th>
                    <th class="text-end" style="width: 10%">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($remediatedIssues) > 0): ?>
                    <?php foreach ($remediatedIssues as $issue): ?>
                    <tr class="issue-row" data-engine="<?= htmlspecialchars($issue['mapped_engine']) ?>">
                        <td>
                            <div class="fw-bold fs-6"><?= htmlspecialchars($repo->getIssueMessage($issue['code'])) ?></div>
                            <div class="small text-muted font-monospace"><?= htmlspecialchars($issue['code']) ?></div>
                        </td>
                        <td>
                            <a href="<?= htmlspecialchars($issue['url']) ?>" target="_blank" class="text-decoration-none small fw-bold">
                                <?= htmlspecialchars(formatUrlPath($issue['url'], $site['base_url'])) ?>
                            </a>
                            <?= renderPageQueueBadge($issue['page_status'] ?? null) ?>
                            <div class="small text-muted text-truncate mt-1" style="max-width: 250px;" title="<?= htmlspecialchars($issue['selector']) ?>">
                                <code><?= htmlspecialchars($issue['selector']) ?></code>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border"><?= htmlspecialchars($issue['mapped_engine']) ?></span>
                        </td>
                        <td>
                            <?php 
                                $statusLabels = [
                                    'remediated' => 'Remediated',
                                    'false_positive' => 'False Positive',
                                    'wont_fix' => "Won't Fix",
                                    'third_party' => 'Third-Party',
                                    'user_generated' => 'User Generated Content',
                                    'misidentified' => 'Misidentified'
                                ];
                                $lbl = $statusLabels[$issue['status']] ?? ucfirst($issue['status']);
                                $badgeClass = 'bg-secondary';
                                if ($issue['status'] === 'false_positive') $badgeClass = 'bg-info text-dark';
                                elseif ($issue['status'] === 'remediated') $badgeClass = 'bg-success';
                            ?>
                            <span class="badge <?= $badgeClass ?>"><?= $lbl ?></span>
                            <?php if (!empty($issue['rule_scope'])): ?>
                                <?php 
                                    $scopeLabels = [
                                        'site' => 'Site-wide',
                                        'page' => 'Page-wide',
                                        'instance' => 'Instance'
                                    ];
                                    $scopeLbl = $scopeLabels[$issue['rule_scope']] ?? ucfirst($issue['rule_scope']);
                                ?>
                                <span class="badge bg-light text-dark border ms-1" style="font-size: 0.75rem;"><?= $scopeLbl ?></span>
                            <?php endif; ?>
                            <?php 
                                $violationRepo = new \App\ViolationRepository($db);
                                $ptsSaved = $violationRepo->calculatePageIssueImpact((int)$issue['page_id'], (string)$issue['code'], (int)$issue['id']);
                            ?>
                            <?php if ($ptsSaved > 0): ?>
                                <div class="mt-1">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">
                                        <i class="bi bi-shield-check me-1"></i>+<?= $ptsSaved ?> pts protected
                                    </span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="small text-muted">
                                <?= !empty($issue['justification']) ? htmlspecialchars($issue['justification']) : '<em class="text-muted opacity-50">None provided</em>' ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                    onclick="restoreIssue(<?= $site_id ?>, '<?= htmlspecialchars($issue['match_hash']) ?>', '<?= htmlspecialchars($issue['url']) ?>')"
                                    title="Restore issue to active status">
                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="bi bi-shield-slash fs-1 d-block mb-3 text-muted opacity-50"></i>
                            <h5 class="fw-bold">No Remediated Issues</h5>
                            <p class="mb-0">You have not marked any issues as remediated or false positives yet.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.engine-filter-cb');
    const rows = document.querySelectorAll('.issue-row');
    const urlFilterInput = document.getElementById('remediatedUrlFilter');
    const clearUrlBtn = document.getElementById('btnClearRemediatedUrlFilter');

    function filterRows() {
        const selectedEngines = Array.from(checkboxes)
            .filter(cb => cb.checked)
            .map(cb => cb.value);
        
        const urlQuery = urlFilterInput ? urlFilterInput.value.trim() : '';
        if (clearUrlBtn) {
            clearUrlBtn.classList.toggle('d-none', !urlQuery);
        }

        let visibleCount = 0;
        rows.forEach(row => {
            const engine = row.getAttribute('data-engine');
            const urlCell = row.cells[1];
            const urlText = urlCell ? urlCell.textContent.trim() : '';

            const matchesEngine = selectedEngines.includes(engine);
            const matchesUrl = (typeof matchUrlFilter === 'function')
                ? matchUrlFilter(urlText, urlQuery)
                : urlText.toLowerCase().includes(urlQuery.toLowerCase());

            if (matchesEngine && matchesUrl) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });
        
        let emptyRow = document.getElementById('no-issues-row');
        if (visibleCount === 0 && rows.length > 0) {
            if (!emptyRow) {
                const tbody = document.querySelector('tbody');
                emptyRow = document.createElement('tr');
                emptyRow.id = 'no-issues-row';
                emptyRow.innerHTML = '<td colspan="6" class="text-center py-5 text-muted"><i class="bi bi-funnel me-2"></i>No issues match the selected filters.</td>';
                tbody.appendChild(emptyRow);
            }
            emptyRow.style.display = '';
        } else if (emptyRow) {
            emptyRow.style.display = 'none';
        }
    }

    checkboxes.forEach(cb => {
        cb.addEventListener('change', filterRows);
    });

    if (urlFilterInput) {
        urlFilterInput.addEventListener('input', filterRows);
    }

    if (clearUrlBtn) {
        clearUrlBtn.addEventListener('click', function() {
            if (urlFilterInput) {
                urlFilterInput.value = '';
                urlFilterInput.focus();
            }
            clearUrlBtn.classList.add('d-none');
            filterRows();
        });
    }
});

function restoreIssue(siteId, hash, url) {
    if (!confirm('Are you sure you want to restore this issue? it will reappear in the next scan and main dashboards.')) return;
    
    const formData = new FormData();
    formData.append('action', 'remove');
    formData.append('site_id', siteId);
    formData.append('hash', hash);
    formData.append('page_url', url);

    fetch('/api/remediate.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + (data.error || 'Unknown error'), 'danger');
        }
    })
    .catch(error => {
        if (typeof window.Logger !== 'undefined') window.Logger.error('Remediation Action Error', { error: error.message });
        if (typeof window.showToast !== 'undefined') window.showToast('An unexpected error occurred.', 'danger');
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
