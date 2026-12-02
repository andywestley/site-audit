<?php
/**
 * @file export_download.php
 * @description Secure download endpoint for generated export reports and documents.
 * Automatically resolves output files, applies proper content disposition headers,
 * and provides on-demand fallback regeneration if a background file is missing.
 * 
 * @package Site Audit\API\Export
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\ExportRepository;
use App\ReportRepository;
use App\StatementDataBuilder;
use App\DeveloperBacklogDataBuilder;
use App\TemplateRenderer;

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();
    $pdo = $db->getPdo();
    $exportRepo = new ExportRepository($pdo);
    $reportRepo = new ReportRepository($db);

    $jobId = isset($_GET['job_id']) ? (int)$_GET['job_id'] : 0;
    $fileParam = isset($_GET['file']) ? basename((string)$_GET['file']) : '';

    $job = null;
    if ($jobId > 0) {
        $job = $exportRepo->getJob($jobId);
    } elseif (!empty($fileParam)) {
        $stmt = $pdo->prepare("SELECT * FROM export_jobs WHERE output_file LIKE ? ORDER BY id DESC LIMIT 1");
        $stmt->execute(['%' . $fileParam]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    $filePath = null;

    // 1. Locate physical file if job exists
    if ($job && !empty($job['output_file'])) {
        $cleanRel = ltrim(str_replace(['\\', '//'], '/', $job['output_file']), '/');
        $baseName = basename($cleanRel);

        $candidatePaths = [
            __DIR__ . '/../' . $cleanRel,
            __DIR__ . '/../exports/' . $baseName,
            __DIR__ . '/../../public/exports/' . $baseName,
            sys_get_temp_dir() . '/' . $baseName
        ];

        foreach ($candidatePaths as $candidate) {
            if (file_exists($candidate) && is_file($candidate)) {
                $filePath = $candidate;
                break;
            }
        }
    } elseif (!empty($fileParam)) {
        $directCandidates = [
            __DIR__ . '/../exports/' . $fileParam,
            __DIR__ . '/../../public/exports/' . $fileParam,
            sys_get_temp_dir() . '/' . $fileParam
        ];
        foreach ($directCandidates as $candidate) {
            if (file_exists($candidate) && is_file($candidate)) {
                $filePath = $candidate;
                break;
            }
        }
    }

    // 2. If physical file found on disk, stream it
    if ($filePath && file_exists($filePath)) {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $downloadName = basename($filePath);

        $mimeTypes = [
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'html' => 'text/html; charset=utf-8',
            'htm' => 'text/html; charset=utf-8',
            'md' => 'text/markdown; charset=utf-8',
            'csv' => 'text/csv; charset=utf-8',
            'json' => 'application/json; charset=utf-8'
        ];

        $mime = $mimeTypes[$ext] ?? 'application/octet-stream';

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($filePath));
        
        $disposition = (isset($_GET['inline']) && in_array($ext, ['html', 'pdf'])) ? 'inline' : 'attachment';
        header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName . '"');
        
        // Prevent caching of downloads
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');

        readfile($filePath);
        exit;
    }

    // 3. On-demand regeneration fallback if job exists but physical file is missing
    if ($job) {
        $siteId = (int)$job['site_id'];
        $format = strtolower((string)$job['format']);
        $jobType = strtolower((string)$job['job_type']);

        $site = $reportRepo->getSite($siteId);
        $siteNameSafe = preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($site['name'] ?? 'site'));

        if ($jobType === 'statement') {
            $builder = new StatementDataBuilder($db);
            $data = $builder->build($siteId);
            $renderer = new TemplateRenderer(__DIR__ . '/../../templates');

            if ($format === 'md') {
                $content = $renderer->render('statement.md', $data);
                $filename = "Accessibility-Statement-{$siteNameSafe}-" . date('Y-m-d') . ".md";
                header('Content-Type: text/markdown; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo $content;
                exit;
            }

            // HTML fallback
            $html = $renderer->render('statement.html', $data);
            if ($format === 'html') {
                header('Content-Type: text/html; charset=utf-8');
                echo $html;
                exit;
            }
        } elseif ($jobType === 'editorial') {
            $builder = new \App\EditorialReportDataBuilder($db);
            $data = $builder->build($siteId);
            $renderer = new TemplateRenderer(__DIR__ . '/../../templates');

            if ($format === 'md') {
                $dataMd = $builder->escapeForMarkdown($data);
                $content = $renderer->render('editorial_report.md', $dataMd);
                $filename = "Editorial-Report-{$siteNameSafe}-" . date('Y-m-d') . ".md";
                header('Content-Type: text/markdown; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo $content;
                exit;
            }

            if ($format === 'csv') {
                $filename = "Editorial-Report-{$siteNameSafe}-" . date('Y-m-d') . ".csv";
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo $builder->toCsv($data);
                exit;
            }

            // HTML fallback
            $dataHtml = $builder->escapeForHtml($data);
            $html = $renderer->render('editorial_report.html', $dataHtml);
            if ($format === 'html') {
                header('Content-Type: text/html; charset=utf-8');
                echo $html;
                exit;
            }
        }
    }

    // If still not found
    http_response_code(404);
    require_once __DIR__ . '/../404.php';
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    echo "<h1>Download Error</h1><p>" . htmlspecialchars($e->getMessage()) . "</p>";
    error_log("Export Download Error: " . $e->getMessage());
}
