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
    <title>Site Audit</title>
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

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="/">Site Audit</a>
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
                        <li class="nav-item dropdown" id="export-nav-item">
                            <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
                                Reports
                                <span id="export-notification-badge" class="badge rounded-pill bg-danger ms-2" style="display: none; font-size: 0.6em;">!</span>
                            </a>
                            <ul class="dropdown-menu shadow-sm">
                                <li><h6 class="dropdown-header">Website Audit</h6></li>
                                <li><a class="dropdown-item" href="/site/<?= $site_id ?>/export_wizard.php"><i class="bi bi-magic me-2"></i>Audit Export Wizard</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Compliance Statement</h6></li>
                                <li><a class="dropdown-item" href="javascript:ExportManager.start('statement', <?= $site_id ?>, 'html')">Web Statement (HTML)</a></li>
                                <li><a class="dropdown-item" href="javascript:ExportManager.start('statement', <?= $site_id ?>, 'pdf')">PDF Export</a></li>
                                <li><a class="dropdown-item" href="javascript:ExportManager.start('statement', <?= $site_id ?>, 'word')">Word Export</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Monitoring</h6></li>
                                <li><a class="dropdown-item" href="/monitor/exports.php"><i class="bi bi-speedometer2 me-2"></i>Global Export Monitor</a></li>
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
                            <li><a class="dropdown-item" href="/monitor/index.php"><i class="bi bi-speedometer2 me-2"></i>Scan queue monitor</a></li>
                            <li><a class="dropdown-item" href="/monitor/exports.php"><i class="bi bi-file-earmark-pdf me-2"></i>Export Monitor</a></li>
                            <li><a class="dropdown-item" href="/admin/remediation/index.php"><i class="bi bi-journal-medical me-2"></i>Remediation Dictionary</a></li>
                            <li><a class="dropdown-item" href="/admin/index.php"><i class="bi bi-shield-lock me-2"></i>Admin Area</a></li>
                        </ul>
                    </li>
                </div>
            </div>
        </div>
    </nav>
    <!-- Global Toast Container -->
    <div id="toastPlacement" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1060;">
        <!-- Toasts injected here dynamically -->
    </div>

    <script>
        /**
         * Global Toast Helper (Accessibility Enhanced)
         * @param {string} msg 
         * @param {string} type 'primary', 'success', 'danger', 'warning'
         */
        window.showToast = function(msg, type = 'primary') {
            const container = document.getElementById('toastPlacement');
            if (!container) return;

            const toastId = 'toast-' + Date.now();
            
            // Determine accessibility attributes
            // Success/Info are polite, Errors/Warnings are assertive
            const isAssertive = (type === 'danger' || type === 'warning');
            const role = isAssertive ? 'alert' : 'status';
            const ariaLive = isAssertive ? 'assertive' : 'polite';
            
            // Icon mapping
            const icons = {
                success: { class: 'bi-check-circle', label: 'Success' },
                danger: { class: 'bi-exclamation-octagon', label: 'Error' },
                warning: { class: 'bi-exclamation-triangle', label: 'Warning' },
                primary: { class: 'bi-info-circle', label: 'Notification' }
            };
            const icon = icons[type] || icons.primary;

            // Template for the toast
            const toastHtml = `
                <div id="${toastId}" class="toast align-items-center text-white bg-${type} border-0 mb-2" 
                     role="${role}" aria-live="${ariaLive}" aria-atomic="true">
                    <div class="d-flex">
                        <div class="toast-body d-flex align-items-center">
                            <span class="visually-hidden">${icon.label}: </span>
                            <i class="bi ${icon.class} me-2" aria-hidden="true"></i>
                            <span>${msg}</span>
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close Notification"></button>
                    </div>
                </div>
            `;

            // Inject and show
            container.insertAdjacentHTML('beforeend', toastHtml);
            const toastEl = document.getElementById(toastId);
            
            if (typeof bootstrap !== 'undefined') {
                const bToast = new bootstrap.Toast(toastEl, { autohide: !isAssertive, delay: 5000 });
                bToast.show();
                
                // Cleanup DOM after hidden
                toastEl.addEventListener('hidden.bs.toast', () => {
                    toastEl.remove();
                });
            } else {
                console.warn("Bootstrap not loaded yet for toast:", msg);
                // Fallback cleanup if bootstrap fails
                setTimeout(() => toastEl.remove(), 6000);
            }
        };
    </script>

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
