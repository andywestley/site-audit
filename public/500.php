<?php
/**
 * 500 Internal Server Error Page.
 *
 * Internal server error handler designed to remain robust and render 
 * even when core services (like the database) are unavailable.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
// 500 Error Page - Should be robust against system failures
http_response_code(500);

// We try to include the standard header, but if the 500 is caused by DB failure, 
// header.php (which connects to DB) will fail again.
// So we use a simplified self-contained layout if possible, or try-catch the include.

$errorDetails = '';
if (isset($GLOBALS['last_exception_message'])) {
    $errorDetails = $GLOBALS['last_exception_message'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Server Error</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { background-color: #f8f9fa; display: flex; align-items: center; min-height: 100vh; }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8 text-center">
                <div class="card shadow-sm border-danger">
                    <div class="card-header bg-danger text-white">
                        <h5 class="my-1"><i class="bi bi-exclamation-triangle-fill me-2"></i> Application Error</h5>
                    </div>
                    <div class="card-body py-5">
                        <h1 class="display-4 text-danger mb-3">500</h1>
                        <h2 class="h4 text-secondary mb-4">Internal Server Error</h2>
                        <p class="text-muted mb-4">
                            Something went wrong while processing your request. 
                            The error has been logged for our administrators.
                        </p>
                        
                        <?php if ($errorDetails && (getenv('APP_ENV') === 'dev' || isset($_GET['debug']))): ?>
                            <div class="alert alert-warning text-start overflow-auto" style="max-height: 200px;">
                                <strong>Debug Info:</strong><br>
                                <pre class="mb-0 small"><?= htmlspecialchars($errorDetails) ?></pre>
                            </div>
                        <?php endif; ?>

                        <div class="mt-4">
                            <a href="/" class="btn btn-primary">Return to Dashboard</a>
                            <button onclick="location.reload()" class="btn btn-outline-secondary ms-2">Try Again</button>
                        </div>
                    </div>
                    <div class="card-footer text-muted small">
                        Site Audit
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
