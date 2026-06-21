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
            
            // Prevent early garbage collection of server-side sessions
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
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];

            if ($remember) {
                // Extend cookie for 30 days
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    session_id(),
                    time() + (86400 * 30),
                    $params["path"],
                    $params["domain"],
                    $params["secure"],
                    $params["httponly"]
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
        session_destroy();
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
     * Enforce authentication, redirecting to login if not authenticated.
     * Supports a debug bypass via User-Agent.
     * 
     * @return void
     */
    public function requireLogin(): void {
        // Global Bypass via Environment Variable
        if (getenv('DISABLE_LOGIN') === 'true' || (isset($_ENV['DISABLE_LOGIN']) && $_ENV['DISABLE_LOGIN'] === 'true')) {
            return;
        }

        // Temporary Debug Bypass
        if (isset($_SERVER['HTTP_USER_AGENT']) && $_SERVER['HTTP_USER_AGENT'] === 'Antigravity-Debug-Agent') {
            return; 
        }

        if (!$this->isLoggedIn()) {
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
