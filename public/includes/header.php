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
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container">
            <a class="navbar-brand" href="/">FourCore</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <div class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="/">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="/monitor/index.php">Monitor</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="/admin/index.php">Admin</a>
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
