<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AllowlistApiTest extends TestCase {

    private \PDO $pdo;

    protected function setUp(): void {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec("
            CREATE TABLE sites (id INTEGER PRIMARY KEY, content_whitelist TEXT);
            CREATE TABLE pages (id INTEGER PRIMARY KEY, site_id INTEGER);
            CREATE TABLE issues (id INTEGER PRIMARY KEY, page_id INTEGER, code TEXT, message TEXT, context TEXT);
        ");

        $this->pdo->exec("INSERT INTO sites (id, content_whitelist) VALUES (1, '[]')");
        $this->pdo->exec("INSERT INTO pages (id, site_id) VALUES (10, 1)");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, message, context) VALUES 
            (100, 10, 'coga-simplify', 'Simplify', '{\"actual\": \"utilize\"}'),
            (101, 10, 'coga-equality', 'Inclusive', '{\"actual\": \"dummy\"}')
        ");
    }

    public function testAllowlistWordParserAndMatrix() {
        $service = new \App\ContentInsightService();
        $matrix = $service->parseWhitelist('[]');
        $this->assertEmpty($matrix);

        // Add "utilize"
        $matrix[] = ['word' => 'utilize', 'scopes' => ['simplify']];
        $json = json_encode($matrix);
        $this->pdo->prepare("UPDATE sites SET content_whitelist = ? WHERE id = 1")->execute([$json]);

        $saved = $this->pdo->query("SELECT content_whitelist FROM sites WHERE id = 1")->fetchColumn();
        $decoded = $service->parseWhitelist($saved);
        $this->assertCount(1, $decoded);
        $this->assertEquals('utilize', $decoded[0]['word']);

        // Remove "utilize"
        $decoded = array_values(array_filter($decoded, fn($it) => strcasecmp($it['word'], 'utilize') !== 0));
        $this->assertEmpty($decoded);
    }
}

