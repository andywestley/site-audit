<?php

namespace Tests\Integration;

use App\ViolationRepository;
use PDO;

class ViolationRepositoryTest extends DatabaseTestCase {
    private ViolationRepository $repository;

    protected function setUp(): void {
        parent::setUp();
        $this->repository = new ViolationRepository($this->db);

        // Seed basic data
        $this->pdo->exec("INSERT INTO sites (name, base_url) VALUES ('Test Site', 'https://example.com')");
        $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/p1', 'scanned')");
        
        // Seed some definitions
        $this->pdo->exec("INSERT INTO wcag_definitions (id, name, level) VALUES ('wcag111a', 'Non-text Content', 'A')");
    }

    public function testGetUniqueWcagTags() {
        $this->pdo->exec("INSERT INTO issues (page_id, code, wcag_criteria, status) VALUES (1, 'img-alt', 'wcag111a', 'active')");
        
        $tags = $this->repository->getUniqueWcagTags(1);
        
        $this->assertCount(1, $tags);
        $this->assertEquals('wcag111a', $tags[0]['value']);
        $this->assertEquals('Non-text Content', $tags[0]['label']);
    }

    public function testGetStaticViolations() {
        $this->pdo->exec("INSERT INTO issues (page_id, code, message, wcag_criteria, status, source_type) 
                          VALUES (1, 'color-contrast', 'Low contrast', 'wcag143aa', 'active', 'static')");
        
        $violations = $this->repository->getStaticViolations(1);
        
        $this->assertCount(1, $violations);
        $this->assertEquals('color-contrast', $violations[0]['code']);
        $this->assertEquals(1, $violations[0]['total_count']);
    }

    public function testEnrichMessage() {
        $message = "Elements must have sufficient color contrast";
        $criteria = "wcag143aa";
        
        $enriched = $this->repository->enrichMessage($message, $criteria);
        
        $this->assertEquals("WCAG 1.4.3: Elements must have sufficient color contrast", $enriched);

        // Test COGA ambiguous link normalization
        $cogaMessageWithSpecificText = 'Ambiguous link text "facebook" used multiple times pointing to different destinations. Add aria-label or aria-describedby context.';
        $normalized = $this->repository->enrichMessage($cogaMessageWithSpecificText, 'coga-readability', 'COGA_HEURISTIC_AMBIGUOUS_LINK');
        $this->assertEquals("Ambiguous link text used multiple times pointing to different destinations. Add aria-label or aria-describedby context.", $normalized);
    }

    public function testAddRemediationRule() {
        $this->pdo->exec("INSERT INTO issues (page_id, code, match_hash, status) VALUES (1, 'fake-issue', 'hash123', 'active')");
        
        $data = [
            'site_id' => 1,
            'scope' => 'site',
            'match_hash' => 'hash123',
            'issue_code' => 'fake-issue',
            'new_status' => 'false_positive'
        ];
        
        $success = $this->repository->addRemediationRule($data);
        
        $this->assertTrue($success);
        
        // Verify issue status updated
        $stmt = $this->pdo->query("SELECT status FROM issues WHERE match_hash = 'hash123'");
        $this->assertEquals('false_positive', $stmt->fetchColumn());
        
        // Verify rule created
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM remediation_rules WHERE match_hash = 'hash123'");
        $this->assertEquals(1, $stmt->fetchColumn());
     }

     public function testAddSelectorRemediationRule() {
          $this->pdo->exec("INSERT INTO issues (page_id, code, selector, match_hash, status) VALUES (1, 'fake-issue', '.test-selector', 'hash123', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, selector, match_hash, status) VALUES (1, 'another-issue', '.test-selector', 'hash456', 'active')");
          
          $data = [
              'site_id' => 1,
              'scope' => 'site',
              'match_hash' => 'hash123',
              'issue_code' => 'fake-issue',
              'new_status' => 'false_positive',
              'css_selector' => '.test-selector'
          ];
          
          $success = $this->repository->addRemediationRule($data);
          
          $this->assertTrue($success);
          
          // Verify all issues with selector '.test-selector' are updated to false_positive
          $stmt = $this->pdo->query("SELECT COUNT(*) FROM issues WHERE status = 'false_positive' AND selector = '.test-selector'");
          $this->assertEquals(2, $stmt->fetchColumn());
      }

      public function testRemoveSelectorRemediationRule() {
          $this->pdo->exec("INSERT INTO issues (page_id, code, selector, match_hash, status) VALUES (1, 'fake-issue', '.test-selector', 'hash123', 'false_positive')");
          
          $data = [
              'site_id' => 1,
              'scope' => 'site',
              'match_hash' => 'hash123',
              'issue_code' => 'fake-issue',
              'new_status' => 'false_positive',
              'css_selector' => '.test-selector'
          ];
          $this->repository->addRemediationRule($data);
          
          $success = $this->repository->removeRemediationRule(1, 'hash123', 'site');
          $this->assertTrue($success);
          
          // Verify the issue is restored to active
          $stmt = $this->pdo->query("SELECT status FROM issues WHERE selector = '.test-selector'");
          $this->assertEquals('active', $stmt->fetchColumn());
      }

      public function testCountAffectedIssues() {
          $this->pdo->exec("INSERT INTO pages (id, site_id, url, status) VALUES (2, 1, 'https://example.com/p2', 'scanned')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, selector, match_hash, status) VALUES (1, 'fake-issue', '.test-selector', 'hash123', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, selector, match_hash, status) VALUES (1, 'another-issue', '.test-selector', 'hash456', 'needs_review')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, selector, match_hash, status) VALUES (1, 'third-issue', '.test-selector', 'hash789', 'remediated')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, selector, match_hash, status) VALUES (2, 'other-issue', '.test-selector', 'hash000', 'active')");

          $data = [
              'site_id' => 1,
              'page_id' => 1,
              'scope' => 'site',
              'match_hash' => 'hash123',
              'issue_code' => 'fake-issue',
              'new_status' => 'false_positive',
              'css_selector' => '.test-selector'
          ];

          $counts = $this->repository->countAffectedIssues($data);
          $this->assertEquals(2, $counts['page']);
          $this->assertEquals(1, $counts['other']);
          $this->assertEquals(3, $counts['total']);
      }

      public function testMatchSelectorHierarchical() {
          // Direct exact match
          $this->assertTrue(ViolationRepository::matchSelector('div.test', 'div.test'));

          // Hierarchical match: .rounded-circle inside brand navbar
          $stored1 = 'nav.navbar > div.container > a.navbar-brand > img.rounded-circle';
          $this->assertTrue(ViolationRepository::matchSelector($stored1, '.navbar-brand .rounded-circle'));
          $this->assertTrue(ViolationRepository::matchSelector($stored1, 'a.navbar-brand img.rounded-circle'));
          $this->assertTrue(ViolationRepository::matchSelector($stored1, '.rounded-circle'));

          // Should NOT match if the target element (last component) does not match
          $this->assertFalse(ViolationRepository::matchSelector($stored1, '.navbar-brand'));
          $this->assertFalse(ViolationRepository::matchSelector($stored1, 'nav.navbar > div.container'));

          // Should NOT match if ancestor is missing or incorrect
          $stored2 = 'div.footer > img.rounded-circle';
          $this->assertFalse(ViolationRepository::matchSelector($stored2, '.navbar-brand .rounded-circle'));

          // Tag matching checks
          $stored3 = 'button.btn-primary';
          $this->assertTrue(ViolationRepository::matchSelector($stored3, 'button'));
          $this->assertFalse(ViolationRepository::matchSelector($stored3, 'a')); // Should not match 'a' or contain-based false positives

          // Legacy flat selector fallback checks
          $storedLegacy = '.rounded-circle';
          $this->assertTrue(ViolationRepository::matchSelector($storedLegacy, '.navbar-brand .rounded-circle'));
          $this->assertTrue(ViolationRepository::matchSelector($storedLegacy, '.rounded-circle'));
          $this->assertFalse(ViolationRepository::matchSelector($storedLegacy, '.navbar-brand'));
      }

      public function testGetPageSharedVsUniqueCounts() {
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/p2', 'scanned')");
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/p3', 'scanned')");
          
          $this->pdo->exec("INSERT INTO issues (page_id, code, context, status) VALUES (1, 'coga-readability', 'Some repeated text|||Too long|||{}', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, context, status) VALUES (2, 'coga-readability', 'Some repeated text|||Too long|||{}', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, context, status) VALUES (3, 'coga-readability', 'Different text|||Too long|||{}', 'active')");
          
          $counts = $this->repository->getPageSharedVsUniqueCounts(1, 'coga-readability');
          
          $this->assertCount(3, $counts);
          $this->assertEquals(['template' => 1, 'unique' => 0, 'total' => 1], $counts[1]);
          $this->assertEquals(['template' => 1, 'unique' => 0, 'total' => 1], $counts[2]);
          $this->assertEquals(['template' => 0, 'unique' => 1, 'total' => 1], $counts[3]);
      }

      public function testGetPageSharedVsUniqueCountsHeuristicWithSameSelectorDifferentContent() {
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/blog1', 'scanned')");
          $p4 = (int)$this->pdo->lastInsertId();
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/blog2', 'scanned')");
          $p5 = (int)$this->pdo->lastInsertId();
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/blog3', 'scanned')");
          $p6 = (int)$this->pdo->lastInsertId();

          // Blog 1 & Blog 2 have same selector 'main > article > p' but unique paragraph content and match_hashes
          $this->pdo->exec("INSERT INTO issues (page_id, code, context, match_hash, status) VALUES ($p4, 'COG.WALL_OF_TEXT', 'main > article > p|||Wall of text (180 words)|||{\"html\":\"<p>Content A</p>\"}', 'hash_unique_a', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, context, match_hash, status) VALUES ($p5, 'COG.WALL_OF_TEXT', 'main > article > p|||Wall of text (200 words)|||{\"html\":\"<p>Content B</p>\"}', 'hash_unique_b', 'active')");
          
          // Blog 2 & Blog 3 both share an identical footer disclaimer wall of text
          $this->pdo->exec("INSERT INTO issues (page_id, code, context, match_hash, status) VALUES ($p5, 'COG.WALL_OF_TEXT', 'footer > div.legal > p|||Wall of text (160 words)|||{\"html\":\"<p>Terms Disclaimer</p>\"}', 'hash_shared_footer', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, context, match_hash, status) VALUES ($p6, 'COG.WALL_OF_TEXT', 'footer > div.legal > p|||Wall of text (160 words)|||{\"html\":\"<p>Terms Disclaimer</p>\"}', 'hash_shared_footer', 'active')");

          $counts = $this->repository->getPageSharedVsUniqueCounts(1, 'COG.WALL_OF_TEXT');

          // Blog 1 should have 1 unique, 0 template
          $this->assertEquals(['template' => 0, 'unique' => 1, 'total' => 1], $counts[$p4]);

          // Blog 2 should have 1 unique (blog post) + 1 template (footer disclaimer) = 2 total
          $this->assertEquals(['template' => 1, 'unique' => 1, 'total' => 2], $counts[$p5]);

          // Blog 3 should have 0 unique + 1 template (footer disclaimer) = 1 total
          $this->assertEquals(['template' => 1, 'unique' => 0, 'total' => 1], $counts[$p6]);
      }

      public function testCalculateSiteIssuesImpacts() {
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/p2', 'scanned')");
          
          // Seed static issues on p1 and p2
          $this->pdo->exec("INSERT INTO issues (page_id, code, message, wcag_criteria, status, source_type) 
                            VALUES (1, 'color-contrast', 'Contrast error', 'wcag143aa', 'active', 'static')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, message, wcag_criteria, status, source_type) 
                            VALUES (1, 'image-alt', 'Missing alt', 'wcag111a', 'active', 'static')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, message, wcag_criteria, status, source_type) 
                            VALUES (2, 'color-contrast', 'Contrast error', 'wcag143aa', 'active', 'static')");

          $impacts = $this->repository->calculateSiteIssuesImpacts(1, ['color-contrast', 'image-alt', 'non-existent'], '2.2', 'AA', 'static');

          $this->assertArrayHasKey('color-contrast', $impacts);
          $this->assertArrayHasKey('image-alt', $impacts);
          $this->assertArrayHasKey('non-existent', $impacts);

          $this->assertGreaterThan(0, $impacts['color-contrast']);
          $this->assertGreaterThan(0, $impacts['image-alt']);
          $this->assertEquals(0.0, $impacts['non-existent']);

          $singleImpact = $this->repository->calculateSiteIssueImpact(1, 'color-contrast', '2.2', 'AA', 'static');
          $this->assertEquals($impacts['color-contrast'], $singleImpact);
      }

