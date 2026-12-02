<?php
/**
 * Issue Instances Export API.
 *
 * Exports all instances of a single issue across a site, consolidating common
 * remediation guidance into an overview header and providing a detailed manifest of occurrences.
 *
 * @package Site Audit\API\Export
 * @author  Site Audit
 */

require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\IssueInstanceExportDataBuilder;

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();

    $siteId = isset($_GET['site_id']) ? (int)$_GET['site_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
    if (!$siteId) {
        throw new Exception("Site ID is required");
    }

    $code = trim($_GET['code'] ?? '');
    if ($code === '') {
        throw new Exception("Issue code is required");
    }

    $engine = $_GET['engine'] ?? $_GET['lens'] ?? null;
    $format = strtolower(trim($_GET['format'] ?? 'csv'));

    $builder = new IssueInstanceExportDataBuilder($db);
    $data = $builder->build($siteId, $code, $engine);

    $safeSiteName = preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($data['site']['name']));
    $safeCode = preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($code));
    $dateStamp = date('Y-m-d');

    if ($format === 'json') {
        $filename = "issue-{$safeCode}-{$safeSiteName}-{$dateStamp}.json";
        header('Content-Type: application/json; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        echo $builder->toJson($data);
        exit;
    }

    if ($format === 'md' || $format === 'markdown') {
        $filename = "issue-handoff-{$safeCode}-{$safeSiteName}-{$dateStamp}.md";
        header('Content-Type: text/markdown; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        echo $builder->toMarkdown($data);
        exit;
    }

    // Default CSV
    $filename = "issue-instances-{$safeCode}-{$safeSiteName}-{$dateStamp}.csv";
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"{$filename}\"");
    echo $builder->toCsv($data);
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    if (isset($_GET['format']) && $_GET['format'] === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $e->getMessage()]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo "Export Failed: " . $e->getMessage();
    }
    error_log("Issue Instances Export Error: " . $e->getMessage());
}

