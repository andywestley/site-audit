<?php

namespace Tests\Integration;

use App\TagRepository;
use PDO;

class TagRepositoryTest extends DatabaseTestCase
{
    private TagRepository $tagRepo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tagRepo = new TagRepository($this->db);
        $this->pdo->exec("INSERT INTO sites (id, name, base_url) VALUES (1, 'Test Site', 'https://example.com')");
        $this->pdo->exec("INSERT INTO sites (id, name, base_url) VALUES (2, 'Second Site', 'https://second.com')");
    }

    public function testGetTagsForSiteReturnsSystemAndSiteTags(): void
    {
        // Default system tags should be seeded by schema
        $tags = $this->tagRepo->getTagsForSite(1);
        $slugs = array_column($tags, 'slug');

        $this->assertContains('editorial', $slugs);
        $this->assertContains('dev', $slugs);
        $this->assertContains('design', $slugs);
        $this->assertContains('vendor', $slugs);

        // Add a site-specific tag
        $tagId = $this->tagRepo->createTag('Analytics Team', 'analytics-team', '#9b59b6', 1);
        $this->assertIsInt($tagId);
        $this->assertGreaterThan(0, $tagId);

        // Site 1 should now include the new tag
        $site1Tags = $this->tagRepo->getTagsForSite(1);
        $site1Slugs = array_column($site1Tags, 'slug');
        $this->assertContains('analytics-team', $site1Slugs);

        // Site 2 should NOT have the site 1 specific tag
        $site2Tags = $this->tagRepo->getTagsForSite(2);
        $site2Slugs = array_column($site2Tags, 'slug');
        $this->assertNotContains('analytics-team', $site2Slugs);
    }

    public function testCreateSystemTag(): void
    {
        $tagId = $this->tagRepo->createTag('Legal & Compliance', 'legal-compliance', '#e74c3c', null);
        $this->assertIsInt($tagId);
        $this->assertGreaterThan(0, $tagId);

        // Both site 1 and site 2 should have the system tag
        $site1Slugs = array_column($this->tagRepo->getTagsForSite(1), 'slug');
        $site2Slugs = array_column($this->tagRepo->getTagsForSite(2), 'slug');

        $this->assertContains('legal-compliance', $site1Slugs);
        $this->assertContains('legal-compliance', $site2Slugs);
    }

    public function testAddAndRemoveTagRule(): void
    {
        $this->pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (10, 1, 'https://example.com/page-1')");

        $hash = hash('sha256', 'color-contrast|#main .header|Contrast error');

        // Insert issue occurrence
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status) 
                          VALUES (100, 10, 'color-contrast', '{$hash}', '#main .header', 'Contrast error', 'active')");

        // Add page rule
        $success = $this->tagRepo->addTagRule([
            'site_id' => 1,
            'issue_code' => 'color-contrast',
            'tag_slug' => 'editorial',
            'scope' => 'page',
            'match_hash' => $hash,
            'page_url' => 'https://example.com/page-1',
            'css_selector' => null
        ]);

        $this->assertTrue($success);

        // Check that issue occurrence was updated with tags
        $stmt = $this->pdo->query("SELECT tags FROM issues WHERE id = 100");
        $tags = $stmt->fetchColumn();
        $this->assertStringContainsString('editorial', $tags);

        // Remove rule
        $deleted = $this->tagRepo->removeTagRule(1, $hash, 'editorial', 'page');
        $this->assertTrue($deleted);

        $rules = $this->tagRepo->getSiteTagRules(1);
        $this->assertEmpty($rules['instance']);
        $this->assertEmpty($rules['page']);
        $this->assertEmpty($rules['site']);
    }

    public function testResolveTagsForOccurrenceHierarchicalScopes(): void
    {
        $siteId = 1;
        $hash1 = hash('sha256', 'image-alt|img.banner|Missing alt');
        $pageUrl = 'https://example.com/about';

        // 1. Site-wide rule for image-alt -> editorial
        $this->tagRepo->addTagRule([
            'site_id' => $siteId,
            'issue_code' => 'image-alt',
            'tag_slug' => 'editorial',
            'scope' => 'site',
            'match_hash' => $hash1
        ]);

        $rules = $this->tagRepo->getSiteTagRules($siteId);
        $tagsSite = TagRepository::resolveTagsForOccurrence($rules, $pageUrl, $hash1, 'img.banner', 'image-alt');
        $this->assertEquals(['editorial'], $tagsSite);

        // 2. Page-level rule for image-alt on /about -> dev
        $this->tagRepo->addTagRule([
            'site_id' => $siteId,
            'issue_code' => 'image-alt',
            'tag_slug' => 'dev',
            'scope' => 'page',
            'match_hash' => $hash1,
            'page_url' => $pageUrl
        ]);

        $rules = $this->tagRepo->getSiteTagRules($siteId);
        $tagsPage = TagRepository::resolveTagsForOccurrence($rules, $pageUrl, $hash1, 'img.banner', 'image-alt');
        $this->assertContains('dev', $tagsPage);

        // 3. Exact instance match on /about -> design
        $this->tagRepo->addTagRule([
            'site_id' => $siteId,
            'issue_code' => 'image-alt',
            'tag_slug' => 'design',
            'scope' => 'instance',
            'match_hash' => $hash1,
            'page_url' => $pageUrl
        ]);

        $rules = $this->tagRepo->getSiteTagRules($siteId);
        $tagsInstance = TagRepository::resolveTagsForOccurrence($rules, $pageUrl, $hash1, 'img.banner', 'image-alt');
        $this->assertContains('design', $tagsInstance);
    }

    public function testSiteWideTaggingByIssueCodeAppliesToAllInstances(): void
    {
        $this->pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (101, 1, 'https://example.com/p1')");
        $this->pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (102, 1, 'https://example.com/p2')");

        $hash1 = hash('sha256', 'link-name|a.btn1|Link text 1');
        $hash2 = hash('sha256', 'link-name|a.btn2|Link text 2');

        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status) 
                          VALUES (201, 101, 'link-name', '{$hash1}', 'a.btn1', 'Discernible text', 'active')");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status) 
                          VALUES (202, 102, 'link-name', '{$hash2}', 'a.btn2', 'Discernible text', 'active')");

        // Add site-wide rule by issue code
        $success = $this->tagRepo->addTagRule([
            'site_id' => 1,
            'issue_code' => 'link-name',
            'tag_slug' => 'editorial',
            'scope' => 'site',
            'match_hash' => $hash1
        ]);

        $this->assertTrue($success);

        // Both issues across different pages and with different hashes should now have 'editorial' tag
        $stmt1 = $this->pdo->query("SELECT tags FROM issues WHERE id = 201");
        $this->assertEquals('editorial', $stmt1->fetchColumn());

        $stmt2 = $this->pdo->query("SELECT tags FROM issues WHERE id = 202");
        $this->assertEquals('editorial', $stmt2->fetchColumn());
    }

    public function testBreakdownCalculations(): void
    {
        $this->pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (10, 1, 'https://example.com/p1')");
        $this->pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (20, 1, 'https://example.com/p2')");

        // 3 issues on page 10: 2 editorial, 1 dev
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status, tags) 
                          VALUES (1, 10, 'rule-a', 'h1', 'div', 'msg', 'active', 'editorial')");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status, tags) 
                          VALUES (2, 10, 'rule-a', 'h2', 'div', 'msg', 'active', 'editorial')");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status, tags) 
                          VALUES (3, 10, 'rule-a', 'h3', 'div', 'msg', 'active', 'dev')");

        // 2 issues on page 20: 1 untagged, 1 design
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status, tags) 
                          VALUES (4, 20, 'rule-a', 'h4', 'div', 'msg', 'active', NULL)");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status, tags) 
                          VALUES (5, 20, 'rule-a', 'h5', 'div', 'msg', 'active', 'design')");

        // Page 10 breakdown
        $p10Breakdown = $this->tagRepo->getPageIssueTagBreakdown(10);
        $this->assertArrayHasKey('rule-a', $p10Breakdown);
        $this->assertEquals(2, $p10Breakdown['rule-a']['editorial']);
        $this->assertEquals(1, $p10Breakdown['rule-a']['dev']);
        $this->assertEquals(3, $p10Breakdown['rule-a']['_total']);
        $this->assertEquals(0, $p10Breakdown['rule-a']['_untagged']);

        // Site 1 breakdown
        $siteBreakdown = $this->tagRepo->getSiteIssueTagBreakdown(1);
        $this->assertArrayHasKey('rule-a', $siteBreakdown);
        $this->assertEquals(2, $siteBreakdown['rule-a']['editorial']);
        $this->assertEquals(1, $siteBreakdown['rule-a']['dev']);
        $this->assertEquals(1, $siteBreakdown['rule-a']['design']);
        $this->assertEquals(1, $siteBreakdown['rule-a']['_untagged']);
        $this->assertEquals(5, $siteBreakdown['rule-a']['_total']);
    }
}