      public function testCalculateSiteIssuesImpactsUnifiedView() {
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/p10', 'scanned')");
          $p10 = (int)$this->pdo->lastInsertId();

          $this->pdo->exec("INSERT INTO issues (page_id, code, message, wcag_criteria, status, source_type) 
                            VALUES ($p10, 'coga-readability', 'Reading level high', 'coga-readability', 'active', 'coga')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, message, wcag_criteria, status, source_type) 
                            VALUES ($p10, 'focus-order-visual', 'Focus order discrepancy', 'cat.heuristic', 'active', 'heuristic')");

          $impacts = $this->repository->calculateSiteIssuesImpacts(1, ['coga-readability', 'focus-order-visual'], '2.2', 'AA', 'issues');

          $this->assertArrayHasKey('coga-readability', $impacts);
          $this->assertArrayHasKey('focus-order-visual', $impacts);
          $this->assertGreaterThanOrEqual(0.1, $impacts['coga-readability']);
          $this->assertGreaterThanOrEqual(0.1, $impacts['focus-order-visual']);
      }

      public function testGetSiteTemplateBreakdown() {
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/pageA', 'scanned')");
          $pA = (int)$this->pdo->lastInsertId();
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/pageB', 'scanned')");
          $pB = (int)$this->pdo->lastInsertId();
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/pageC', 'scanned')");
          $pC = (int)$this->pdo->lastInsertId();

          // Shared template header on pageA & pageB
          $this->pdo->exec("INSERT INTO issues (page_id, code, match_hash, selector, status) VALUES ($pA, 'color-contrast', 'hash_hdr_contrast', 'header > nav > a', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, match_hash, selector, status) VALUES ($pB, 'color-contrast', 'hash_hdr_contrast', 'header > nav > a', 'active')");

          // Unique contrast error on pageC
          $this->pdo->exec("INSERT INTO issues (page_id, code, match_hash, selector, status) VALUES ($pC, 'color-contrast', 'hash_unique_contrast', 'main > div.hero > p', 'active')");

          $breakdown = $this->repository->getSiteTemplateBreakdown(1);

          $this->assertArrayHasKey('color-contrast', $breakdown);
          $this->assertEquals(2, $breakdown['color-contrast']['template_instances']);
          $this->assertEquals(1, $breakdown['color-contrast']['unique_instances']);
          $this->assertEquals(1, $breakdown['color-contrast']['template_fingerprints']);
          $this->assertEquals(2, $breakdown['color-contrast']['max_shared_pages']);
      }

