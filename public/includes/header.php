<?php
/**
 * Shared UI Header.
 *
 * Standard HTML header including authentication checks, breadcrumbs, 
 * meta tags, and critical CSS/JS resource links.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
use App\Database;
use App\Auth;

// Ensure Auth is checked
if (!isset($db) || !($db instanceof Database)) {
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
}
if (!isset($auth) || !($auth instanceof Auth)) {
    $auth = new Auth($db);
}

if (!defined('SKIP_AUTH_CHECK') || SKIP_AUTH_CHECK === false) {
    if (method_exists($auth, 'requireLogin')) {
        $auth->requireLogin();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Site Audit</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="/js/logger.js"></script>
    <script src="/js/time_utils.js"></script>
    <link rel="stylesheet" href="/assets/css/app.css">
    <script src="/js/export_manager.js"></script>
    <script>document.addEventListener('DOMContentLoaded', () => ExportManager.init());</script>
    <?php include_once __DIR__ . '/analytics_head.php'; ?>
</head>
<body class="bg-light">
<?php include_once __DIR__ . '/analytics_body.php'; ?>
<?php
// Robust auto-resolution of site context and view
if (!isset($site_id) || empty($site_id)) {
    if (isset($site) && is_array($site) && !empty($site['id'])) {
        $site_id = (int)$site['id'];
    } elseif (isset($siteId) && !empty($siteId)) {
        $site_id = (int)$siteId;
    } elseif (isset($page) && is_array($page) && !empty($page['site_id'])) {
        $site_id = (int)$page['site_id'];
    } elseif (isset($journey) && is_array($journey) && !empty($journey['site_id'])) {
        $site_id = (int)$journey['site_id'];
    } elseif (isset($_GET['site_id']) && is_numeric($_GET['site_id'])) {
        $site_id = (int)$_GET['site_id'];
    } elseif (isset($id) && is_numeric($id) && (isset($site) && is_array($site))) {
        $site_id = (int)$id;
    } elseif (isset($_GET['id']) && is_numeric($_GET['id']) && (str_contains($_SERVER['REQUEST_URI'] ?? '', '/site/') || (isset($site) && is_array($site)))) {
        $site_id = (int)$_GET['id'];
    }
}

if (!isset($view) || empty($view)) {
    $view = $engine ?? $_GET['lens'] ?? $_GET['engine'] ?? '';
    if (empty($view) && !empty($_SERVER['REQUEST_URI'])) {
        if (preg_match('#/site/\d+/(issues|pages|journeys|heuristics|insights|static|metadata|content|neurodivergence|coga|ux|values|settings)/?#', $_SERVER['REQUEST_URI'], $vm)) {
            $view = $vm[1];
        }
    }
}
?>

<nav class="navbar navbar-expand-lg bg-dark mb-4" data-bs-theme="dark">
        <div class="container">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="/">
                Site Audit
                <?php if (isset($auth) && $auth->isPublicDemoMode()): ?>
                    <span class="badge bg-warning text-dark fs-6 rounded-pill" style="font-size: 0.7rem !important;"><i class="bi bi-eye"></i> Public Demo</span>
                <?php endif; ?>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <?php if (isset($site_id) && $site_id): ?>
                    <ul class="navbar-nav me-auto">
                        <li class="nav-item">
                            <a class="nav-link <?= $view === 'overview' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/">Overview</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $view === 'issues' || $view === 'remediated' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/issues/">Issues</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $view === 'pages' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/pages/">Pages</a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Engines</a>
                            <ul class="dropdown-menu shadow-sm">
                                <li><a class="dropdown-item <?= $view === 'static' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/static/">Static accessibility</a></li>
                                <li><a class="dropdown-item <?= $view === 'journeys' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/journeys/">Journey accessibility</a></li>
                                <li><a class="dropdown-item <?= $view === 'heuristics' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/heuristics/">Heuristic accessibility</a></li>
                                <li><a class="dropdown-item <?= $view === 'neurodivergence' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/neurodivergence/">Neurodivergent accessibility</a></li>
                                <li><a class="dropdown-item <?= $view === 'coga' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/coga/">Cognitive accessibility (COGA)</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item <?= $view === 'insights' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/insights/">Lighthouse insights</a></li>
                                <li><a class="dropdown-item <?= $view === 'metadata' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/metadata/">Metadata and social insights</a></li>
                                <li><a class="dropdown-item <?= $view === 'content' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/content/">Content insights</a></li>
                                <li><a class="dropdown-item <?= $view === 'ux' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/ux/">UX Heuristics</a></li>
                                <li><a class="dropdown-item <?= $view === 'values' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/values/">Brand values</a></li>
                            </ul>
                        </li>
                        <li class="nav-item dropdown" id="export-nav-item">
                            <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
                                <i class="bi bi-file-earmark-arrow-down me-1"></i>Reports
                                <span id="export-notification-badge" class="badge rounded-pill bg-danger ms-2" style="display: none; font-size: 0.6em;">!</span>
                            </a>
                            <ul class="dropdown-menu shadow-sm">
                                <li><span class="dropdown-header text-uppercase extra-small fw-bold">Export &amp; Reports Hub</span></li>
                                <li><a class="dropdown-item fw-bold text-primary" href="/site/<?= $site_id ?>/export_wizard.php"><i class="bi bi-magic me-2" aria-hidden="true"></i>Export Hub (All Formats)</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><span class="dropdown-header text-uppercase extra-small fw-bold">Statutory Statement</span></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>&format=html" target="_blank"><i class="bi bi-browser-chrome me-2" aria-hidden="true"></i>Web Statement (HTML)</a></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>&format=md&download=1"><i class="bi bi-markdown me-2" aria-hidden="true"></i>Markdown (.md)</a></li>
                                <li><a class="dropdown-item" href="javascript:ExportManager.start('statement', <?= $site_id ?>, 'pdf')"><i class="bi bi-file-earmark-pdf me-2 text-danger" aria-hidden="true"></i>PDF Export</a></li>
                                <li><a class="dropdown-item" href="javascript:ExportManager.start('statement', <?= $site_id ?>, 'word')"><i class="bi bi-file-earmark-word me-2 text-primary" aria-hidden="true"></i>Word Export (.docx)</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><span class="dropdown-header text-uppercase extra-small fw-bold">Developer Remediation</span></li>
                                <li><a class="dropdown-item" href="/api/export_backlog.php?id=<?= $site_id ?>&format=csv"><i class="bi bi-file-earmark-spreadsheet me-2 text-success" aria-hidden="true"></i>Download Backlog (CSV)</a></li>
                                <li><a class="dropdown-item" href="/api/export_backlog.php?id=<?= $site_id ?>&format=json" target="_blank"><i class="bi bi-filetype-json me-2 text-info" aria-hidden="true"></i>Download Backlog (JSON)</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><span class="dropdown-header text-uppercase extra-small fw-bold">Raw Engine Snapshots</span></li>
                                <li><a class="dropdown-item" href="/api/export_lighthouse_bulk.php?id=<?= $site_id ?>&format=html"><i class="bi bi-file-earmark-zip me-2 text-danger" aria-hidden="true"></i>Lighthouse HTML Archive (.zip)</a></li>
                                <li><a class="dropdown-item" href="/api/export_lighthouse_bulk.php?id=<?= $site_id ?>&format=json"><i class="bi bi-filetype-json me-2 text-primary" aria-hidden="true"></i>Lighthouse JSON Archive (.zip)</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><span class="dropdown-header text-uppercase extra-small fw-bold">Monitoring</span></li>
                                <li><a class="dropdown-item" href="/monitor/exports.php"><i class="bi bi-speedometer2 me-2" aria-hidden="true"></i>Global Export Monitor</a></li>
                            </ul>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Site admin</a>
                            <ul class="dropdown-menu shadow-sm">
                                <li><a class="dropdown-item" href="/site/<?= $site_id ?>/settings.php"><i class="bi bi-gear me-2" aria-hidden="true"></i>Site settings</a></li>
                                <li><a class="dropdown-item <?= $view === 'remediated' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/issues/remediated.php"><i class="bi bi-shield-check me-2" aria-hidden="true"></i>Remediation log</a></li>
                                <li><a class="dropdown-item" href="/admin/tidy_remediation.php?site_id=<?= $site_id ?>"><i class="bi bi-magic me-2" aria-hidden="true"></i>Review &amp; Clean Rules</a></li>
                            </ul>
                        </li>
                    </ul>
                <?php endif; ?>
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item">
                        <a class="nav-link" href="https://github.com/andywestley/site-audit#readme" target="_blank" rel="noopener noreferrer">
                            <i class="bi bi-question-circle me-1" aria-hidden="true"></i>Help &amp; Support
                        </a>
                    </li>
                    <?php if (isset($auth) && $auth->isLoggedIn()): ?>
                        <li class="nav-item dropdown ms-2">
                            <a class="nav-link dropdown-toggle btn btn-sm btn-outline-light px-2 py-1 text-start" href="#" role="button" data-bs-toggle="dropdown">
                                <i class="bi bi-person-check-fill text-success me-1"></i><?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><span class="dropdown-header">System Admin</span></li>
                                <li><a class="dropdown-item" href="/monitor/index.php"><i class="bi bi-speedometer2 me-2" aria-hidden="true"></i>Scan queue monitor</a></li>
                                <li><a class="dropdown-item" href="/monitor/exports.php"><i class="bi bi-file-earmark-pdf me-2" aria-hidden="true"></i>Export Monitor</a></li>
                                <li><a class="dropdown-item" href="/monitor/crawler.php"><i class="bi bi-robot me-2" aria-hidden="true"></i>Crawler Monitor</a></li>
                                <li><a class="dropdown-item" href="/admin/remediation/index.php"><i class="bi bi-journal-medical me-2" aria-hidden="true"></i>Remediation Dictionary</a></li>
                                <li><a class="dropdown-item" href="/admin/tidy_remediation.php"><i class="bi bi-shield-check me-2" aria-hidden="true"></i>Remediation Rule Review</a></li>
                                <li><a class="dropdown-item" href="/admin/index.php"><i class="bi bi-shield-lock me-2" aria-hidden="true"></i>Admin Area</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="/logout.php"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Log Out</a></li>
                            </ul>
                        </li>
                    <?php elseif (isset($auth) && $auth->isPublicDemoMode()): ?>
                        <li class="nav-item ms-2 d-flex align-items-center">
                            <span class="badge bg-secondary bg-opacity-50 text-light me-2 px-2 py-1" title="Unauthenticated Guest: Read-only access">
                                <i class="bi bi-eye me-1"></i>Guest (Read-Only)
                            </span>
                            <a class="btn btn-sm btn-outline-warning" href="/login.php">
                                <i class="bi bi-box-arrow-in-right me-1"></i>Admin Login
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item ms-2">
                            <a class="btn btn-sm btn-outline-light" href="/login.php">
                                <i class="bi bi-box-arrow-in-right me-1"></i>Login
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
    <!-- Global Toast Container -->
    <div id="toastPlacement" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1060;">
        <!-- Toasts injected here dynamically -->
    </div>

    <script src="/assets/js/app.js"></script>

    <main class="container">
        <?php if (!empty($breadcrumbs)): ?>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mt-3 mb-4">
                    <?php foreach ($breadcrumbs as $index => $b): ?>
                        <?php if (isset($b['url'])): ?>
                            <li class="breadcrumb-item">
                                <a href="<?= htmlspecialchars($b['url']) ?>" class="text-decoration-none">
                                    <?php if ($index === 0 && $b['label'] === 'Home'): ?>
                                        <i class="bi bi-house-door-fill me-1"></i>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($b['label']) ?>
                                </a>
                            </li>
                        <?php else: ?>
                            <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($b['label']) ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ol>
            </nav>
        <?php endif; ?>
