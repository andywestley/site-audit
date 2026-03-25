<?php
/**
 * @file remediated.php
 * @description View for remediated and ignored issues for a site.
 */
require_once __DIR__ . '/../boot.php';

$view = 'remediated';
$remediatedIssues = $repo->getRemediatedIssues($site_id);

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
    <div class="card-header bg-white py-3">
        <h5 class="mb-0">Remediated & Ignored Issues</h5>
        <p class="text-muted small mb-0">The following issues have been manually discounted for this site.</p>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 30%">Issue</th>
                    <th style="width: 30%">Page / Context</th>
                    <th style="width: 15%">Status</th>
                    <th style="width: 15%">Justification</th>
                    <th class="text-end" style="width: 10%">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($remediatedIssues) > 0): ?>
                    <?php foreach ($remediatedIssues as $issue): ?>
                    <tr>
                        <td>
                            <div class="fw-bold fs-6"><?= htmlspecialchars($repo->getIssueMessage($issue['code'])) ?></div>
                            <div class="small text-muted font-monospace"><?= htmlspecialchars($issue['code']) ?></div>
                        </td>
                        <td>
                            <a href="<?= htmlspecialchars($issue['url']) ?>" target="_blank" class="text-decoration-none small fw-bold">
                                <?= htmlspecialchars(formatUrlPath($issue['url'], $site['base_url'])) ?>
                            </a>
                            <div class="small text-muted text-truncate mt-1" style="max-width: 250px;" title="<?= htmlspecialchars($issue['selector']) ?>">
                                <code><?= htmlspecialchars($issue['selector']) ?></code>
                            </div>
                        </td>
                        <td>
                            <?php 
                                $statusLabels = [
                                    'remediated' => 'Remediated',
                                    'false_positive' => 'False Positive',
                                    'wont_fix' => "Won't Fix",
                                    'third_party' => 'Third-Party',
                                    'misidentified' => 'Misidentified'
                                ];
                                $lbl = $statusLabels[$issue['status']] ?? ucfirst($issue['status']);
                                $badgeClass = 'bg-secondary';
                                if ($issue['status'] === 'false_positive') $badgeClass = 'bg-info text-dark';
                                elseif ($issue['status'] === 'remediated') $badgeClass = 'bg-success';
                            ?>
                            <span class="badge <?= $badgeClass ?>"><?= $lbl ?></span>
                        </td>
                        <td class="small">
                            <?= htmlspecialchars($issue['justification'] ?: '-') ?>
                        </td>
                        <td class="text-end">
                            <button class="btn btn-sm btn-outline-danger" 
                                    onclick="restoreIssue('<?= $site['id'] ?>', '<?= addslashes($issue['match_hash']) ?>', '<?= addslashes($issue['url']) ?>')">
                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="5" class="text-center py-5 text-muted">No remediated issues found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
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