      public function testGetIssueInstancesSharedCounts() {
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/home', 'scanned')");
          $pHome = (int)$this->pdo->lastInsertId();
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/about', 'scanned')");
          $pAbout = (int)$this->pdo->lastInsertId();

          // Shared template footer nav
          $this->pdo->exec("INSERT INTO issues (page_id, code, match_hash, selector, status) VALUES ($pHome, 'link-name', 'hash_footer_link', 'footer a.privacy', 'active')");
          $this->pdo->exec("INSERT INTO issues (page_id, code, match_hash, selector, status) VALUES ($pAbout, 'link-name', 'hash_footer_link', 'footer a.privacy', 'active')");

          $instances = $this->repository->getIssueInstances($pHome, 'link-name');

          $this->assertCount(1, $instances);
          $this->assertEquals(2, (int)$instances[0]['shared_page_count']);
          $this->assertEquals(2, (int)$instances[0]['shared_instance_count']);
      }

      public function testGetPagesWithViolationReturnsStatus() {
          $this->pdo->exec("INSERT INTO pages (site_id, url, status) VALUES (1, 'https://example.com/queued-page', 'queued')");
          $pQueued = (int)$this->pdo->lastInsertId();
          $this->pdo->exec("INSERT INTO issues (page_id, code, status) VALUES ($pQueued, 'img-alt', 'active')");

          $pages = $this->repository->getPagesWithViolation(1, 'img-alt');

          $this->assertCount(1, $pages);
          $this->assertEquals('https://example.com/queued-page', $pages[0]['url']);
          $this->assertEquals('queued', $pages[0]['status']);
      }

