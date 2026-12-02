<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\DeveloperBacklogDataBuilder;
use PDO;

class DeveloperBacklogDataBuilderTest extends TestCase {
    private Database $db;
    private PDO $pdo;
    private DeveloperBacklogDataBuilder $builder;
    private int $siteId;

    protected function setUp(): void {
        $this->db = new Database(':memory:');
        $this->pdo = $this->db->getPdo();
        $this->builder = new DeveloperBacklogDataBuilder($this->db);

        $this->pdo->exec("
            CREATE TABLE sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                base_url TEXT NOT NULL,
                org_name TEXT DEFAULT ''
            );

            CREATE TABLE pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                url TEXT NOT NULL,
                og_details TEXT,
                status TEXT DEFAULT 'completed'
            );

            CREATE TABLE issues (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL,
                code TEXT NOT NULL,
                type TEXT NOT NULL,
                message TEXT NOT NULL,
                context TEXT,
                selector TEXT,
                wcag_criteria TEXT,
                source_type TEXT,
                status TEXT DEFAULT 'active',
                match_hash TEXT
            );
        ");

        $this->pdo->exec("INSERT INTO sites (name, base_url) VALUES ('Test Portal', 'https://testportal.org');");
        $this->siteId = (int)$this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO pages (site_id, url, og_details) VALUES ({$this->siteId}, 'https://testportal.org/checkout', '{\"title\":\"Checkout Page\"}');");

        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, context, selector, wcag_criteria, source_type, status, match_hash)
            VALUES (1, 'color-contrast-fails', 'error', 'Insufficient contrast on submit button', '<button class=\"btn-pay\">Pay Now</button>', 'button.btn-pay', 'wcag143aa', 'static', 'active', 'hash_contrast_123');
        ");
    }

    public function testBuildBacklogData() {
        $result = $this->builder->build($this->siteId);

        $this->assertEquals($this->siteId, $result['site_id']);
        $this->assertEquals('Test Portal', $result['site_name']);
        $this->assertEquals(1, $result['total_items']);

        $item = $result['items'][0];
        $this->assertEquals('color-contrast-fails', $item['code']);
        $this->assertEquals('Error', $item['severity']);
        $this->assertEquals('wcag143aa', $item['wcag_criteria']);
        $this->assertEquals('button.btn-pay', $item['selector']);
        $this->assertEquals('/checkout', $item['page_path']);
        $this->assertNotEmpty($item['ai_prompt']);
        $this->assertStringContainsString('button.btn-pay', $item['ai_prompt']);
    }

    public function testToCsvWithBOM() {
        $data = $this->builder->build($this->siteId);
        $csv = $this->builder->toCsv($data);

        // Check UTF-8 BOM
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('CSS Selector', $csv);
        $this->assertStringContainsString('button.btn-pay', $csv);
        $this->assertStringContainsString('color-contrast-fails', $csv);
    }

    public function testToJson() {
        $data = $this->builder->build($this->siteId);
        $json = $this->builder->toJson($data);

        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->assertEquals('Test Portal', $decoded['site_name']);
        $this->assertEquals('hash_contrast_123', $decoded['items'][0]['match_hash']);
    }
}
