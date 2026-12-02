<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\IssueInstanceExportDataBuilder;
use PDO;

class IssueInstanceExportDataBuilderTest extends TestCase {
    private Database $db;
    private PDO $pdo;
    private IssueInstanceExportDataBuilder $builder;
    private int $siteId;

    protected function setUp(): void {
        $this->db = new Database(':memory:');
        $this->pdo = $this->db->getPdo();
        $this->builder = new IssueInstanceExportDataBuilder($this->db);

        $this->pdo->exec("
            CREATE TABLE sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                base_url TEXT NOT NULL,
                target_version TEXT DEFAULT '2.2',
                target_level TEXT DEFAULT 'AA',
                org_name TEXT DEFAULT ''
            );

            CREATE TABLE pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                url TEXT NOT NULL,
                og_details TEXT,
                status TEXT DEFAULT 'completed',
                last_checked DATETIME DEFAULT NULL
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
                match_hash TEXT,
                line_number INTEGER DEFAULT NULL
            );
        ");

        $this->pdo->exec("INSERT INTO sites (name, base_url, target_version, target_level) VALUES ('Darts Scoreboard', 'https://dartboard.example.com', '2.2', 'AA');");
        $this->siteId = (int)$this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO pages (site_id, url, og_details) VALUES ({$this->siteId}, 'https://dartboard.example.com/', '{\"title\":\"Home\"}');");
        $this->pdo->exec("INSERT INTO pages (site_id, url, og_details) VALUES ({$this->siteId}, 'https://dartboard.example.com/admin', '{\"title\":\"Admin Area\"}');");

        // Insert instances:
        // Instance 1 & 2 share the same selector & snippet across 2 pages -> Template instance
        $sharedContext = '<button class="nav-toggle">Menu</button>|||Focus outline contrast too low|||{}';
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, context, selector, wcag_criteria, source_type, status)
            VALUES (1, 'focus-contrast', 'warning', 'Focus indicator contrast insufficient', '{$sharedContext}', 'button.nav-toggle', '1.4.11', 'heuristic', 'active');
        ");
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, context, selector, wcag_criteria, source_type, status)
            VALUES (2, 'focus-contrast', 'warning', 'Focus indicator contrast insufficient', '{$sharedContext}', 'button.nav-toggle', '1.4.11', 'heuristic', 'active');
        ");

        // Instance 3 on page 2 only -> Unique instance
        $uniqueContext = '<input type="text" id="admin-key">|||Focus indicator contrast insufficient|||{}';
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, context, selector, wcag_criteria, source_type, status)
            VALUES (2, 'focus-contrast', 'warning', 'Focus indicator contrast insufficient', '{$uniqueContext}', 'input#admin-key', '1.4.11', 'heuristic', 'active');
        ");
    }

    public function testBuildConsolidatedDataset() {
        $data = $this->builder->build($this->siteId, 'focus-contrast', 'heuristics');

        $this->assertEquals('Darts Scoreboard', $data['site']['name']);
        $this->assertEquals('focus-contrast', $data['issue']['code']);
        $this->assertEquals('Warning', $data['issue']['severity']);
        $this->assertNotEmpty($data['issue']['impact']);
        $this->assertNotEmpty($data['issue']['solution']);

        $this->assertEquals(3, $data['summary']['total_instances']);
        $this->assertEquals(2, $data['summary']['pages_affected']);
        $this->assertEquals(2, $data['summary']['template_instances']);
        $this->assertEquals(1, $data['summary']['unique_instances']);

        $instances = $data['instances'];
        $this->assertCount(3, $instances);
        $this->assertEquals('Template', $instances[0]['scope']);
        $this->assertEquals('Template', $instances[1]['scope']);
        $this->assertEquals('Unique', $instances[2]['scope']);
        $this->assertEquals('button.nav-toggle', $instances[0]['selector']);
        $this->assertEquals('input#admin-key', $instances[2]['selector']);
    }

    public function testCsvExportIncludesHeaderSpecificationAndInstances() {
        $data = $this->builder->build($this->siteId, 'focus-contrast', 'heuristics');
        $csv = $this->builder->toCsv($data);

        // UTF-8 BOM present
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        // Check summary header block
        $this->assertStringContainsString('ISSUE AUDIT SPECIFICATION', $csv);
        $this->assertStringContainsString('Darts Scoreboard', $csv);
        $this->assertStringContainsString('focus-contrast', $csv);
        $this->assertStringContainsString('"Total Instances",3', $csv);
        $this->assertStringContainsString('"Pages Affected",2', $csv);

        // Check instance table columns and rows
        $this->assertStringContainsString('CSS Selector', $csv);
        $this->assertStringContainsString('button.nav-toggle', $csv);
        $this->assertStringContainsString('input#admin-key', $csv);
        $this->assertStringContainsString('Template', $csv);
        $this->assertStringContainsString('Unique', $csv);
    }

    public function testMarkdownHandoffExport() {
        $data = $this->builder->build($this->siteId, 'focus-contrast', 'heuristics');
        $md = $this->builder->toMarkdown($data);

        $this->assertStringContainsString('# Issue Remediation:', $md);
        $this->assertStringContainsString('Why This Matters (User Impact)', $md);
        $this->assertStringContainsString('Recommended Solution', $md);
        $this->assertStringContainsString('Occurrence Manifest (3 instances)', $md);
        $this->assertStringContainsString('button.nav-toggle', $md);
        $this->assertStringContainsString('input#admin-key', $md);
        $this->assertStringContainsString('**Template**', $md);
    }

    public function testJsonExportStructure() {
        $data = $this->builder->build($this->siteId, 'focus-contrast', 'heuristics');
        $json = $this->builder->toJson($data);

        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->assertEquals('focus-contrast', $decoded['issue']['code']);
        $this->assertEquals(3, $decoded['summary']['total_instances']);
        $this->assertCount(3, $decoded['instances']);
    }
}
