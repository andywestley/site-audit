<?php
/**
 * 404 Not Found Page.
 *
 * Custom error page for missing resources, invalid identifiers, and unresolvable site/page entities.
 * 
 * @package Site Audit\UI
 * @namespace Site Audit\UI
 * @author  Site Audit
 */

if (!defined('SKIP_AUTH_CHECK')) {
    define('SKIP_AUTH_CHECK', true);
}
require_once __DIR__ . '/includes/init.php';

// Ensure 404 status code
http_response_code(404);

$uri = $_SERVER['REQUEST_URI'] ?? '';
$isImage = str_contains($uri, '/data/screenshots/');

$errorTitle = $customTitle ?? ($isImage ? 'Image Asset Missing' : 'Page Not Found');
$errorMessage = $customMessage ?? ($isImage 
    ? 'The requested visual evidence could not be found. It may have been purged during storage maintenance or is currently being captured by a background scan.'
    : 'The page, site, or resource you are looking for might have been removed, had its identifier changed, or is temporarily unavailable.');
$errorIcon = $customIcon ?? ($isImage ? 'bi-image' : 'bi-signpost-split');

$pageTitle = $errorTitle;

// Attempt standard header
try {
    require_once __DIR__ . '/includes/header.php'; 
} catch (Throwable $e) {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . htmlspecialchars($errorTitle) . '</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css"></head><body class="bg-light"><div class="container mt-5">';
}
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-md-9 text-center">
            <div class="card shadow-sm border-0 rounded-4 p-4 p-md-5 bg-white">
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-danger-subtle text-danger rounded-circle" style="width: 96px; height: 96px;">
                        <i class="bi <?= htmlspecialchars($errorIcon) ?>" style="font-size: 3rem;"></i>
                    </div>
                </div>

                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill fw-semibold mb-3 align-self-center text-uppercase" style="font-size: 0.78rem; letter-spacing: 0.05em;">
                    <i class="bi bi-exclamation-octagon-fill me-1"></i> HTTP 404 — Not Found
                </span>

                <h1 class="h2 fw-bold text-dark mb-3"><?= htmlspecialchars($errorTitle) ?></h1>
                
                <p class="text-secondary fs-6 mb-4 lead" style="max-width: 520px; margin: 0 auto;">
                    <?= htmlspecialchars($errorMessage) ?>
                </p>

                <?php if (!empty($uri)): ?>
                    <div class="bg-body-tertiary p-2 rounded-3 border mb-4 font-monospace text-muted small text-break">
                        <span class="text-secondary fw-semibold">Requested URI:</span> <?= htmlspecialchars($uri) ?>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap justify-content-center gap-2 pt-2">
                    <a href="/" class="btn btn-primary px-4 py-2 rounded-pill fw-semibold shadow-sm">
                        <i class="bi bi-house-door-fill me-1"></i> Return to Dashboard
                    </a>
                    <a href="javascript:history.back()" class="btn btn-outline-secondary px-4 py-2 rounded-pill fw-semibold">
                        <i class="bi bi-arrow-left me-1"></i> Go Back
                    </a>
                </div>
            </div>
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
