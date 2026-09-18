<?php
/**
 * Site-Wide Gap Analysis Dashboard.
 *
 * Shows all pages that have zero resonance across ALL brand values.
 */
require_once __DIR__ . '/../boot.php';

$view = 'values';

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;

use App\ValuesRepository;

$valuesRepo = new ValuesRepository($db);
$pages = $valuesRepo->getPagesWithValuesMetrics($site_id);

$gapPages = [];

foreach ($pages as $p) {
    $metrics = $p['values_metrics'] ? json_decode($p['values_metrics'], true) : [];
    if (!is_array($metrics)) $metrics = [];
    
    $hasResonance = false;
    foreach ($metrics as $valName => $metric) {
        $score = is_array($metric) ? ($metric['score'] ?? 0) : (is_numeric($metric) ? $metric : 0);
        if ($score > 0) {
            $hasResonance = true;
            break;
        }
    }

    if (!$hasResonance) {
        $gapPages[] = [
            'id' => $p['id'],
            'url' => $p['url']
        ];
    }
}

$gapCount = count($gapPages);
$totalScanned = count($pages);
$gapPercentage = $totalScanned > 0 ? round(($gapCount / $totalScanned) * 100, 1) : 0;

// Pagination
$totalPagesCount = ceil($gapCount / $limit);
$offset = ($currentPage - 1) * $limit;
$gapPagesPaged = array_slice($gapPages, $offset, $limit);

$breadcrumbs[] = ['label' => 'Brand Values', 'url' => "/site/$site_id/values/"];
$breadcrumbs[] = ['label' => 'Site-Wide Gap Analysis'];

require_once __DIR__ . '/../../includes/header.php';
$rescan_page_ids = !empty($gapPages) ? array_column($gapPages, 'id') : [];
require __DIR__ . '/../../views/section_header.php'; 
require __DIR__ . '/../../includes/site_header.php'; 
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="mb-0 fw-bold text-dark">Site-Wide Gap Analysis</h3>
        <p class="text-muted mb-0 mt-1">Pages completely missing brand value resonance</p>
    </div>
    <a href="/site/<?= $site_id ?>/values/" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to Values</a>
</div>

<div class="row mb-4">
    <div class="col-md-4">
        <div class="card shadow-sm border-0 text-center p-3 h-100 border-start border-4 border-danger">
            <div class="small text-muted mb-1">Zero-Resonance Pages</div>
            <div class="display-5 fw-bold mb-0 text-danger"><?= number_format($gapCount) ?></div>
            <div class="small text-muted mt-2">out of <?= number_format($totalScanned) ?> scanned pages</div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card shadow-sm border-0 h-100 bg-light">
            <div class="card-body d-flex flex-column justify-content-center">
                <div class="d-flex align-items-center mb-2">
                    <i class="bi bi-exclamation-triangle-fill text-danger fs-3 me-3"></i>
                    <h5 class="mb-0 fw-bold">Critical Optimization Opportunity</h5>
                </div>
                <p class="mb-0 text-muted">
                    These <strong><?= number_format($gapCount) ?> pages (<?= $gapPercentage ?>%)</strong> did not match a single core keyword or synonym for any of your defined Brand Values. 
                    Reviewing these pages is highly recommended to ensure your content aligns with your brand voice and messaging strategy.
                </p>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="p-3 border-bottom d-flex flex-wrap align-items-center justify-content-between bg-white gap-2">
            <h6 class="mb-0 fw-bold">Pages to Review</h6>
            <div class="small text-muted" id="gapsPagesCounter">
                Showing <?= count($gapPagesPaged) ?> of <?= number_format($gapCount) ?> pages
            </div>
        </div>

        <?php if (empty($gapPages)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-check-circle-fill fs-1 text-success mb-3 d-block"></i>
                <h4 class="fw-bold">Excellent!</h4>
                <p>No gaps found. Every scanned page resonates with at least one Brand Value.</p>
            </div>
        <?php else: ?>
            <div class="p-2 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 ps-3">
                    <div class="input-group input-group-sm position-relative" style="width: 260px;">
                        <span class="input-group-text bg-white text-muted border-end-0">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" id="gapsUrlFilter" class="form-control form-control-sm border-start-0 pe-4" placeholder="Filter URL (plain or /regex/)..." aria-label="Filter pages by URL">
                        <button type="button" id="btnClearGapsUrlFilter" class="btn btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-1 p-0 text-decoration-none d-none" style="z-index: 5;" aria-label="Clear filter">
                            <i class="bi bi-x-circle-fill"></i>
                        </button>
                    </div>
                    <div class="vr mx-1"></div>
                    <span class="small text-muted text-nowrap">Rows:</span>
                    <select class="form-select form-select-sm" style="width: auto;" onchange="window.location.href='?limit='+this.value">
                        <?php foreach ([10, 25, 50, 100, 250] as $l): ?>
                            <option value="<?= $l ?>" <?= $limit == $l ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($totalPagesCount > 1): ?>
                <nav aria-label="Page navigation" class="pe-3">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=1&limit=<?= $limit ?>" aria-label="First">
                                <span aria-hidden="true">&laquo;&laquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage - 1 ?>&limit=<?= $limit ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        
                        <?php 
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($totalPagesCount, $currentPage + 2);
                        for ($i = $startPage; $i <= $endPage; $i++): 
                        ?>
                            <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&limit=<?= $limit ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>

                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage + 1 ?>&limit=<?= $limit ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $totalPagesCount ?>&limit=<?= $limit ?>" aria-label="Last">
                                <span aria-hidden="true">&raquo;&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Page Path</th>
                            <th class="text-center">Total Values Matched</th>
                            <th class="text-center">Current Resonance</th>
                            <th class="text-center">
                                Potential Lift <i class="bi bi-info-circle text-muted ms-1 small" data-bs-toggle="tooltip" data-bs-placement="top" title="Maximum resonance score improvement available for this zero-resonance page by aligning with target keywords."></i>
                            </th>
                            <th class="text-end pe-4">Action</th>
                        </tr>
                    </thead>
                    <tbody id="gapsTableBody">
                        <?php foreach ($gapPagesPaged as $ps): ?>
                        <tr>
                            <td class="ps-4">
                                <a href="<?= htmlspecialchars($ps['url']) ?>" target="_blank" class="text-decoration-none fw-bold text-dark">
                                    <?= htmlspecialchars(parse_url($ps['url'], PHP_URL_PATH) ?: '/') ?>
                                </a>
                                <?php if (str_starts_with($ps['url'], 'JOURNEY:')): ?>
                                    <span class="badge bg-teal ms-2 pb-1">Journey</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-danger text-white">0</span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-danger text-white">0%</span>
                            </td>
                            <td class="text-center">
                                <span class="text-success fw-bold">+100%</span>
                            </td>
                            <td class="text-end pe-4">
                                <a href="<?= htmlspecialchars($ps['url']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-box-arrow-up-right"></i> View
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPagesCount > 1): ?>
            <div class="p-3 border-top d-flex justify-content-end">
                <nav aria-label="Page navigation bottom">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage - 1 ?>&limit=<?= $limit ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                            <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&limit=<?= $limit ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage + 1 ?>&limit=<?= $limit ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $totalPagesCount ?>&limit=<?= $limit ?>" aria-label="Last">
                                <span aria-hidden="true">&raquo;&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof initTableUrlFilter === 'function') {
        initTableUrlFilter({
            input: '#gapsUrlFilter',
            tbody: '#gapsTableBody',
            colIndex: 0,
            counter: '#gapsPagesCounter',
            clearBtn: '#btnClearGapsUrlFilter'
        });
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
