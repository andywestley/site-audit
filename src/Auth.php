<?php
namespace App;

/**
 * Authentication and Session Management Service.
 * 
 * Handles user login, session lifecycle, credential verification,
 * and route-level authorization enforcement.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */
class Auth {
    private \PDO $pdo;

    /**
     * Auth constructor.
     * 
     * @param \PDO|\App\Database $dbOrPdo Database wrapper or PDO instance.
     */
    public function __construct(\PDO|\App\Database $dbOrPdo) {
        if ($dbOrPdo instanceof \App\Database) {
            $this->pdo = $dbOrPdo->getPdo();
        } else {
            $this->pdo = $dbOrPdo;
        }
        $this->startSession();
    }

    private function startSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.use_only_cookies', 1);
            ini_set('session.use_strict_mode', 1);
            ini_set('session.gc_maxlifetime', 86400 * 30);
            session_start();
        }
    }

    public function login(string $username, string $password, bool $remember = false): bool {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];

            if ($remember) {
                $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
                setcookie(
                    session_name(),
                    session_id(),
                    [
                        'expires' => time() + (86400 * 30),
                        'path' => '/',
                        'domain' => '',
                        'secure' => $isSecure,
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]
                );
            }

            return true;
        }

        return false;
    }

    public function logout(): void {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function isPublicDemoMode(): bool {
        return (isset($_ENV['PUBLIC_DEMO_MODE']) && ($_ENV['PUBLIC_DEMO_MODE'] === 'true' || $_ENV['PUBLIC_DEMO_MODE'] === true || $_ENV['PUBLIC_DEMO_MODE'] === '1'))
            || (getenv('PUBLIC_DEMO_MODE') === 'true' || getenv('PUBLIC_DEMO_MODE') === '1');
    }

    public function isGuest(): bool {
        return !$this->isLoggedIn() && $this->isPublicDemoMode();
    }

    public function canWrite(): bool {
        if ($this->isLoggedIn()) {
            return true;
        }
        if ($this->isPublicDemoMode()) {
            return false;
        }
        return false;
    }

    public function requireWriteAccess(): void {
        if (!$this->canWrite()) {
            $isApiOrJson = (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
                || (isset($_SERVER['REQUEST_URI']) && str_contains($_SERVER['REQUEST_URI'], '/api/'));

            if ($isApiOrJson) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'error' => 'Forbidden: Write operations, scans, and administration actions are disabled on the public demo instance.'
                ]);
                exit;
            }

            http_response_code(403);
            die("<!DOCTYPE html><html><head><title>403 Forbidden</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='bg-light p-5'><div class='container py-5 text-center'><div class='card shadow-sm p-4 mx-auto' style='max-width: 500px;'><h2 class='text-danger fw-bold'>403 Forbidden</h2><p class='text-muted my-3'>Modifying actions, scanning triggers, and system configuration are disabled in the public demo instance.</p><a href='/' class='btn btn-primary rounded-pill'>Return to Dashboard</a></div></div></body></html>");
        }
    }

    public function isLoggedIn(): bool {
        return isset($_SESSION['user_id']);
    }

    /**
     * Determine if the given URI / path is an administrative or management route.
     * 
     * @param string|null $path Specific path to check, or defaults to current REQUEST_URI.
     * @return bool
     */
    public function isAdminRoute(?string $path = null): bool {
        if ($path === null) {
            $uri = $_SERVER['REQUEST_URI'] ?? '';
            $path = parse_url($uri, PHP_URL_PATH) ?? '';
        }

        $adminPrefixes = [
            '/admin',
            '/monitor',
            '/admin_logs.php',
            '/cleanup_duplicates.php',
            '/migrate.php',
            '/add_site.php',
            '/api/system_',
            '/api/worker_',
            '/api/debug_',
            '/api/storage.php',
            '/api/server_check.php',
            '/api/test_node.php',
            '/api/test_auth.php',
            '/api/schedules.php',
            '/api/update_schedule.php',
            '/api/jobs_manage.php',
            '/api/queue_manage.php',
            '/api/system_cleanup.php',
            '/api/system_worker_kill.php'
        ];

        foreach ($adminPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        // Check for site settings route (e.g. /site/123/settings.php)
        if (preg_match('#^/site/\d+/settings\.php#', $path)) {
            return true;
        }

        return false;
    }

    /**
     * Require an authenticated administrator.
     * Even in Public Demo Mode, this requires a logged-in user and redirects unauthenticated visitors to login.
     * 
     * @return void
     */
    public function requireAdmin(): void {
        if (getenv('DISABLE_LOGIN') === 'true' || (isset($_ENV['DISABLE_LOGIN']) && $_ENV['DISABLE_LOGIN'] === 'true')) {
            return;
        }

        if (!$this->isLoggedIn()) {
            $isApiOrJson = (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
                || (isset($_SERVER['REQUEST_URI']) && str_contains($_SERVER['REQUEST_URI'], '/api/'));

            if ($isApiOrJson) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Unauthorized: Administrator authentication required.']);
                exit;
            }

            $returnUrl = $_SERVER['REQUEST_URI'] ?? '/admin/index.php';
            if (strpos($returnUrl, '/login.php') !== false) {
                header('Location: /login.php');
            } else {
                header('Location: /login.php?return=' . urlencode($returnUrl));
            }
            exit;
        }
    }

    /**
     * Enforce authentication.
     * In Public Demo Mode:
     * - Administrative routes always require a logged-in administrator (redirecting to /login.php).
     * - Public demonstration pages allow read-only GET requests for guests.
     * - Modifying requests (POST, PUT, DELETE, PATCH) on demo pages are blocked.
     * 
     * @return void
     */
    public function requireLogin(): void {
        if (getenv('DISABLE_LOGIN') === 'true' || (isset($_ENV['DISABLE_LOGIN']) && $_ENV['DISABLE_LOGIN'] === 'true')) {
            return;
        }

        // Administrative routes always strictly require genuine login
        if ($this->isAdminRoute()) {
            $this->requireAdmin();
            return;
        }

        // Public Demo Mode allows read-only guest browsing of non-admin pages
        if ($this->isPublicDemoMode()) {
            $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
            if (in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'])) {
                $this->requireWriteAccess();
            }
            return;
        }

        if (!$this->isLoggedIn()) {
            $isApiOrJson = (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
                || (isset($_SERVER['REQUEST_URI']) && str_contains($_SERVER['REQUEST_URI'], '/api/'));

            if ($isApiOrJson) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Unauthorized: Authentication required.']);
                exit;
            }

            $returnUrl = $_SERVER['REQUEST_URI'] ?? '/';
            if (strpos($returnUrl, '/login.php') !== false) {
                header('Location: /login.php');
            } else {
                header('Location: /login.php?return=' . urlencode($returnUrl));
            }
            exit;
        }
    }

    public function createUser(string $username, string $password): void {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
        try {
            $stmt->execute([$username, $hash]);
        } catch (\PDOException $e) {
            // Likely duplicate username
        }
    }

    public function changePassword(string $username, string $newPassword): bool {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("UPDATE users SET password = ? WHERE username = ?");
        return $stmt->execute([$hash, $username]);
    }

    public function deleteUser(string $username): bool {
        $stmt = $this->pdo->prepare("DELETE FROM users WHERE username = ?");
        return $stmt->execute([$username]);
    }
}
