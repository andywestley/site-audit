<?php
require_once __DIR__ . '/../../../vendor/autoload.php';
use App\ViolationRepository;

$site_id = (int)$_GET['site_id'];
$repo = new ViolationRepository(new \App\Database(__DIR__ . '/../../../db/database.sqlite'));
$site = $repo->getSite($site_id);

if (!$site) {
    die("Site not found");
}

$view = 'insights';
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/{$site_id}/"],
    ['label' => 'Best Practice Insights']
];

require_once __DIR__ . '/../../includes/site_header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-primary text-white">
            <div class="card-body p-4">
                <div class="d-flex align-items-center">
                    <div class="bg-white bg-opacity-25 rounded-circle p-3 me-3">
                        <i class="bi bi-lightbulb-fill fs-1"></i>
                    </div>
                    <div>
                        <h2 class="mb-1">Best Practice Insights</h2>
                        <p class="mb-0 opacity-75">Automated quality, performance, and SEO audits powered by Google Lighthouse.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
// Dashboard logic for Insights
require __DIR__ . '/../../includes/site_dashboard.php'; 
?>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Insights by Page</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th class="ps-3">Target Page</th>
                        <th class="text-center">Performance</th>
                        <th class="text-center">Best Practices</th>
                        <th class="text-center">SEO</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $pages = $repo->getPagesWithLighthouse($site_id);
                    if (empty($pages)):
                    ?>
                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">No insights generated yet. Run a scan to see data here.</td>
                        </tr>
                    <?php else: foreach ($pages as $p): 
                        $perfColor = $p['lighthouse_perf'] >= 90 ? 'success' : ($p['lighthouse_perf'] >= 50 ? 'warning' : 'danger');
                        $bpColor = $p['lighthouse_bp'] >= 90 ? 'success' : ($p['lighthouse_bp'] >= 50 ? 'warning' : 'danger');
                        $seoColor = $p['lighthouse_seo'] >= 90 ? 'success' : ($p['lighthouse_seo'] >= 50 ? 'warning' : 'danger');
                    ?>
                        <tr>
                            <td class="ps-3">
                                <a href="/site/<?= $site_id ?>/pages/page/<?= $p['id'] ?>/" class="fw-bold d-block text-truncate" style="max-width: 400px;"><?= htmlspecialchars($p['url']) ?></a>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $perfColor ?>"><?= $p['lighthouse_perf'] ?? '-' ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $bpColor ?>"><?= $p['lighthouse_bp'] ?? '-' ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $seoColor ?>"><?= $p['lighthouse_seo'] ?? '-' ?></span>
                            </td>
                            <td class="text-end pe-3">
                                <a href="/site/<?= $site_id ?>/pages/page/<?= $p['id'] ?>/" class="btn btn-sm btn-outline-primary">Details</a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
