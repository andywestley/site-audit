<?php
/**
 * @file export_lighthouse.php
 * @description On-demand export endpoint for official Google Lighthouse report formats (HTML, JSON, CSV).
 * Generates reports Just-In-Time from compressed snapshots without storing redundant static HTML files.
 * 
 * @package Site Audit\API\Export
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;

$auth = getAuth();
$auth->requireLogin();

$pageId = isset($_GET['page_id']) ? (int)$_GET['page_id'] : 0;
$format = isset($_GET['format']) ? strtolower(trim((string)$_GET['format'])) : 'html';
$download = isset($_GET['download']) ? (int)$_GET['download'] : ($format !== 'html' ? 1 : 0);

if ($pageId <= 0) {
    http_response_code(400);
    die("Invalid page ID.");
}

$db = getDatabase();
$pdo = $db->getPdo();

$stmt = $pdo->prepare("SELECT p.id, p.url, p.site_id, s.name AS site_name FROM pages p JOIN sites s ON p.site_id = s.id WHERE p.id = ?");
$stmt->execute([$pageId]);
$page = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$page) {
    http_response_code(404);
    die("Page not found.");
}

$snapshotFile = __DIR__ . '/../../data/lighthouse/' . $pageId . '.json.gz';

if (!file_exists($snapshotFile)) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Lighthouse Snapshot Not Found</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    </head>
    <body class="bg-light p-5">
        <div class="card shadow-sm mx-auto" style="max-width: 600px;">
            <div class="card-body p-4 text-center">
                <div class="text-warning mb-3">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-exclamation-triangle" viewBox="0 0 16 16">
                        <path d="M7.938 2.016A.13.13 0 0 1 8.002 2a.13.13 0 0 1 .063.016.146.146 0 0 1 .054.057l6.857 11.667c.036.06.035.124.002.183a.163.163 0 0 1-.054.06.145.145 0 0 1-.066.017H1.146a.145.145 0 0 1-.066-.017.163.163 0 0 1-.054-.06.176.176 0 0 1 .002-.183L7.884 2.073a.147.147 0 0 1 .054-.057zm1.044-.45a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767L8.982 1.566z"/>
                        <path d="M7.002 12a1 1 0 1 1 2 0 1 1 0 0 1-2 0zM7.1 5.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0z"/>
                    </svg>
                </div>
                <h4 class="card-title fw-bold">Raw Lighthouse Snapshot Not Available</h4>
                <p class="text-muted">
                    No raw Lighthouse report snapshot was found for this page (<code><?= htmlspecialchars($page['url']) ?></code>).
                </p>
                <div class="alert alert-info text-start small mb-4">
                    <strong>Why is this?</strong> Raw Lighthouse snapshots are saved during active scans when the Lighthouse engine is enabled. Older scans run prior to this feature or scans run in fast degraded mode do not have a stored snapshot.
                </div>
                <p class="mb-4">To generate an exportable Lighthouse snapshot, rescan this page from the Page Audit or Site Overview view.</p>
                <a href="/site/<?= (int)$page['site_id'] ?>/insights/?page_id=<?= (int)$page['id'] ?>" class="btn btn-primary">Return to Page Insights</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Generate a clean safe slug for the filename
$slug = trim(preg_replace('/[^a-zA-Z0-9_\-]+/', '_', parse_url($page['url'], PHP_URL_PATH) ?? 'page'), '_');
if (empty($slug)) {
    $slug = 'homepage';
}
$baseFileName = "lighthouse_{$slug}_{$pageId}";

if ($format === 'json') {
    $rawGz = file_get_contents($snapshotFile);
    $json = gzdecode($rawGz);
    if ($json === false) {
        http_response_code(500);
        die("Failed to decompress Lighthouse snapshot.");
    }

    header('Content-Type: application/json; charset=utf-8');
    if ($download) {
        header("Content-Disposition: attachment; filename=\"{$baseFileName}.json\"");
    } else {
        header("Content-Disposition: inline; filename=\"{$baseFileName}.json\"");
    }
    header('Content-Length: ' . strlen($json));
    echo $json;
    exit;
}

// For HTML and CSV, use the Node CLI renderer
$nodeBin = 'node';
$stmtOpt = $pdo->prepare("SELECT value FROM settings WHERE `key` = 'node_binary_path' LIMIT 1");
$stmtOpt->execute();
$rowOpt = $stmtOpt->fetch(PDO::FETCH_ASSOC);
if (!empty($rowOpt['value'])) {
    $nodeBin = $rowOpt['value'];
}

$scriptPath = escapeshellarg(realpath(__DIR__ . '/../../bin/render_lighthouse.js'));
$inputArg = escapeshellarg(realpath($snapshotFile));
$fmtArg = escapeshellarg($format === 'csv' ? 'csv' : 'html');

$cmd = escapeshellcmd($nodeBin) . " {$scriptPath} --input={$inputArg} --format={$fmtArg}";

$descriptors = [
    1 => ['pipe', 'w'], // stdout
    2 => ['pipe', 'w']  // stderr
];

$process = proc_open($cmd, $descriptors, $pipes, realpath(__DIR__ . '/../../'));

if (!is_resource($process)) {
    http_response_code(500);
    die("Failed to start Lighthouse report renderer.");
}

$output = stream_get_contents($pipes[1]);
fclose($pipes[1]);

$stderr = stream_get_contents($pipes[2]);
fclose($pipes[2]);

$exitCode = proc_close($process);

if ($exitCode !== 0 || empty($output)) {
    http_response_code(500);
    die("Lighthouse render error: " . htmlspecialchars($stderr ?: "Exit code {$exitCode}"));
}

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"{$baseFileName}.csv\"");
    header('Content-Length: ' . strlen($output));
    echo $output;
    exit;
}

// Default HTML
header('Content-Type: text/html; charset=utf-8');
if ($download) {
    header("Content-Disposition: attachment; filename=\"{$baseFileName}.html\"");
} else {
    header("Content-Disposition: inline; filename=\"{$baseFileName}.html\"");
}
header('Content-Length: ' . strlen($output));
echo $output;
exit;
