<?php
require_once __DIR__ . '/../vendor/autoload.php';

// Simple Tail Function
function tail($filepath, $lines = 100) {
    if (!file_exists($filepath)) return ["Log file not found: $filepath"];
    
    $data = file($filepath);
    return array_slice($data, -$lines);
}

$workerLog = __DIR__ . '/../logs/worker.log';
$errorLog = __DIR__ . '/../logs/php_errors.log';
$crawlerLog = __DIR__ . '/../logs/discovery_crawler.log';

$logType = $_GET['log'] ?? 'worker';
$fileToRead = match($logType) {
    'worker' => $workerLog,
    'php' => $errorLog,
    'crawler' => $crawlerLog,
    default => $workerLog
};

$lines = tail($fileToRead, 200);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin Settings', 'url' => '/admin/index.php'],
    ['label' => 'Server Logs']
];

require_once __DIR__ . '/includes/header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2>Server Logs</h2>
    <div class="btn-group">
        <a href="?log=worker" class="btn btn-<?= $logType === 'worker' ? 'primary' : 'outline-primary' ?>">Worker Log</a>
        <a href="?log=crawler" class="btn btn-<?= $logType === 'crawler' ? 'primary' : 'outline-primary' ?>">Discovery Crawler</a>
        <a href="?log=php" class="btn btn-<?= $logType === 'php' ? 'primary' : 'outline-primary' ?>">PHP Errors</a>
    </div>
</div>

<div class="card bg-dark text-white">
    <div class="card-header d-flex justify-content-between">
        <span>File: <?= htmlspecialchars(basename($fileToRead)) ?></span>
        <a href="admin_logs.php?log=<?= $logType ?>" class="btn btn-sm btn-light">Refresh</a>
    </div>
    <div class="card-body p-0">
        <div style="height: 600px; overflow-y: auto; padding: 10px; font-family: monospace; white-space: pre-wrap;" id="logContainer"><?php 
            foreach ($lines as $line):
                $color = '#d4d4d4'; // Default
                if (strpos($line, '[ERROR]') !== false) $color = '#f8d7da';
                if (strpos($line, 'Worker started') !== false) $color = '#d1e7dd';
                if (strpos($line, '[INFO]') !== false) $color = '#81a1c1';
                if (strpos($line, '[DEBUG]') !== false) $color = '#6c757d';
                echo '<span style="display: block; color: ' . $color . ';">' . htmlspecialchars($line) . '</span>';
            endforeach; 
        ?></div>
    </div>
</div>

<script>
    // Auto-scroll to bottom
    const container = document.getElementById('logContainer');
    container.scrollTop = container.scrollHeight;
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
