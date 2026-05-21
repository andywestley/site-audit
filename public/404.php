<?php
/**
 * 404 Not Found Page.
 *
 * Custom error page for missing resources. includes logic to detect 
 * missing image assets from background scans.
 * 
 * @package Site Audit\UI
 * @namespace Site Audit\UI
 * @author  Site Audit
 */
// Bypass auth for error pages to ensure they always render
define('SKIP_AUTH_CHECK', true); // Optional flag if header respects it, effectively handled by handling logic below
require_once __DIR__ . '/includes/init.php';

// Set 404 Header
http_response_code(404);

// Attempt to load header, fallback if it fails
try {
    // Manually start session/db if header normally does it, 
    // but for a 404 we might want to be lenient if DB is down.
    // However, header.php requires Auth. 
    // If we want a consistent look, we need Auth. 
    // But a 404 might happen to a guest? 
    // The current header enforces login. Let's keep it consistent: 
    // If not logged in, they get redirected to login anyway.
    require_once __DIR__ . '/includes/header.php'; 
} catch (Throwable $e) {
    // Fallback header if DB/Auth fails
    echo '<!DOCTYPE html><html lang="en"><head><title>404 Not Found</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light"><div class="container mt-5">';
}
?>
<?php
$uri = $_SERVER['REQUEST_URI'];
$isImage = false;
if (strpos($uri, '/data/screenshots/') !== false) {
    $isImage = true;
}

$title = $isImage ? 'Image Asset Missing' : 'Page Not Found - UPDATED';
$message = $isImage 
    ? 'The requested visual evidence could not be found. It may have been purged during storage maintenance or is currently being captured by a background scan.'
    : 'The page you are looking for might have been removed, had its name changed, or is temporarily unavailable.';
$icon = $isImage ? 'bi-image' : 'bi-signpost-split';
?>

<div class="row justify-content-center mt-5">
    <div class="col-md-6 text-center">
        <div class="display-1 text-muted mb-4"><i class="bi <?= $icon ?>"></i> <?= $isImage ? '404' : '404' ?></div>
        <h1 class="h2 mb-3"><?= $title ?></h1>
        <p class="lead text-muted mb-4"><?= $message ?></p>
        <div class="d-grid gap-2 d-sm-flex justify-content-center">
            <a href="/" class="btn btn-primary btn-lg px-4 gap-3">Go Home</a>
            <a href="javascript:history.back()" class="btn btn-outline-secondary btn-lg px-4">Go Back</a>
        </div>
    </div>
</div>

<?php 
try {
    require_once __DIR__ . '/includes/footer.php'; 
} catch (Throwable $e) {
    echo '</div></body></html>';
}
?>
