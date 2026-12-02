<?php

namespace Tests\Integration;

use App\TagRepository;
use App\ViolationRepository;
use PDO;

class TagPersistenceTest extends DatabaseTestCase
{
    private TagRepository $tagRepo;
    private ViolationRepository $violationRepo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tagRepo = new TagRepository($this->db);
        $this->violationRepo = new ViolationRepository($this->db);

        $this->pdo->exec("INSERT INTO sites (id, name, base_url) VALUES (1, 'Test Site', 'https://example.com')");
        $this->pdo->exec("INSERT INTO pages (id, site_id, url, status) VALUES (10, 1, 'https://example.com/blog/post-1', 'scanned')");
        $this->pdo->exec("INSERT INTO pages (id, site_id, url, status) VALUES (20, 1, 'https://example.com/blog/post-2', 'scanned')");
    }

    public function testTagPersistenceAcrossRescansViaRules(): void
    {
        $hashA = hash('sha256', 'img-alt|img.avatar|Image missing alt text');
        $hashB = hash('sha256', 'color-contrast|.footer-link|Contrast is too low');

        // Initial scan: insert issues without tags
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status, tags) 
                          VALUES (1, 10, 'img-alt', '{$hashA}', 'img.avatar', 'Image missing alt text', 'active', NULL)");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, match_hash, selector, message, status, tags) 
                          VALUES (2, 10, 'color-contrast', '{$hashB}', '.footer-link', 'Contrast is too low', 'active', NULL)");

        // User tags img-alt site-wide as 'editorial'
        $this->tagRepo->addTagRule([
            'site_id' => 1,
            'issue_code' => 'img-alt',
            'tag_slug' => 'editorial',
            'scope' => 'site',
            'match_hash' => $hashA
        ]);

        // User tags color-contrast page-wide on /blog/post-1 as 'dev'
        $this->tagRepo->addTagRule([
            'site_id' => 1,
            'issue_code' => 'color-contrast',
            'tag_slug' => 'dev',
            'scope' => 'page',
            'match_hash' => $hashB,
            'page_url' => 'https://example.com/blog/post-1'
        ]);

        // Verify existing issues were updated
        $stmt1 = $this->pdo->query("SELECT tags FROM issues WHERE id = 1");
        $this->assertEquals('editorial', $stmt1->fetchColumn());

        $stmt2 = $this->pdo->query("SELECT tags FROM issues WHERE id = 2");
        $this->assertEquals('dev', $stmt2->fetchColumn());

        // Simulate Rescan of Page 20 (/blog/post-2):
        // img-alt occurs on Page 20 -> should automatically resolve to 'editorial' via site-wide rule
        $rules = $this->tagRepo->getSiteTagRules(1);
        $resolvedTagsImg = TagRepository::resolveTagsForOccurrence(
            rules: $rules,
            pageUrl: 'https://example.com/blog/post-2',
            matchHash: $hashA,
            selector: 'img.avatar',
            issueCode: 'img-alt'
        );
        $this->assertEquals(['editorial'], $resolvedTagsImg);

        // color-contrast occurs on Page 20 -> should NOT resolve to 'dev' because rule was page-specific to post-1
        $resolvedTagsColor = TagRepository::resolveTagsForOccurrence(
            rules: $rules,
            pageUrl: 'https://example.com/blog/post-2',
            matchHash: $hashB,
            selector: '.footer-link',
            issueCode: 'color-contrast'
        );
        $this->assertEmpty($resolvedTagsColor);
    }

    public function testGetAllViolationsWithCustomTagFilter(): void
    {
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, message, wcag_criteria, status, source_type, tags) 
                          VALUES (1, 10, 'rule-editorial', 'Editorial error', 'wcag111a', 'active', 'static', 'editorial')");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, message, wcag_criteria, status, source_type, tags) 
                          VALUES (2, 10, 'rule-dev', 'Dev bug', 'wcag143aa', 'active', 'static', 'dev')");
        $this->pdo->exec("INSERT INTO issues (id, page_id, code, message, wcag_criteria, status, source_type, tags) 
                          VALUES (3, 10, 'rule-untagged', 'Untagged item', 'wcag211a', 'active', 'static', NULL)");

        // Filter by 'editorial'
        $resEditorial = $this->violationRepo->getAllViolations(1, [], 'total_count', 'DESC', ['editorial']);
        $this->assertCount(1, $resEditorial);
        $this->assertEquals('rule-editorial', $resEditorial[0]['code']);

        // Filter by 'dev'
        $resDev = $this->violationRepo->getAllViolations(1, [], 'total_count', 'DESC', ['dev']);
        $this->assertCount(1, $resDev);
        $this->assertEquals('rule-dev', $resDev[0]['code']);

        // Filter by '_untagged'
        $resUntagged = $this->violationRepo->getAllViolations(1, [], 'total_count', 'DESC', ['_untagged']);
        $this->assertCount(1, $resUntagged);
        $this->assertEquals('rule-untagged', $resUntagged[0]['code']);

        // Filter by multiple: editorial + dev
        $resBoth = $this->violationRepo->getAllViolations(1, [], 'total_count', 'DESC', ['editorial', 'dev']);
        $this->assertCount(2, $resBoth);
    }
}
