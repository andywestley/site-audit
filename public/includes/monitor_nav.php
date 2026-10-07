<?php
/**
 * @file monitor_nav.php
 * @description Shared navigation bar and section tabs for the Monitoring suite.
 */
$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$isQueueTab = strpos($currentUri, '/monitor/index.php') !== false || ($currentUri === '/monitor/' || $currentUri === '/monitor');
$isHistoryTab = strpos($currentUri, '/monitor/jobs.php') !== false;
$isCrawlerTab = strpos($currentUri, '/monitor/crawler.php') !== false;
$isExportTab = strpos($currentUri, '/monitor/exports.php') !== false;
?>
<div class="row mb-3">
    <div class="col-12">
        <div class="d-flex flex-wrap gap-2 border-bottom pb-2">
            <a href="/monitor/index.php" class="btn btn-sm <?= $isQueueTab ? 'btn-primary shadow-sm fw-bold' : 'btn-outline-secondary' ?>">
                <i class="bi bi-speedometer2 me-1"></i> Scan Queue &amp; Workers
            </a>
            <a href="/monitor/jobs.php" class="btn btn-sm <?= $isHistoryTab ? 'btn-primary shadow-sm fw-bold' : 'btn-outline-secondary' ?>">
                <i class="bi bi-clock-history me-1"></i> Completed Scan History
            </a>
            <a href="/monitor/crawler.php" class="btn btn-sm <?= $isCrawlerTab ? 'btn-primary shadow-sm fw-bold' : 'btn-outline-secondary' ?>">
                <i class="bi bi-robot me-1"></i> Discovery Crawler
            </a>
            <a href="/monitor/exports.php" class="btn btn-sm <?= $isExportTab ? 'btn-primary shadow-sm fw-bold' : 'btn-outline-secondary' ?>">
                <i class="bi bi-file-earmark-pdf me-1"></i> Export &amp; Reports
            </a>
        </div>
    </div>
</div>