      public function testGetRemediatedIssuesWithTimestamp() {
          $this->pdo->exec("INSERT INTO issues (page_id, code, match_hash, status) VALUES (1, 'remediated-issue', 'hash_rem_1', 'remediated')");
          $this->pdo->exec("INSERT INTO remediation_rules (site_id, scope, match_hash, issue_code, new_status, justification, created_at) 
                            VALUES (1, 'site', 'hash_rem_1', 'remediated-issue', 'remediated', 'Fixed in codebase', '2026-10-07 16:00:00')");

          $remediated = $this->repository->getRemediatedIssues(1);

          $this->assertCount(1, $remediated);
          $this->assertEquals('remediated-issue', $remediated[0]['code']);
          $this->assertEquals('Fixed in codebase', $remediated[0]['justification']);
          $this->assertEquals('2026-10-07 16:00:00', $remediated[0]['remediated_at']);
      }

      public function testGetIssueTitleRuleLevelVsInstance() {
          $this->pdo->exec("INSERT INTO issues (page_id, code, message, status) VALUES (1, 'ux-target-touch-size', 'Interactive touch target \"Submit your paper\" is undersized (136x21px).', 'active')");
          $title = $this->repository->getIssueTitle('ux-target-touch-size', 'ux');
          $this->assertEquals('Sub-standard touch target size (< 24x24px)', $title);

          $message = $this->repository->getIssueMessage('ux-target-touch-size', 'ux');
          $this->assertEquals('Sub-standard touch target size (< 24x24px)', $message);
      }
}

