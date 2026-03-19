<?php
/**
 * Shared UI Header.
 *
 * Standard HTML header including authentication checks, breadcrumbs, 
 * meta tags, and critical CSS/JS resource links.
 * 
 * @package FourCore\UI
 * @author  FourCore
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
    <title>FourCore</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <script src="/js/logger.js"></script>
    <style>
        .blink { animation: blinker 1.5s linear infinite; }
        @keyframes blinker { 50% { opacity: 0.5; } }
        /* Ensure footer sticks to bottom if content is short */
        body { display: flex; flex-direction: column; min-height: 100vh; }
        main { flex: 1; }
        
        /* Table Sorting */
        th[data-type] { position: relative; padding-right: 20px; }
        th[data-type]:hover { color: #0d6efd; background-color: #f8f9fa; }
        th[data-type]::after {
            content: '↕'; /* Default Sort Icon */
            position: absolute;
            right: 5px;
            opacity: 0.3;
            font-size: 0.8em;
        }
        th[aria-sort="ascending"]::after { content: '▲'; opacity: 1; color: #0d6efd; }
        th[aria-sort="descending"]::after { content: '▼'; opacity: 1; color: #0d6efd; }
        
        /* Tooltip Text Alignment */
        .tooltip-inner { text-align: left !important; }
        
        /* Custom Colors */
        .bg-purple { background-color: #6f42c1 !important; }
        .bg-indigo { background-color: #6610f2 !important; }
        .bg-teal   { background-color: #20c997 !important; }
        .bg-orange { background-color: #fd7e14 !important; }
        .bg-pink   { background-color: #e83e8c !important; }
        .text-pink { color: #e83e8c !important; }
    </style>
    <script src="/js/export_manager.js"></script>
    <script>document.addEventListener('DOMContentLoaded', () => ExportManager.init());</script>
</head>
<body class="bg-light">

<!-- Global Export Progress Modal -->
<div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <!-- Close button for user control -->
            <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close"></button>
            
            <div class="modal-body text-center p-5">
                <div id="exportLoader">
                    <div class="spinner-border text-primary mb-4" style="width: 3rem; height: 3rem;" role="status"></div>
                    <h4 class="fw-bold">Generating Report...</h4>
                    <p class="text-muted">This may take a minute for large sites. We are preparing your data in the background.</p>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-3" data-bs-dismiss="modal">Run in Background</button>
                </div>
                <div id="exportSuccess" style="display: none;">
                    <div class="mb-4 text-success display-1"><i class="bi bi-check-circle-fill"></i></div>
                    <h4 class="fw-bold">Report Ready!</h4>
                    <p class="text-muted">Your report has been generated successfully.</p>
                    <div class="d-grid gap-2 mt-4">
                        <a href="#" id="downloadBtn" class="btn btn-primary btn-lg" target="_blank">Download Now</a>
                        <button class="btn btn-link text-muted" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
                <div id="exportError" style="display: none;">
                    <div class="mb-4 text-danger display-1"><i class="bi bi-exclamation-octagon-fill"></i></div>
                    <h4 class="fw-bold">Generation Failed</h4>
                    <p id="errorMsg" class="text-danger small"></p>
                    <div class="d-grid gap-2 mt-4">
                        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="/">FourCore</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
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
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item <?= $view === 'insights' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/insights/">Lighthouse insights</a></li>
                                <li><a class="dropdown-item <?= $view === 'metadata' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/metadata/">Metadata and social insights</a></li>
                                <li><a class="dropdown-item <?= $view === 'content' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/content/">Content insights</a></li>
                                <li><a class="dropdown-item <?= $view === 'values' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/values/">Brand values</a></li>
                            </ul>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Site admin</a>
                            <ul class="dropdown-menu shadow-sm">
                                <li><a class="dropdown-item" href="/site/<?= $site_id ?>/settings.php"><i class="bi bi-gear me-2"></i>Site settings</a></li>
                                <li><a class="dropdown-item <?= $view === 'remediated' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/issues/remediated.php"><i class="bi bi-shield-check me-2"></i>Remediation log</a></li>
                            </ul>
                        </li>
                    </ul>
                <?php endif; ?>
                <div class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Admin</a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><a class="dropdown-item" href="/monitor/index.php"><i class="bi bi-speedometer2 me-2"></i>System Monitor</a></li>
                            <li><a class="dropdown-item" href="/monitor/exports.php"><i class="bi bi-file-earmark-pdf me-2"></i>Export Monitor</a></li>
                            <li><a class="dropdown-item" href="/admin/remediation/index.php"><i class="bi bi-journal-medical me-2"></i>Remediation Dictionary</a></li>
                            <li><a class="dropdown-item" href="/admin/index.php"><i class="bi bi-shield-lock me-2"></i>Admin Area</a></li>
                        </ul>
                    </li>
                </div>
            </div>
        </div>
    </nav>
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
