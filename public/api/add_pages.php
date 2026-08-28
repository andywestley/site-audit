<?php
/**
 * @file add_pages.php
 * @description API endpoint for manually adding pages to a site's catalog and immediately queueing them for audit.
 * 
 * @package Site Audit\API\Queue
 * @author  Site Audit
 */

header('Content-Type: application/json');
ini_set('display_errors', 0); 
error_reporting(E_ALL); 
ini_set('error_log', __DIR__ . '/../../logs/php_errors.log');

// Register Shutdown Handler
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_CORE_ERROR || $error['type'] === E_COMPILE_ERROR)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}"]);
        exit;
    }
});

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../includes/env_loader.php';
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\ReportRepository;
use App\PageRepository;

try {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $siteId = $data['site_id'] ?? null;
    if (!$siteId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Site ID is required.']);
        exit;
    }

    $rawUrls = $data['urls'] ?? '';
    $urlList = [];

    if (is_array($rawUrls)) {
        $urlList = $rawUrls;
    } elseif (is_string($rawUrls)) {
        // Split by newlines, carriage returns, or commas
        $lines = preg_split('/[\r\n,]+/', $rawUrls);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '') {
                $urlList[] = $line;
            }
        }
    }

    if (empty($urlList)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Please provide at least one URL or relative path.']);
        exit;
    }

    $queueNow = isset($data['queue_now']) ? filter_var($data['queue_now'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : true;
    if ($queueNow === null) {
        $queueNow = true;
    }

    $priority = isset($data['priority']) ? (int)$data['priority'] : 10;

    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $pageRepo = new PageRepository($db);
    $reportRepo = new ReportRepository($db);

    $site = $reportRepo->getSite((int)$siteId);
    if (!$site) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Site not found.']);
        exit;
    }

    if (isset($site['enabled']) && !$site['enabled']) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Site is currently disabled. Enable it in Settings to scan.']);
        exit;
    }

    $result = $pageRepo->addManualPages((int)$siteId, $urlList, $queueNow, $priority);

    if (!$result['success']) {
        http_response_code(400);
        echo json_encode($result);
        exit;
    }

    $msgParts = [];
    if ($result['added'] > 0) {
        $msgParts[] = "{$result['added']} new page(s) added";
    }
    if ($result['updated'] > 0) {
        $msgParts[] = "{$result['updated']} existing page(s) updated";
    }
    if ($queueNow && $result['total'] > 0) {
        $msgParts[] = "queued for high-priority scanning";
    }

    $message = !empty($msgParts) ? implode(' and ', $msgParts) . '.' : 'No pages were processed.';

    echo json_encode([
        'success' => true,
        'message' => $message,
        'added' => $result['added'],
        'updated' => $result['updated'],
        'total' => $result['total'],
        'invalid' => $result['invalid'],
        'pages' => $result['pages']
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
