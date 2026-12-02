<?php
/**
 * @file site_pages_render.php
 * @description AJAX endpoint for rendering the site pages table dynamically with new filters or sorting.
 * 
 * @package Site Audit\UI\Partials
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ReportRepository;

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();
    $repo = new ReportRepository($db);

    $site_id = $_GET['id'] ?? null;
    if (!$site_id) throw new Exception("ID required");

    $site = $repo->getSite($site_id);
    if (!$site) throw new Exception("Site not found");

    $view = $_GET['view'] ?? 'pages';
    $filter = $_GET['filter'] ?? 'scannable';
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
    $currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $sort = $_GET['sort'] ?? 'url';
    $dir = $_GET['dir'] ?? 'ASC';
    $search = $_GET['search'] ?? null;
    $offset = ($currentPage - 1) * $limit;

    $pages = $repo->getSitePages($site_id, $filter, $limit, $offset, $sort, $dir, $search, false);
    $totalFilteredPages = $repo->getSitePageCount($site_id, $filter, $search, false);
    $activeCount = $repo->getSitePageCount($site_id, 'scannable', null, false);
    $discoveredCount = $repo->getSitePageCount($site_id, 'discovered', null, false);
    $totalPagesCount = ceil($totalFilteredPages / $limit);

    $isAjax = true;
    
    // Include the view file. 
    // Note: site_pages.php uses $site_id, $pages, etc.
    include __DIR__ . '/../views/site_pages.php';

} catch (Throwable $e) {
    http_response_code(500);
    echo "<div class='alert alert-danger'>Error rendering table: " . htmlspecialchars($e->getMessage()) . "</div>";
}
