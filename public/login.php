<?php
/**
 * User Login and Authentication.
 *
 * Handles session creation, "Remember Me" functionality, and redirection 
 * after successful login. Part of the core security layer.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
require_once __DIR__ . '/includes/init.php';

$auth = getAuth();

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if ($auth->login($username, $password, $remember)) {
        $return = $_GET['return'] ?? '/';
        // Sanitize redirect to ensure it's a valid local relative URL
        if (strpos($return, '/') !== 0 || strpos($return, '//') === 0) {
            $return = '/';
        }
        header("Location: $return");
        exit;
    } else {
        $error = "Invalid username or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Site Audit</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/app.css">
    <style>
        body {
            background-color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
        }
        .login-card {
            max-width: 420px;
            width: 100%;
            padding: 2.25rem;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
            border: 1px solid rgba(0,0,0,0.08);
        }
    </style>
    <?php include_once __DIR__ . '/includes/analytics_head.php'; ?>
</head>
<body>
<?php include_once __DIR__ . '/includes/analytics_body.php'; ?>

    <main class="login-card card bg-white">
        <div class="text-center mb-4">
            <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-circle mb-3" style="width: 48px; height: 48px;">
                <i class="bi bi-shield-lock-fill fs-4"></i>
            </div>
            <h1 class="h4 fw-bold mb-1">Site Audit</h1>
            <p class="text-muted small mb-0">Sign in to manage sites, settings &amp; worker queues</p>
        </div>

        <?php if ($auth->isPublicDemoMode()): ?>
            <div class="alert alert-warning py-2 px-3 small d-flex align-items-center gap-2 mb-3">
                <i class="bi bi-info-circle-fill flex-shrink-0"></i>
                <div>
                    <strong>Public Demo Mode</strong> is active. Administrator authentication is required to access configuration and management tools.
                </div>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2 px-3 small" role="alert" aria-live="polite">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="/login.php<?= !empty($_GET['return']) ? '?return=' . urlencode($_GET['return']) : '' ?>">
            <div class="mb-3">
                <label for="username" class="form-label small fw-semibold">Username</label>
                <input type="text" class="form-control" id="username" name="username" autocomplete="username" required autofocus>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label small fw-semibold">Password</label>
                <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
            </div>
            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                <label class="form-check-label small text-secondary" for="remember">Stay signed in for 30 days</label>
            </div>
            <div class="d-grid mb-3">
                <button type="submit" class="btn btn-primary fw-semibold">Sign In</button>
            </div>
        </form>

        <?php if ($auth->isPublicDemoMode()): ?>
            <div class="text-center">
                <a href="/" class="small text-decoration-none text-secondary">
                    &larr; Return to Public Demo
                </a>
            </div>
        <?php endif; ?>

        <nav aria-label="Help and Support" class="text-center mt-3 pt-3 border-top">
            <a href="https://site-audit-docs.andrewwestley.co.uk/" target="_blank" rel="noopener noreferrer" class="text-decoration-none small text-secondary">
                Documentation &amp; User Guide <i class="bi bi-box-arrow-up-right small"></i>
            </a>
        </nav>
    </main>

</body>
</html>
