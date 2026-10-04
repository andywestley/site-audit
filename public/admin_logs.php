<?php
/**
 * Admin Log Viewer.
 *
 * Log viewer for system administrators. Provides real-time tailing of 
 * worker, crawler, and PHP error logs.
 * 
 * @package Site Audit\UI\Admin
 * @author  Site Audit
 */
require_once __DIR__ . '/includes/init.php';
$auth = getAuth();
$auth->requireLogin();

// Simple Tail Function
function tail($filepath, $lines = 100) {
    if (!file_exists($filepath)) return ["Log file not found: $filepath"];
    
    $data = file($filepath);
    return array_slice($data, -$lines);
}

$logDir = __DIR__ . '/../logs';
$errorLog = $logDir . '/php_errors.log';
$crawlerLog = $logDir . '/discovery_crawler.log';
$logType = $_GET['log'] ?? 'worker';
$selectedFile = $_GET['file'] ?? '';

$workerLogs = glob($logDir . '/worker-!(*exporter*).log', GLOB_BRACE);
if (empty($workerLogs)) $workerLogs = glob($logDir . '/worker.log'); // Fallback

$exportLogs = glob($logDir . '/worker-exporter-*.log');
if (empty($exportLogs)) $exportLogs = glob($logDir . '/export_worker.log'); // Fallback

// Sort newest first
$sortFn = function($a, $b) { return filemtime($b) - filemtime($a); };
usort($workerLogs, $sortFn);
usort($exportLogs, $sortFn);

$fileToRead = match($logType) {
    'worker' => !empty($selectedFile) ? $logDir . '/' . basename($selectedFile) : ($workerLogs[0] ?? ($logDir . '/worker.log')),
    'export' => !empty($selectedFile) ? $logDir . '/' . basename($selectedFile) : ($exportLogs[0] ?? ($logDir . '/export_worker.log')),
    'php' => $errorLog,
    'crawler' => $crawlerLog,
    default => $workerLogs[0] ?? ($logDir . '/worker.log')
};

$lines = tail($fileToRead, 200);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin Settings', 'url' => '/admin/index.php'],
    ['label' => 'Server Logs']
];

require_once __DIR__ . '/includes/header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h2 mb-0">Server Logs</h1>
    <div class="btn-group">
        <a href="?log=worker" class="btn btn-<?= $logType === 'worker' ? 'primary' : 'outline-primary' ?>">Scanner Log</a>
        <a href="?log=export" class="btn btn-<?= $logType === 'export' ? 'primary' : 'outline-primary' ?>">Export Log</a>
        <a href="?log=crawler" class="btn btn-<?= $logType === 'crawler' ? 'primary' : 'outline-primary' ?>">Discovery Crawler</a>
        <a href="?log=php" class="btn btn-<?= $logType === 'php' ? 'primary' : 'outline-primary' ?>">PHP Errors</a>
    </div>
</div>

<?php 
$showFileTabs = ($logType === 'worker' && count($workerLogs) > 1) || ($logType === 'export' && count($exportLogs) > 1);
if ($showFileTabs): 
    $filesToShow = ($logType === 'worker') ? $workerLogs : $exportLogs;
?>
<div class="mb-3">
    <label class="form-label small text-muted">Select Worker Log Instance:</label>
    <div class="d-flex gap-2 flex-wrap">
        <?php foreach ($filesToShow as $logFile): 
            $filename = basename($logFile);
            $isActive = (basename($fileToRead) === $filename);
            $shortName = ($filename === 'worker.log' || $filename === 'export_worker.log') ? 'Global' : str_replace(['worker-', 'exporter-', '.log'], '', $filename);
        ?>
            <a href="?log=<?= $logType ?>&file=<?= urlencode($filename) ?>" class="btn btn-sm btn-<?= $isActive ? 'secondary' : 'outline-secondary' ?>">
                <?= htmlspecialchars($shortName) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card bg-dark text-white">
    <div class="card-header d-flex justify-content-between">
        <span>File: <?= htmlspecialchars(basename($fileToRead)) ?></span>
        <a href="admin_logs.php?log=<?= $logType ?>" class="btn btn-sm btn-light">Refresh</a>
    </div>
    <div class="card-body p-0">
        <div style="height: 600px; overflow-y: auto; padding: 10px; font-family: monospace; white-space: pre-wrap;" id="logContainer" tabindex="0" role="region" aria-label="System Log Output"><?php 
            foreach ($lines as $line):
                $color = '#d4d4d4'; // Default
                if (strpos($line, '[ERROR]') !== false) $color = '#f8d7da';
                if (strpos($line, 'Worker started') !== false) $color = '#d1e7dd';
                if (strpos($line, '[INFO]') !== false) $color = '#93c5fd';
                if (strpos($line, '[DEBUG]') !== false) $color = '#cbd5e1';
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
