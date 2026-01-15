<?php
use App\Database;
use App\Auth;

// Ensure Auth is checked
$db = new Database(__DIR__ . '/../../db/database.sqlite');
$auth = new Auth($db);
$auth->requireLogin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Accessibility Analyser</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .blink { animation: blinker 1.5s linear infinite; }
        @keyframes blinker { 50% { opacity: 0.5; } }
        /* Ensure footer sticks to bottom if content is short */
        body { display: flex; flex-direction: column; min-height: 100vh; }
        main { flex: 1; }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container">
            <a class="navbar-brand" href="/">Accessibility Analyser</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <div class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="/">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="monitor.php">Monitor</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="admin_logs.php">Logs</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="migrate.php">Migrate DB</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="verify_db.php">Verify DB</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="settings.php">Global Settings</a>
                    </li>
                </div>
            </div>
        </div>
    </nav>
    <main class="container">
