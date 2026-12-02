<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Auth;

class AuthTest extends TestCase {
    private \PDO $pdo;
    private Auth $auth;

    protected function setUp(): void {
        parent::setUp();
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE,
            password TEXT
        )");

        $this->auth = new Auth($this->pdo);
    }

    public function testUserCreationAndLogin(): void {
        $this->auth->createUser('admin', 'Secret123!');
        $this->assertTrue($this->auth->login('admin', 'Secret123!'));
        $this->assertTrue($this->auth->isLoggedIn());
        $this->assertTrue($this->auth->canWrite());

        $this->auth->logout();
        $this->assertFalse($this->auth->isLoggedIn());
    }

    public function testIsAdminRouteDetection(): void {
        $this->assertTrue($this->auth->isAdminRoute('/admin/index.php'));
        $this->assertTrue($this->auth->isAdminRoute('/admin/remediation/edit.php'));
        $this->assertTrue($this->auth->isAdminRoute('/admin_logs.php'));
        $this->assertTrue($this->auth->isAdminRoute('/cleanup_duplicates.php'));
        $this->assertTrue($this->auth->isAdminRoute('/migrate.php'));
        $this->assertTrue($this->auth->isAdminRoute('/add_site.php'));
        $this->assertTrue($this->auth->isAdminRoute('/monitor/index.php'));
        $this->assertTrue($this->auth->isAdminRoute('/monitor/exports.php'));
        $this->assertTrue($this->auth->isAdminRoute('/site/5/settings.php'));
        $this->assertTrue($this->auth->isAdminRoute('/api/system_cleanup.php'));
        $this->assertTrue($this->auth->isAdminRoute('/api/worker_spawn.php'));

        // Public Demo routes
        $this->assertFalse($this->auth->isAdminRoute('/'));
        $this->assertFalse($this->auth->isAdminRoute('/index.php'));
        $this->assertFalse($this->auth->isAdminRoute('/site/5/'));
        $this->assertFalse($this->auth->isAdminRoute('/site/5/static/'));
        $this->assertFalse($this->auth->isAdminRoute('/site/5/issues/'));
        $this->assertFalse($this->auth->isAdminRoute('/site/5/export_wizard.php'));
        $this->assertFalse($this->auth->isAdminRoute('/inspect_in_context.php'));
    }

    public function testPublicDemoModeBehavior(): void {
        $_ENV['PUBLIC_DEMO_MODE'] = 'true';
        $this->assertTrue($this->auth->isPublicDemoMode());
        $this->assertTrue($this->auth->isGuest());
        $this->assertFalse($this->auth->canWrite());

        unset($_ENV['PUBLIC_DEMO_MODE']);
    }

    public function testInstantiateWithDatabaseWrapper(): void {
        $db = new \App\Database(':memory:', $this->pdo);
        $authFromDb = new Auth($db);
        $this->assertFalse($authFromDb->isLoggedIn());
    }
}
