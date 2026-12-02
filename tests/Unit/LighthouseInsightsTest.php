<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\RemediationService;
use App\ViolationRepository;
use PDO;

class LighthouseInsightsTest extends TestCase {
    private Database $db;
    private PDO $pdo;

    protected function setUp(): void {
        parent::setUp();
        $this->db = new Database(':memory:');
        $this->pdo = $this->db->getPdo();

        $this->pdo->exec("
            CREATE TABLE sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT,
                url TEXT,
                engines_static INTEGER DEFAULT 1,
                engines_heuristics INTEGER DEFAULT 1,
                engines_metadata INTEGER DEFAULT 1,
                engines_content INTEGER DEFAULT 1,
                engines_lighthouse INTEGER DEFAULT 1,
                engines_journey INTEGER DEFAULT 1,
                values_enabled INTEGER DEFAULT 0,
                engines_neurodivergence INTEGER DEFAULT 1,
                engines_coga INTEGER DEFAULT 1,
                engines_ux INTEGER DEFAULT 1
            );

            CREATE TABLE pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER,
                url TEXT,
                status TEXT DEFAULT 'scanned'
            );

            CREATE TABLE issues (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER,
                code TEXT,
                message TEXT,
                type TEXT,
                wcag_criteria TEXT,
                source_type TEXT,
                status TEXT DEFAULT 'active',
                tags TEXT DEFAULT NULL
            );

            CREATE TABLE settings (
                `key` TEXT PRIMARY KEY,
                `value` TEXT
            );
        ");
    }

    public function testRemediationServiceProvidesCleanTitlesForLighthouseAudits() {
        $service = new RemediationService();

        $testAudits = [
            'bootup-time' => 'Reduce JavaScript execution time',
            'mainthread-work-breakdown' => 'Minimize main-thread work',
            'unused-javascript' => 'Reduce unused JavaScript',
            'total-blocking-time' => 'Total Blocking Time',
            'max-potential-fid' => 'Max Potential First Input Delay',
            'interactive' => 'Time to Interactive',
            'cumulative-layout-shift' => 'Cumulative Layout Shift',
            'meta-description' => 'Document does not have a meta description'
        ];

        foreach ($testAudits as $code => $expectedTitle) {
            $rem = $service->getRemediation('insights', $code);
            $this->assertNotNull($rem, "Remediation data missing for audit: {$code}");
            $this->assertEquals($expectedTitle, $rem['title'], "Mismatch on title for audit: {$code}");
            $this->assertStringNotContainsString('Lighthouse audit:', $rem['description'], "Placeholder string found in description for {$code}");
            $this->assertNotEmpty($rem['remediation']);
        }
    }

    public function testGetIssueTitleResolvesCleanTitleWithoutLighthouseAuditPrefix() {
        $repo = new ViolationRepository($this->db);

        $this->assertEquals('Reduce JavaScript execution time', $repo->getIssueTitle('bootup-time', 'insights'));
        $this->assertEquals('Total Blocking Time', $repo->getIssueTitle('total-blocking-time', 'insights'));
        $this->assertEquals('Minimize main-thread work', $repo->getIssueTitle('mainthread-work-breakdown', 'insights'));
        $this->assertEquals('Max Potential First Input Delay', $repo->getIssueTitle('max-potential-fid', 'insights'));
    }

    public function testGetEngineViolationsConsolidatesDuplicateSeveritiesIntoSingleRow() {
        $this->pdo->exec("INSERT INTO sites (id, name, url) VALUES (1, 'Test Site', 'https://example.com')");
        $this->pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (10, 1, 'https://example.com/p1')");
        $this->pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (11, 1, 'https://example.com/p2')");

        // Insert total-blocking-time as 'error' on page 10 and 'warning' on page 11
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, message, type, wcag_criteria, source_type)
            VALUES (10, 'total-blocking-time', 'Total Blocking Time', 'error', 'best-practice,level-page,Performance', 'lighthouse')
        ");
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, message, type, wcag_criteria, source_type)
            VALUES (11, 'total-blocking-time', 'Total Blocking Time', 'warning', 'best-practice,level-page,Performance', 'lighthouse')
        ");

        // Insert max-potential-fid with 3 instances across 2 pages with different types
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, message, type, wcag_criteria, source_type)
            VALUES (10, 'max-potential-fid', 'Max Potential First Input Delay', 'error', 'best-practice,level-page,Performance', 'lighthouse')
        ");
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, message, type, wcag_criteria, source_type)
            VALUES (11, 'max-potential-fid', 'Max Potential First Input Delay', 'warning', 'best-practice,level-page,Performance', 'lighthouse')
        ");
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, message, type, wcag_criteria, source_type)
            VALUES (11, 'max-potential-fid', 'Max Potential First Input Delay', 'warning', 'best-practice,level-page,Performance', 'lighthouse')
        ");

        $repo = new ViolationRepository($this->db);
        $violations = $repo->getEngineViolations(1, 'insights');

        // Should return exactly 2 rows, not 4!
        $this->assertCount(2, $violations);

        $byCode = [];
        foreach ($violations as $v) {
            $byCode[$v['code']] = $v;
        }

        // Verify total-blocking-time
        $this->assertArrayHasKey('total-blocking-time', $byCode);
        $this->assertEquals('Total Blocking Time', $byCode['total-blocking-time']['message']);
        $this->assertEquals(2, $byCode['total-blocking-time']['total_count']);
        $this->assertEquals(2, $byCode['total-blocking-time']['page_count']);
        $this->assertEquals('warning', $byCode['total-blocking-time']['type']); // 'warning' > 'error' alphabetically, or check that severity is consolidated

        // Verify max-potential-fid
        $this->assertArrayHasKey('max-potential-fid', $byCode);
        $this->assertEquals('Max Potential First Input Delay', $byCode['max-potential-fid']['message']);
        $this->assertEquals(3, $byCode['max-potential-fid']['total_count']);
        $this->assertEquals(2, $byCode['max-potential-fid']['page_count']);
    }
}
