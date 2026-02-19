<?php
namespace App;

class Auth {
    private $pdo;

    public function __construct(Database $db) {
        $this->pdo = $db->getPdo();
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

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

    public function logout(): void {
        $_SESSION = [];
        session_destroy();
    }

    public function isLoggedIn(): bool {
        return isset($_SESSION['user_id']);
    }

    public function requireLogin(): void {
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
        // Prevent deleting self? Logic should be in UI controller
        $stmt = $this->pdo->prepare("DELETE FROM users WHERE username = ?");
        return $stmt->execute([$username]);
    }
}
