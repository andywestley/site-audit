<?php

namespace Tests\Integration;

use App\PageRepository;
use PDO;

class PageRepositoryTest extends DatabaseTestCase {
    private PageRepository $repository;

    protected function setUp(): void {
        parent::setUp();
        $this->repository = new PageRepository($this->pdo);

        // Seed basic data
        $this->pdo->exec("INSERT INTO sites (name, base_url) VALUES ('Test Site', 'https://example.com')");
    }

    public function testGetSitePages() {
        $siteId = 1;
        
        // Add pages
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/p1', 'scanned']);
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/p2', 'queued']);
        
        $pages = $this->repository->getSitePages($siteId);
        
        $this->assertCount(2, $pages);
        $this->assertEquals('https://example.com/p1', $pages[0]['url']);
    }

    public function testGetPage() {
        $siteId = 1;
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/p1', 'scanned']);
        $pageId = $this->pdo->lastInsertId();
        
        $page = $this->repository->getPage($pageId);
        
        $this->assertNotNull($page);
        $this->assertEquals('https://example.com/p1', $page['url']);
        $this->assertEquals('Test Site', $page['site_name']);
    }

    public function testQueueJourneyScan() {
        $siteId = 1;
        $journeyId = 42;
        
        $this->repository->queueJourneyScan($siteId, $journeyId);
        
        $stmt = $this->pdo->prepare("SELECT * FROM pages WHERE site_id = ? AND url = ?");
        $stmt->execute([$siteId, 'JOURNEY:42']);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertNotFalse($page);
        $this->assertEquals('queued', $page['status']);
    }
}
