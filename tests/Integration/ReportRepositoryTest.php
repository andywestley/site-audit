<?php

namespace Tests\Integration;

use App\ReportRepository;
use App\Database;
use PDO;

class ReportRepositoryTest extends DatabaseTestCase {
    private ReportRepository $repository;

    protected function setUp(): void {
        parent::setUp();
        // ReportRepository takes our Database wrapper
        $this->repository = new ReportRepository($this->db);

        // Seed basic data
        $this->pdo->exec("INSERT INTO sites (name, base_url, target_version, target_level) VALUES ('Test Site', 'https://example.com', '2.2', 'AA')");
    }

    public function testGetSite() {
        $site = $this->repository->getSite(1);
        $this->assertNotNull($site);
        $this->assertEquals('Test Site', $site['name']);
    }

    public function testUpdateSiteSitemapUrl() {
        $this->repository->updateSite(1, [
            'sitemap_url' => 'https://example.com/custom-sitemap.php'
        ]);

        $site = $this->repository->getSite(1);
        $this->assertEquals('https://example.com/custom-sitemap.php', $site['sitemap_url']);
        $this->assertEquals('https://example.com', $site['base_url']);
    }

    public function testCalculateScoreDelegation() {
        // Seed a page with some issues
        $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/p1', 'scanned')");
        $pageId = $this->pdo->lastInsertId();
        
        $snapshot = [
            'site_id' => 1,
            'total_pages' => 1,
            'issue_breakdown' => json_encode(['wcag2aa' => 5]),
            'source_type' => 'static'
        ];
        
        $score = $this->repository->calculateScore($snapshot);
        
        $this->assertIsArray($score);
        $this->assertArrayHasKey('score', $score);
        // With 5 issues on 1 page, score should be less than 100
        $this->assertLessThan(100, $score['score']);
    }

    public function testGetAggregatedIssues() {
        $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/p1', 'scanned')");
        $this->pdo->exec("INSERT INTO issues (page_id, code, message, wcag_criteria, status, source_type) 
                          VALUES (1, 'alt-text', 'Missing alt', 'wcag111a', 'active', 'static')");
        
        $issues = $this->repository->getAggregatedIssues(1);
        
        $this->assertCount(1, $issues);
        $this->assertEquals('WCAG 1.1.1: Missing alt', $issues[0]['issue_description']);
        $this->assertEquals(1, $issues[0]['affected_pages_count']);
    }

    public function testGetSitePagesAndCount() {
        $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/test-p1', 'scanned')");
        $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/test-p2', 'queued')");
        $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/test-p3', 'discovered')");

        $pages = $this->repository->getSitePages(1, 'scannable');
        // Total scannable including earlier setUp/test pages
        $scannableCount = $this->repository->getSitePageCount(1, 'scannable');
        $this->assertGreaterThanOrEqual(2, $scannableCount);

        $discoveredCount = $this->repository->getSitePageCount(1, 'discovered');
        $this->assertEquals(1, $discoveredCount);
    }
}
