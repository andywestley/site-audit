<?php

namespace Tests\Integration;

use App\PageRepository;
use PDO;

class PageRepositoryTest extends DatabaseTestCase {
    private PageRepository $repository;

    protected function setUp(): void {
        parent::setUp();
        $this->repository = new PageRepository($this->db);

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

    public function testGetSitePagesCogaOnly() {
        // Site 2 with only COGA enabled
        $this->pdo->exec("INSERT INTO sites (name, base_url, engines_static, engines_heuristics, engines_metadata, engines_content, engines_lighthouse, engines_journey, values_enabled, engines_neurodivergence, engines_coga) 
                          VALUES ('COGA Testbed', 'https://coga.example.com', 0, 0, 0, 0, 0, 0, 0, 0, 1)");
        $siteId = (int)$this->pdo->lastInsertId();

        for ($i = 1; $i <= 17; $i++) {
            $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
                ->execute([$siteId, "https://coga.example.com/page{$i}.php", 'queued']);
        }

        $pages = $this->repository->getSitePages($siteId, 'scannable', 25, 0, 'url', 'ASC', null, false);
        $this->assertCount(17, $pages);

        $count = $this->repository->getSitePageCount($siteId, 'scannable', null, false);
        $this->assertEquals(17, $count);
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

    public function testAddManualPagesRelativeAndAbsoluteUrls() {
        $siteId = 1;
        $rawUrls = [
            '/about-us',
            'contact',
            'https://example.com/pricing',
            'https://example.com/blog/article#comments'
        ];

        $result = $this->repository->addManualPages($siteId, $rawUrls, true, 10);

        $this->assertTrue($result['success']);
        $this->assertEquals(4, $result['added']);
        $this->assertEquals(0, $result['updated']);
        $this->assertCount(0, $result['invalid']);

        $stmt = $this->pdo->prepare("SELECT url, status, priority FROM pages WHERE site_id = ? ORDER BY id ASC");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->assertCount(4, $rows);
        $this->assertEquals('https://example.com/about-us', $rows[0]['url']);
        $this->assertEquals('queued', $rows[0]['status']);
        $this->assertEquals(10, $rows[0]['priority']);

        $this->assertEquals('https://example.com/contact', $rows[1]['url']);
        $this->assertEquals('queued', $rows[1]['status']);

        $this->assertEquals('https://example.com/pricing', $rows[2]['url']);
        $this->assertEquals('queued', $rows[2]['status']);

        $this->assertEquals('https://example.com/blog/article', $rows[3]['url']);
        $this->assertEquals('queued', $rows[3]['status']);
    }

    public function testAddManualPagesUpdatesExistingAndQueues() {
        $siteId = 1;
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, ?, ?)")
            ->execute([$siteId, 'https://example.com/existing', 'scanned', 0]);

        $rawUrls = [
            '/existing',
            '/new-page'
        ];

        $result = $this->repository->addManualPages($siteId, $rawUrls, true, 10);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['added']);
        $this->assertEquals(1, $result['updated']);

        $stmt = $this->pdo->prepare("SELECT status, priority FROM pages WHERE site_id = ? AND url = ?");
        $stmt->execute([$siteId, 'https://example.com/existing']);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->assertEquals('queued', $existing['status']);
        $this->assertEquals(10, $existing['priority']);
    }

    public function testAddManualPagesRejectsInvalidDomain() {
        $siteId = 1;
        $rawUrls = [
            'https://external-domain.com/evil',
            '/valid-local-path'
        ];

        $result = $this->repository->addManualPages($siteId, $rawUrls, true, 10);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['added']);
        $this->assertCount(1, $result['invalid']);
        $this->assertEquals('https://external-domain.com/evil', $result['invalid'][0]['url']);
    }

    public function testAddManualPagesBatchDeduplication() {
        $siteId = 1;
        $rawUrls = [
            '/products',
            '/products',
            'https://example.com/products',
            'products/'
        ];

        $result = $this->repository->addManualPages($siteId, $rawUrls, true, 10);

        $this->assertTrue($result['success']);
        $this->assertEquals(2, $result['added']); // /products and /products/

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ?");
        $stmt->execute([$siteId]);
        $this->assertEquals(2, (int)$stmt->fetchColumn());
    }

    public function testQueuePagesBatch() {
        $siteId = 1;
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, 'scanned', 0)")
            ->execute([$siteId, 'https://example.com/page-1']);
        $id1 = (int)$this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, 'scanned', 0)")
            ->execute([$siteId, 'https://example.com/page-2']);
        $id2 = (int)$this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, 'scanned', 0)")
            ->execute([$siteId, 'https://example.com/page-3']);
        $id3 = (int)$this->pdo->lastInsertId();

        $updated = $this->repository->queuePages([$id1, $id2], 1, 15);
        $this->assertEquals(2, $updated);

        $stmt = $this->pdo->prepare("SELECT id, status, force_passive, priority FROM pages WHERE id IN (?, ?) ORDER BY id ASC");
        $stmt->execute([$id1, $id2]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->assertCount(2, $rows);
        $this->assertEquals('queued', $rows[0]['status']);
        $this->assertEquals(1, $rows[0]['force_passive']);
        $this->assertEquals(15, $rows[0]['priority']);
        $this->assertEquals('queued', $rows[1]['status']);

        // Check 3rd page remained unchanged
        $stmt3 = $this->pdo->prepare("SELECT status FROM pages WHERE id = ?");
        $stmt3->execute([$id3]);
        $this->assertEquals('scanned', $stmt3->fetchColumn());
    }

    public function testQueuePagesHandlesEmptyAndInvalidIds() {
        $this->assertEquals(0, $this->repository->queuePages([]));
        $this->assertEquals(0, $this->repository->queuePages([-1, 0]));
    }

    public function testScannableFilterIncludesErrorAndNewPagesWhileExcludingDiscoveredAndExcluded() {
        $siteId = 1;
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/status-scanned', 'scanned']);
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/status-error', 'error']);
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/status-new', 'new']);
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/status-excluded', 'excluded']);
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)")
            ->execute([$siteId, 'https://example.com/status-discovered', 'discovered']);

        $scannablePages = $this->repository->getSitePages($siteId, 'scannable');
        $scannableUrls = array_column($scannablePages, 'url');

        $this->assertContains('https://example.com/status-scanned', $scannableUrls);
        $this->assertContains('https://example.com/status-error', $scannableUrls);
        $this->assertContains('https://example.com/status-new', $scannableUrls);
        $this->assertNotContains('https://example.com/status-excluded', $scannableUrls);
        $this->assertNotContains('https://example.com/status-discovered', $scannableUrls);

        $this->assertEquals(count($scannablePages), $this->repository->getSitePageCount($siteId, 'scannable'));
    }

    public function testRestorePagesToNew() {
        $siteId = 1;
        $url1 = 'https://example.com/restore-1';
        $url2 = 'https://example.com/restore-2';
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, 'excluded')")->execute([$siteId, $url1]);
        $this->pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, 'excluded')")->execute([$siteId, $url2]);

        $restored = $this->repository->restorePagesToNew($siteId, [$url1, $url2]);
        $this->assertEquals(2, $restored);

        $pages = $this->repository->getExistingNonJourneyPages($siteId);
        $this->assertEquals('new', $pages[$url1]);
        $this->assertEquals('new', $pages[$url2]);
    }
}

