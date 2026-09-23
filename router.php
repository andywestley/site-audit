<?php
/**
 * PHP Development Server Router
 * 
 * Emulates .htaccess rewrite rules for the built-in PHP server.
 * Run with: php -S localhost:8080 -t public router.php
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/public' . $uri;

// 1. Serve static files if they exist
if (file_exists($file) && !is_dir($file)) {
    return false; // Let the built-in server handle it
}

// 2. Emulate .htaccess rules
// Handle root
if ($uri === '/' || $uri === '') {
    require __DIR__ . '/public/index.php';
    exit;
}

// Matches /site/123/pages/ -> site/pages.php?id=123 (Check if it's a file or index in dir)
if (preg_match('#^/site/([0-9]+)/(issues|pages|journeys|heuristics|insights|static|metadata|content|export_wizard|neurodivergence)/?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    $target = $matches[2];
    
    // Check for file in site/ (e.g., export_wizard.php)
    if (file_exists(__DIR__ . '/public/site/' . $target . '.php')) {
        require __DIR__ . '/public/site/' . $target . '.php';
    } 
    // Check for index.php in site/target/ (e.g., site/pages/index.php)
    elseif (file_exists(__DIR__ . '/public/site/' . $target . '/index.php')) {
        require __DIR__ . '/public/site/' . $target . '/index.php';
    }
    // Fallback to views if it's a known view (heuristic, etc mapping to views/site_X.php potentially)
    else {
        require __DIR__ . '/public/site/index.php'; // Usually site/index.php acts as a controller
    }
    exit;
}

// Handle other top-level files in public
$topLevelFiles = ['login.php', 'logout.php', 'migrate.php', 'add_site.php', 'scan.php'];
foreach ($topLevelFiles as $tlf) {
    if ($uri === '/' . $tlf) {
        require __DIR__ . '/public/' . $tlf;
        exit;
    }
}

// Matches /site/123/pages/page/2/ -> site/pages/index.php?id=123&page=$3
if (preg_match('#^/site/([0-9]+)/(issues|pages|journeys|heuristics|insights|static|metadata|content|neurodivergence)/page/([0-9]+)/?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    $_GET['page'] = $matches[3];
    require __DIR__ . '/public/site/' . $matches[2] . '/index.php';
    exit;
}
// Existing details logic...
// /site/[SID]/pages/[PID]/issue/[CODE]/
if (preg_match('#^/site/([0-9]+)/pages/([0-9]+)/issue/([^/]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['site_id'] = $matches[1];
    $_GET['page_id'] = $matches[2];
    $_GET['code'] = $matches[3];
    require __DIR__ . '/public/site/pages/issue_details.php';
    exit;
}

// /site/[SID]/pages/[PID]/
if (preg_match('#^/site/([0-9]+)/pages/([0-9]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['site_id'] = $matches[1];
    $_GET['page_id'] = $matches[2];
    require __DIR__ . '/public/site/pages/details.php';
    exit;
}

// /site/[SID]/insights/[PID]/
if (preg_match('#^/site/([0-9]+)/insights/([0-9]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['site_id'] = $matches[1];
    $_GET['page_id'] = $matches[2];
    require __DIR__ . '/public/site/insights/details.php';
    exit;
}

// /site/[SID]/journeys/[JID]/
if (preg_match('#^/site/([0-9]+)/journeys/([0-9]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['site_id'] = $matches[1];
    $_GET['journey_id'] = $matches[2];
    require __DIR__ . '/public/site/journeys/details.php';
    exit;
}

// /site/[SID]/journeys/[JID]/step/[STEP]/issue/[CODE]/
if (preg_match('#^/site/([0-9]+)/journeys/([0-9]+)/step/([0-9]+)/issue/([^/]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    $_GET['journey_id'] = $matches[2];
    $_GET['step'] = $matches[3];
    $_GET['code'] = $matches[4];
    require __DIR__ . '/public/site/journeys/occurrence.php';
    exit;
}

// /site/[SID]/journeys/[JID]/step/[STEP]/
if (preg_match('#^/site/([0-9]+)/journeys/([0-9]+)/step/([0-9]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['site_id'] = $matches[1];
    $_GET['journey_id'] = $matches[2];
    $_GET['step'] = $matches[3];
    require __DIR__ . '/public/site/journeys/step.php';
    exit;
}

// /site/[SID]/values/[VAL]/[PID]/
if (preg_match('#^/site/([0-9]+)/values/([^/]+)/([0-9]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    $_GET['v'] = $matches[2];
    $_GET['page_id'] = $matches[3];
    require __DIR__ . '/public/site/values/occurrence.php';
    exit;
}

// /site/[SID]/values/[VAL]/
if (preg_match('#^/site/([0-9]+)/values/([^/]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    $_GET['v'] = $matches[2];
    require __DIR__ . '/public/site/values/value.php';
    exit;
}

// /site/[SID]/[LENS]/[CODE]/[PID]/
if (preg_match('#^/site/([0-9]+)/(issues|heuristics|insights|metadata|content|static|neurodivergence|coga)/([^/]+)/([0-9]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    $_GET['code'] = $matches[3];
    $_GET['page_id'] = $matches[4];
    
    // Choose occurrence handler
    $lens = $matches[2];
    $_GET['lens'] = $lens;
    if (file_exists(__DIR__ . '/public/site/' . $lens . '/occurrence.php')) {
        require __DIR__ . '/public/site/' . $lens . '/occurrence.php';
    } else {
        require __DIR__ . '/public/site/issues/occurrence.php';
    }
    exit;
}

// /site/[SID]/issues/[CODE]/ etc
if (preg_match('#^/site/([0-9]+)/(issues)/([^/]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['site_id'] = $matches[1];
    $_GET['code'] = $matches[3];
    require __DIR__ . '/public/site/' . $matches[2] . '/details.php';
    exit;
}

// Specialized lenses mapping to issues/details.php
if (preg_match('#^/site/([0-9]+)/(insights|metadata|content|static|heuristics|neurodivergence)/([^/]+)/(index\.php)?$#', $uri, $matches)) {
    $_GET['site_id'] = $matches[1];
    $_GET['code'] = $matches[3];
    $_GET['lens'] = $matches[2];
    require __DIR__ . '/public/site/issues/details.php';
    exit;
}

// Monitor Job Details
if (preg_match('#^/monitor/job/([0-9]+)/?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    require __DIR__ . '/public/monitor/job/index.php';
    exit;
}

// Admin / Monitor
if (str_starts_with($uri, '/monitor')) {
    if ($uri === '/monitor' || $uri === '/monitor/') {
        require __DIR__ . '/public/monitor/index.php';
    } else {
        // Handle sub-resources if any
        return false;
    }
    exit;
}
if (str_starts_with($uri, '/admin')) {
    if ($uri === '/admin' || $uri === '/admin/') {
        require __DIR__ . '/public/admin/index.php';
    } else {
        return false;
    }
    exit;
}

// Site Overview: /site/[ID]/
if (preg_match('#^/site/([0-9]+)/?$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    require __DIR__ . '/public/site/index.php';
    exit;
}

// Legacy Support / General Site PHP files
if (preg_match('#^/site/([0-9]+)/([a-z0-9_-]+)\.php$#', $uri, $matches)) {
    $_GET['id'] = $matches[1];
    require __DIR__ . '/public/site/' . $matches[2] . '.php';
    exit;
}

// 3. Fallback to 404
http_response_code(404);
require __DIR__ . '/public/404.php';
exit;
