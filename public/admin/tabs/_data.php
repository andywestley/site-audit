<?php
// public/admin/tabs/_data.php

// Fetch current settings
$settings = [];
$rows = $pdo->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
$settings = array_merge([
    'worker_limit' => 10, 
    'max_scanner_workers' => 3, 
    'max_exporter_workers' => 1,
    'scan_delay' => 1, 
    'wcag_level' => 'AA', 
    'include_best_practices' => 1, 
    'log_max_size' => 5
], $rows);

// Fetch Users
$users = $pdo->query("SELECT username, created_at FROM users ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// DIAGNOSTICS (For Maintenance Tab)
// Issue Diagnostics
$issueCount = $pdo->query("SELECT COUNT(*) FROM issues")->fetchColumn();
$topCodes = $pdo->query("SELECT code, COUNT(*) as c FROM issues GROUP BY code ORDER BY c DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$topCriteria = $pdo->query("SELECT wcag_criteria, COUNT(*) as c FROM issues GROUP BY wcag_criteria ORDER BY c DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

// Advanced Diagnostics
$sourceDistrib = $pdo->query("SELECT source_type, COUNT(*) as c FROM issues GROUP BY source_type")->fetchAll(PDO::FETCH_KEY_PAIR);
$statusDistrib = $pdo->query("SELECT status, COUNT(*) as c FROM issues GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$pageStatusMismatch = $pdo->query("
    SELECT p.status, COUNT(i.id) as c 
    FROM issues i 
    JOIN pages p ON i.page_id = p.id 
    GROUP BY p.status
")->fetchAll(PDO::FETCH_KEY_PAIR);

$dbPathReal = realpath(__DIR__ . '/../../../db/database.sqlite');
$pageStats = $pdo->query("SELECT status, count(*) as c FROM pages GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$queueSample = $pdo->query("SELECT id, url FROM pages WHERE status='queued' LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);

$reportRepo = new \App\ReportRepository($db);
$lockedHours = $reportRepo->getLockedSchedulerHours();
$conflictingSchedules = $reportRepo->getConflictingSchedules($lockedHours);

