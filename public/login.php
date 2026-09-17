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
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if ($auth->login($username, $password, $remember)) {
        $return = $_GET['return'] ?? '/';
        // Sanitize redirect to ensure it's local
        if (strpos($return, '/') !== 0) $return = '/';
        header("Location: $return");
        exit;
    } else {
        $error = "Invalid username or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Site Audit</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
            max-width: 400px;
            width: 100%;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .form-control:focus, .form-check-input:focus, .btn:focus {
            outline: 2px solid #0a58ca !important;
            outline-offset: 2px !important;
            box-shadow: 0 0 0 0.25rem rgba(10, 88, 202, 0.25) !important;
        }
    </style>
</head>
<body>

    <main class="login-card card bg-white">
        <div class="text-center mb-4">
            <h1 class="h3">Site Audit</h1>
            <p class="text-muted">Please sign in to continue</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert" aria-live="polite"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" action="/login.php">
            <div class="mb-3">
                <label for="username" class="form-label">Username</label>
                <input type="text" class="form-control" id="username" name="username" autocomplete="username" required>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
            </div>
            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                <label class="form-check-label" for="remember">Stay logged in</label>
            </div>
            <div class="d-grid">
                <button type="submit" class="btn btn-primary">Sign In</button>
            </div>
        </form>

        <nav aria-label="Help and Support" class="text-center mt-3 pt-3 border-top">
            <a href="https://github.com/andywestley/site-audit#readme" target="_blank" rel="noopener noreferrer" class="text-decoration-none small text-secondary">Documentation & Help Support</a>
        </nav>
    </main>

</body>
</html>
