<?php
/**
 * @file export_editorial.php
 * @description API endpoint for exporting Content & Editorial Remediation Reports in HTML, Word (DOCX), Markdown, CSV, or JSON.
 * Utilizes EditorialReportDataBuilder for issue filtering/aggregation and TemplateRenderer for presentation.
 * 
 * @package Site Audit\API\Export
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;
use App\EditorialReportDataBuilder;

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();
    $repo = new ReportRepository($db);

    $siteId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if (!$siteId) {
        throw new Exception("Site ID is required");
    }

    $format = strtolower($_GET['format'] ?? 'html');
    $categoryFilter = $_GET['category'] ?? '';

    $filters = [];
    if (!empty($categoryFilter)) {
        $filters['category'] = $categoryFilter;
    }

    // 1. Build editorial dataset
    $builder = new EditorialReportDataBuilder($db);
    $data = $builder->build($siteId, $filters);

    $safeSiteName = preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($data['site_name']));
    $dateStamp = date('Y-m-d');

    // 2. CSV Export
    if ($format === 'csv') {
        $filename = "editorial-report-{$safeSiteName}-{$dateStamp}.csv";
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        echo $builder->toCsv($data);
        exit;
    }

    // 3. JSON Export
    if ($format === 'json') {
        $filename = "editorial-report-{$safeSiteName}-{$dateStamp}.json";
        header('Content-Type: application/json; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        echo $builder->toJson($data);
        exit;
    }

    // 4. Initialize template renderer for HTML / MD / DOCX
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');

    // Markdown Export
    if ($format === 'md' || $format === 'markdown') {
        $dataMd = $builder->escapeForMarkdown($data);
        $content = $renderer->render('editorial_report.md', $dataMd);
        $filename = "editorial-report-{$safeSiteName}-{$dateStamp}.md";

        if (isset($_GET['download'])) {
            header('Content-Type: text/markdown; charset=utf-8');
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
        } else {
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo $content;
        exit;
    }

    // Render HTML content with defensive escaping
    $dataHtml = $builder->escapeForHtml($data);
    $htmlContent = $renderer->render('editorial_report.html', $dataHtml);

    // Word / DOCX Export
    if ($format === 'word' || $format === 'docx') {
        $nodePath = resolveEditorialNodePath($repo);
        $tempDocx = tempnam(sys_get_temp_dir(), 'edit_rep_') . '.docx';
        $tempHtml = tempnam(sys_get_temp_dir(), 'edit_rep_') . '.html';

        // Clean CSS widths and complex rules for html-to-docx parser
        $wordContent = preg_replace('/style="[^"]*width:[^"]*"/i', '', $htmlContent);
        file_put_contents($tempHtml, $wordContent);

        $scriptPath = __DIR__ . '/../../worker/export_word.js';
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($tempHtml) . " " . escapeshellarg($tempDocx) . " 2>&1";
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempDocx)) {
            $filename = "Editorial-Report-{$safeSiteName}-{$dateStamp}.docx";
            header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
            header('Content-Length: ' . filesize($tempDocx));
            readfile($tempDocx);
            @unlink($tempHtml);
            @unlink($tempDocx);
            exit;
        } else {
            renderEditorialExportError($cmd, $output);
        }
    }

    // Default HTML View / Download
    if (isset($_GET['download'])) {
        $filename = "Editorial-Report-{$safeSiteName}-{$dateStamp}.html";
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
    } else {
        header('Content-Type: text/html; charset=utf-8');
    }
    echo $htmlContent;

} catch (Throwable $e) {
    http_response_code(500);
    echo "<h1>Editorial Report Export Error</h1>";
    echo "<div style='background:#f8d7da;color:#721c24;padding:15px;border:1px solid #f5c6cb;border-radius:5px;'>";
    echo "<strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
    echo "<small>File: " . htmlspecialchars($e->getFile()) . " (Line " . $e->getLine() . ")</small>";
    echo "</div>";
    error_log("Editorial Report Export Error: " . $e->getMessage());
}

/**
 * Helper to resolve Node binary path across Plesk / Linux / Windows environments.
 */
function resolveEditorialNodePath(ReportRepository $repo): string {
    $dbNodePath = $repo->getGlobalSetting('node_binary_path');
    if (!empty(trim((string)$dbNodePath))) {
        return trim($dbNodePath);
    }
    $whichNode = shell_exec('which node');
    if (!empty(trim((string)$whichNode))) {
        return trim($whichNode);
    }
    $candidates = [
        '/usr/bin/node',
        '/usr/local/bin/node',
        '/bin/node',
        '/var/www/.nvm/versions/node/v18.0.0/bin/node',
        '/opt/cpanel/ea-nodejs18/bin/node',
        '/opt/cpanel/ea-nodejs20/bin/node'
    ];
    $pleskPaths = @glob('/opt/plesk/node/*/bin/node');
    if ($pleskPaths) {
        rsort($pleskPaths);
        $candidates = array_merge($pleskPaths, $candidates);
    }
    foreach ($candidates as $p) {
        if (file_exists($p) && is_executable($p)) {
            return $p;
        }
    }
    return 'node';
}

/**
 * Helper to render error output.
 */
function renderEditorialExportError(string $cmd, array $output): void {
    $outputStr = implode("\n", $output);
    $tplPath = __DIR__ . '/../../templates/error_export_node.html';
    if (file_exists($tplPath)) {
        $tpl = file_get_contents($tplPath);
        $tpl = str_replace('{{debug_log}}', 'Export process terminated unexpectedly.', $tpl);
        $tpl = str_replace('{{cmd}}', htmlspecialchars($cmd), $tpl);
        $tpl = str_replace('{{output}}', htmlspecialchars($outputStr), $tpl);
        echo $tpl;
    } else {
        echo "<h3>Export Command Failed</h3>";
        echo "<pre>" . htmlspecialchars($cmd) . "\n\n" . htmlspecialchars($outputStr) . "</pre>";
    }
    exit;
}
