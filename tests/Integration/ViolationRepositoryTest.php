<?php

namespace Tests\Integration;

use App\ViolationRepository;
use PDO;

class ViolationRepositoryTest extends DatabaseTestCase {
    private ViolationRepository $repository;

    protected function setUp(): void {
        parent::setUp();
        $this->repository = new ViolationRepository($this->pdo);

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
}
