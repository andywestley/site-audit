<?php
/**
 * @file export_lighthouse_bulk.php
 * @description Site-wide bulk ZIP export for Google Lighthouse report snapshots.
 * Generates an archive containing all scanned pages' official Lighthouse reports
 * Just-In-Time from compressed snapshots without storing static HTML files on disk.
 * 
 * @package Site Audit\API\Export
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;

$auth = getAuth();
$auth->requireLogin();

$siteId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$format = isset($_GET['format']) ? strtolower(trim((string)$_GET['format'])) : 'html';
if (!in_array($format, ['html', 'json'])) {
    $format = 'html';
}

if ($siteId <= 0) {
    http_response_code(400);
    die("Invalid site ID.");
}

$db = getDatabase();
$pdo = $db->getPdo();

$stmt = $pdo->prepare("SELECT id, name, base_url FROM sites WHERE id = ?");
$stmt->execute([$siteId]);
$site = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$site) {
    http_response_code(404);
    die("Site not found.");
}

// Fetch all pages for this site
$stmt = $pdo->prepare("SELECT id, url FROM pages WHERE site_id = ? ORDER BY id ASC");
$stmt->execute([$siteId]);
$allPages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$storageDir = realpath(__DIR__ . '/../../data/lighthouse');
$availablePages = [];

if ($storageDir && is_dir($storageDir)) {
    foreach ($allPages as $p) {
        $snapPath = $storageDir . DIRECTORY_SEPARATOR . $p['id'] . '.json.gz';
        if (file_exists($snapPath)) {
            $availablePages[] = [
                'id' => (int)$p['id'],
                'url' => $p['url'],
                'snapshot_path' => $snapPath
            ];
        }
    }
}

if (empty($availablePages)) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>No Lighthouse Snapshots Available</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    </head>
    <body class="bg-light p-5">
        <div class="card shadow-sm mx-auto" style="max-width: 640px;">
            <div class="card-body p-4 text-center">
                <div class="text-warning mb-3">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-archive" viewBox="0 0 16 16">
                        <path d="M0 2a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1v7.5a2.5 2.5 0 0 1-2.5 2.5h-9A2.5 2.5 0 0 1 1 12.5V5a1 1 0 0 1-1-1V2zm2 3v7.5A1.5 1.5 0 0 0 3.5 14h9a1.5 1.5 0 0 0 1.5-1.5V5H2zm13-3H1v2h14V2zM5 7.5a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5z"/>
                    </svg>
                </div>
                <h4 class="card-title fw-bold">No Lighthouse Snapshots Found</h4>
                <p class="text-muted">
                    None of the <strong><?= count($allPages) ?></strong> pages for <strong><?= htmlspecialchars($site['name']) ?></strong> currently have stored raw Lighthouse snapshots.
                </p>
                <div class="alert alert-info text-start small mb-4">
                    <strong>Why is this?</strong> Raw Lighthouse snapshots are saved during active scans when the Lighthouse engine is enabled. Older scans run prior to this feature or scans run in fast degraded mode do not have stored snapshots.
                </div>
                <p class="mb-4">To capture exportable Lighthouse snapshots across this site, initiate a crawl/scan from the Site Overview or Crawler tab.</p>
                <a href="/site/<?= (int)$siteId ?>/export_wizard.php" class="btn btn-primary">Return to Export Hub</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Prepare ZIP file path
$cleanSlug = trim(preg_replace('/[^a-zA-Z0-9_\-]+/', '_', $site['name'] ?: 'site_' . $siteId), '_');
$timestamp = date('Ymd_His');
$zipFileName = "lighthouse_{$cleanSlug}_{$format}_{$timestamp}.zip";

$exportsDir = realpath(__DIR__ . '/../exports');
if (!$exportsDir) {
    $exportsDir = __DIR__ . '/../exports';
    if (!is_dir($exportsDir)) {
        mkdir($exportsDir, 0755, true);
    }
}
$outputZipPath = $exportsDir . DIRECTORY_SEPARATOR . $zipFileName;

// Prepare temporary manifest for the Node batch script
$tmpDir = sys_get_temp_dir();
$manifestFile = $tmpDir . DIRECTORY_SEPARATOR . 'lh_manifest_' . $siteId . '_' . uniqid() . '.json';

$manifestData = [
    'site_id' => (int)$site['id'],
    'site_name' => $site['name'],
    'site_url' => $site['base_url'],
    'format' => $format,
    'output_zip' => $outputZipPath,
    'pages' => $availablePages
];

file_put_contents($manifestFile, json_encode($manifestData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

// Resolve Node binary path from settings
$nodeBin = 'node';
$stmtOpt = $pdo->prepare("SELECT value FROM settings WHERE `key` = 'node_binary_path' LIMIT 1");
$stmtOpt->execute();
$rowOpt = $stmtOpt->fetch(PDO::FETCH_ASSOC);
if (!empty($rowOpt['value'])) {
    $nodeBin = $rowOpt['value'];
}

$scriptPath = escapeshellarg(realpath(__DIR__ . '/../../bin/bulk_lighthouse_zip.js'));
$manifestArg = escapeshellarg($manifestFile);

$cmd = escapeshellcmd($nodeBin) . " {$scriptPath} --manifest={$manifestArg}";

$descriptors = [
    1 => ['pipe', 'w'], // stdout
    2 => ['pipe', 'w']  // stderr
];

$process = proc_open($cmd, $descriptors, $pipes, realpath(__DIR__ . '/../../'));

if (!is_resource($process)) {
    @unlink($manifestFile);
    http_response_code(500);
    die("Failed to execute bulk Lighthouse ZIP builder.");
}

$stdout = stream_get_contents($pipes[1]);
fclose($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[2]);
$exitCode = proc_close($process);

@unlink($manifestFile);

if ($exitCode !== 0 || !file_exists($outputZipPath)) {
    http_response_code(500);
    die("Bulk ZIP build failed: " . htmlspecialchars($stderr ?: $stdout ?: "Process exited with code {$exitCode}"));
}

// Optionally record job in export_jobs table so it is tracked and automatically cleaned up
try {
    $stmtJob = $pdo->prepare("
        INSERT INTO export_jobs (site_id, job_type, format, status, output_file, progress, created_at, completed_at)
        VALUES (?, 'lighthouse_bulk', ?, 'completed', ?, 100, datetime('now'), datetime('now'))
    ");
    $stmtJob->execute([$siteId, $format, 'exports/' . $zipFileName]);
} catch (Exception $e) {
    // Non-fatal if export_jobs insert fails
}

// Stream download to browser
header('Content-Type: application/zip');
header("Content-Disposition: attachment; filename=\"{$zipFileName}\"");
header('Content-Length: ' . filesize($outputZipPath));
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($outputZipPath);
exit;
