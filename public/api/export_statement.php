<?php
/**
 * @file export_statement.php
 * @description API endpoint for exporting GOV.UK/EAA compliant Accessibility Statements in HTML, Markdown, PDF, or Word.
 * Utilizes StatementDataBuilder for data aggregation and TemplateRenderer for presentation.
 * 
 * @package Site Audit\API\Export
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;
use App\ExportRepository;
use App\StatementDataBuilder;

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();
    $pdo = $db->getPdo();
    $repo = new ReportRepository($db);
    $exportRepo = new ExportRepository($pdo);

    $action = $_GET['action'] ?? 'run';
    $format = strtolower($_GET['format'] ?? 'html');
    $siteId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    if ($action === 'status') {
        $jobId = $_GET['job_id'] ?? null;
        if (!$jobId) {
            throw new Exception("Job ID required");
        }
        $job = $exportRepo->getJob($jobId);
        if (!$job) {
            throw new Exception("Job not found");
        }
        
        header('Content-Type: application/json');
        echo json_encode([
            'status' => $job['status'],
            'progress' => $job['progress'],
            'output_file' => $job['output_file'],
            'error_message' => $job['error_message'],
            'completed_at' => $job['completed_at']
        ]);
        exit;
    }

    if ($action === 'queue') {
        if (!$siteId) {
            throw new Exception("Site ID required");
        }
        $jobId = $exportRepo->createJob([
            'site_id' => $siteId,
            'engines' => ['statement'],
            'format' => $format,
            'job_type' => 'statement'
        ]);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'job_id' => $jobId]);
        exit;
    }

    if (!$siteId) {
        throw new Exception("Site ID required");
    }

    // 1. Build decoupled statement data
    $builder = new StatementDataBuilder($db);
    $data = $builder->build($siteId);

    // 2. Initialize template renderer
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');

    // 3. Handle export format
    if ($format === 'md' || $format === 'markdown') {
        $content = $renderer->render('statement.md', $data);
        $filename = 'accessibility-statement-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($data['site_name'])) . '-' . date('Y-m-d') . '.md';
        
        if (isset($_GET['download'])) {
            header('Content-Type: text/markdown; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
        } else {
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo $content;
        exit;
    }

    // HTML rendering for web view, PDF, or Word
    $htmlContent = $renderer->render('statement.html', $data);

    if ($format === 'pdf') {
        $nodePath = resolveNodePath($repo);
        $tempPdf = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.pdf';
        $tempHtml = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.html';
        file_put_contents($tempHtml, $htmlContent);
        
        $scriptPath = __DIR__ . '/../../worker/export_pdf.js';
        $fileUrl = 'file:///' . str_replace('\\', '/', $tempHtml);
        
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($fileUrl) . " " . escapeshellarg($tempPdf) . " 2>&1";
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempPdf)) {
            $filename = 'Accessibility-Statement-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($data['site_name'])) . '-' . date('Y-m-d') . '.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($tempPdf));
            readfile($tempPdf);
            @unlink($tempHtml);
            @unlink($tempPdf);
            exit;
        } else {
            renderExportError($renderer, $cmd, $output);
        }

    } elseif ($format === 'word' || $format === 'docx') {
        $nodePath = resolveNodePath($repo);
        $tempDocx = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.docx';
        $tempHtml = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.html';
        
        // Clean CSS widths and complex rules for html-to-docx parser
        $wordContent = preg_replace('/style="[^"]*width:[^"]*"/i', '', $htmlContent);
        file_put_contents($tempHtml, $wordContent);

        $scriptPath = __DIR__ . '/../../worker/export_word.js';
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($tempHtml) . " " . escapeshellarg($tempDocx) . " 2>&1";
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempDocx)) {
            $filename = 'Accessibility-Statement-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($data['site_name'])) . '-' . date('Y-m-d') . '.docx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($tempDocx));
            readfile($tempDocx);
            @unlink($tempHtml);
            @unlink($tempDocx);
            exit;
        } else {
            renderExportError($renderer, $cmd, $output);
        }

    } else {
        // Default HTML View
        header('Content-Type: text/html; charset=utf-8');
        echo $htmlContent;
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo "<h1>Statement Export Error</h1>";
    echo "<div style='background:#f8d7da;color:#721c24;padding:15px;border:1px solid #f5c6cb;border-radius:5px;'>";
    echo "<strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
    echo "<small>File: " . htmlspecialchars($e->getFile()) . " (Line " . $e->getLine() . ")</small>";
    echo "</div>";
    error_log("Statement Export Error: " . $e->getMessage());
}

/**
 * Helper to resolve Node binary path across Plesk / Linux / Windows environments.
 */
function resolveNodePath(ReportRepository $repo): string {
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
function renderExportError(TemplateRenderer $renderer, string $cmd, array $output): void {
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
