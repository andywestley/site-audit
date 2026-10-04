<?php
/**
 * @file Auth.php
 * @description Handles user authentication, session management, and user account operations.
 * 
 * @package Site Audit\Auth
 * @author  Site Audit
 */

namespace App;

/**
 * Authentication Service
 */
class Auth {
    /** @var \PDO The database connection instance. */
    protected $pdo;

    /**
     * Auth constructor.
     * 
     * @param Database $db The database wrapper instance.
     */
    public function __construct(Database $db) {
        $this->pdo = $db->getPdo();
        if (session_status() === PHP_SESSION_NONE) {
            $sessionPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'site_audit_sessions';
            if (!is_dir($sessionPath)) {
                @mkdir($sessionPath, 0700, true);
            }
            if (is_writable($sessionPath)) {
                session_save_path($sessionPath);
            }
            
            // Prevent early garbage collection of server-side sessions and enforce secure cookie params
            $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
            ini_set('session.use_only_cookies', 1);
            ini_set('session.use_strict_mode', 1);
            ini_set('session.gc_maxlifetime', 86400 * 30);
            session_start();
        }
    }

    /**
     * Attempt to authenticate a user.
     * 
     * @param string $username The username to check.
     * @param string $password The plain-text password.
     * @param bool $remember Whether to extend the session via cookie.
     * @return bool True if authentication succeeded, false otherwise.
     */
    public function login(string $username, string $password, bool $remember = false): bool {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            // Prevent Session Fixation attacks
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];

            if ($remember) {
                // Extend cookie for 30 days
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

    /**
     * Log out the current user and destroy the session.
     * 
     * @return void
     */
    public function logout(): void {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Check if the application is running in Public Demo Mode.
     * 
     * @return bool
     */
    public function isPublicDemoMode(): bool {
        return (isset($_ENV['PUBLIC_DEMO_MODE']) && ($_ENV['PUBLIC_DEMO_MODE'] === 'true' || $_ENV['PUBLIC_DEMO_MODE'] === true || $_ENV['PUBLIC_DEMO_MODE'] === '1'))
            || (getenv('PUBLIC_DEMO_MODE') === 'true' || getenv('PUBLIC_DEMO_MODE') === '1');
    }

    /**
     * Check if the current visitor is an unauthenticated Guest in demo mode.
     * 
     * @return bool
     */
    public function isGuest(): bool {
        return !$this->isLoggedIn() && $this->isPublicDemoMode();
    }

    /**
     * Check if the current user has permission to perform write/mutation actions.
     * 
     * @return bool
     */
    public function canWrite(): bool {
        if ($this->isLoggedIn()) {
            return true;
        }
        if ($this->isPublicDemoMode()) {
            return false;
        }
        return false;
    }

    /**
     * Enforce write access, returning 403 for guests in demo mode or unauthenticated requests.
     * 
     * @return void
     */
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

    /**
     * Check if a user is currently logged in.
     * 
     * @return bool True if logged in.
     */
    public function isLoggedIn(): bool {
        return isset($_SESSION['user_id']);
    }

    /**
     * Enforce authentication, redirecting to login or returning 401 for API requests if not authenticated.
     * In Public Demo Mode, read-only GET requests are allowed for guests.
     * 
     * @return void
     */
    public function requireLogin(): void {
        // Global Bypass via Environment Variable (local dev only)
        if (getenv('DISABLE_LOGIN') === 'true' || (isset($_ENV['DISABLE_LOGIN']) && $_ENV['DISABLE_LOGIN'] === 'true')) {
            return;
        }

        // Public Demo Mode allows read-only guest browsing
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
            // Avoid redirect loops if somehow called on login.php or with weird paths
            if (strpos($returnUrl, '/login.php') !== false) {
                header('Location: /login.php');
            } else {
                header('Location: /login.php?return=' . urlencode($returnUrl));
            }
            exit;
        }
    }

    // Helper to create a user (for initial setup)
    /**
     * Create a new user account (primarily for setup/admin).
     * 
     * @param string $username
     * @param string $password
     * @return void
     */
    public function createUser(string $username, string $password): void {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
        try {
            $stmt->execute([$username, $hash]);
        } catch (\PDOException $e) {
            // Likely duplicate username
        }
    }

    /**
     * Update a user's password.
     * 
     * @param string $username
     * @param string $newPassword
     * @return bool Success status.
     */
    public function changePassword(string $username, string $newPassword): bool {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("UPDATE users SET password = ? WHERE username = ?");
        return $stmt->execute([$hash, $username]);
    }

    /**
     * Delete a user account.
     * 
     * @param string $username
     * @return bool Success status.
     */
    public function deleteUser(string $username): bool {
        // Prevent deleting self? Logic should be in UI controller
        $stmt = $this->pdo->prepare("DELETE FROM users WHERE username = ?");
        return $stmt->execute([$username]);
    }
}
