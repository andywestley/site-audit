<?php
/**
 * @file sync_sitemap.php
 * @description API endpoint to synchronously discover, parse, and synchronize sitemap page inventory.
 * 
 * @package Site Audit\API
 * @author  Site Audit
 */

header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\SitemapSyncService;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$siteId = (int)($input['site_id'] ?? 0);
$customSitemapUrl = !empty($input['sitemap_url']) ? trim($input['sitemap_url']) : null;

if ($siteId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Valid site_id is required.']);
    exit;
}

try {
    $syncService = new SitemapSyncService($db);
    $result = $syncService->sync($siteId, $customSitemapUrl);

    if (!$result['success']) {
        http_response_code(400);
    }
    echo json_encode($result);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
