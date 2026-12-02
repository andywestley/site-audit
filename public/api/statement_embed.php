<?php
/**
 * @file statement_embed.php
 * @description Public, token-authenticated endpoint serving clean Accessibility Statement HTML/JSON fragments
 * for external WordPress, bespoke PHP/Bootstrap, and static sites.
 *
 * @package Site Audit\API\Export
 */
require_once __DIR__ . '/../includes/init.php';

use App\ReportRepository;
use App\StatementPublishService;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, If-None-Match');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $db = getDatabase();
    $repo = new ReportRepository($db);

    $siteId = isset($_GET['site_id']) ? (int)$_GET['site_id'] : (int)($_GET['id'] ?? 0);
    $token = trim((string)($_GET['token'] ?? ''));
    $format = strtolower(trim((string)($_GET['format'] ?? 'html')));
    $includeH1 = !empty($_GET['include_h1']) && $_GET['include_h1'] !== '0';
    $includeToc = !isset($_GET['include_toc']) || $_GET['include_toc'] !== '0';

    if ($siteId <= 0 || $token === '') {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Missing site_id or token.']);
        exit;
    }

    $site = $repo->getSite($siteId);
    if (!$site || empty($site['statement_embed_enabled']) || empty($site['statement_embed_token'])) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Public statement embedding is not enabled for this site.']);
        exit;
    }

    if (!hash_equals((string)$site['statement_embed_token'], $token)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Invalid embed token.']);
        exit;
    }

    $service = new StatementPublishService($db);
    $result = $service->renderFragment($siteId, [
        'include_h1'  => $includeH1,
        'include_toc' => $includeToc,
    ]);

    $etag = '"' . $result['hash'] . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=3600, stale-while-revalidate=86400');

    if (isset($_SERVER['HTTP_NONE_MATCH']) && trim((string)$_SERVER['HTTP_NONE_MATCH']) === $etag) {
        http_response_code(304);
        exit;
    }
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
        http_response_code(304);
        exit;
    }

    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo $result['html'];
    }
} catch (\Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Unable to render accessibility statement.']);
}
