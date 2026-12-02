<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\SitemapSyncService;

class SitemapSyncServiceTest extends TestCase {
    private \PDO $pdo;
    private Database $db;

    protected function setUp(): void {
        parent::setUp();
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec("CREATE TABLE settings (`key` TEXT PRIMARY KEY, value TEXT)");
        $this->pdo->exec("CREATE TABLE sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            base_url TEXT NOT NULL,
            sitemap_url TEXT,
            excluded_extensions TEXT,
            crawler_headers TEXT,
            auth_username TEXT,
            auth_password TEXT,
            auth_type TEXT DEFAULT 'none',
            discovery_mode TEXT DEFAULT 'sitemap'
        )");
        $this->pdo->exec("CREATE TABLE pages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            url TEXT NOT NULL,
            status TEXT DEFAULT 'new',
            priority INTEGER DEFAULT 0,
            force_passive INTEGER DEFAULT 0,
            UNIQUE(site_id, url)
        )");

        $this->db = $this->createMock(Database::class);
        $this->db->method('getPdo')->willReturn($this->pdo);
    }

    public function testSiteNotFound(): void {
        $service = new SitemapSyncService($this->db);
        $result = $service->sync(999);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('not found', $result['error']);
    }

    public function testFallbackToBaseUrlWhenNoSitemapFound(): void {
        $this->pdo->exec("INSERT INTO sites (id, name, base_url, discovery_mode) VALUES (1, 'Test Site', 'https://non-existent-site-12345.local', 'sitemap')");

        $service = new SitemapSyncService($this->db);
        $result = $service->sync(1);

        $this->assertFalse($result['success']);
        $stmt = $this->pdo->query("SELECT url FROM pages WHERE site_id = 1");
        $pages = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        // Fallback root page was inserted because page table was empty
        $this->assertEquals(['https://non-existent-site-12345.local'], $pages);
    }

    public function testPruningGuardrailSuspendsDeletionWhenMassiveDropDetected(): void {
        $this->pdo->exec("INSERT INTO sites (id, name, base_url, discovery_mode) VALUES (2, 'Established Site', 'https://established.example.com', 'sitemap')");
        for ($i = 1; $i <= 30; $i++) {
            $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (2, 'https://established.example.com/page-{$i}', 'new')");
        }

        $mockParser = $this->createMock(\App\SitemapParser::class);
        $mockParser->method('parse')->willReturn(['https://established.example.com/page-1']);
        $mockParser->method('isExcluded')->willReturn(false);
        $mockParser->method('getLastResolvedSitemapUrl')->willReturn('https://established.example.com/sitemap.xml');

        $service = new SitemapSyncService($this->db, $mockParser);
        
        $site = [
            'id' => 2,
            'name' => 'Established Site',
            'base_url' => 'https://established.example.com',
            'sitemap_url' => 'https://established.example.com/sitemap.xml'
        ];

        $result = $service->sync(2, null, $site);

        $this->assertTrue($result['success']);
        $this->assertEquals(0, $result['stats']['stale_removed']);
        // Pages should NOT have been deleted because guardrail triggered
        $count = (int)$this->pdo->query("SELECT count(*) FROM pages WHERE site_id = 2")->fetchColumn();
        $this->assertEquals(30, $count);
    }
}

