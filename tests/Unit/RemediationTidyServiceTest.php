<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\RemediationTidyService;
use PDO;

class RemediationTidyServiceTest extends TestCase {
    private Database $db;
    private PDO $pdo;
    private RemediationTidyService $service;

    protected function setUp(): void {
        $this->db = new Database(':memory:');
        $this->pdo = $this->db->getPdo();

        $this->pdo->exec("
            CREATE TABLE sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL
            );

            CREATE TABLE remediation_rules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                scope TEXT NOT NULL DEFAULT 'instance',
                match_hash TEXT NOT NULL,
                page_url TEXT,
                issue_code TEXT,
                new_status TEXT NOT NULL,
                justification TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
        ");

        $this->pdo->exec("
            INSERT INTO sites (id, name) VALUES (1, 'Test Site 1'), (2, 'George Shopify Store');

            -- 1. Legacy third_party mentioning JudgeMe
            INSERT INTO remediation_rules (id, site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES (1, 2, 'site', 'h1', NULL, 'frame-title', 'third_party', 'JudgeMe form');

            -- 2. Legacy third_party mentioning Shopify
            INSERT INTO remediation_rules (id, site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES (2, 2, 'site', 'h2', NULL, 'landmark-one-main', 'third_party', 'Shopify template');

            -- 3. Non-a11y brand value rule marked wont_fix
            INSERT INTO remediation_rules (id, site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES (3, 2, 'instance', 'h3', 'https://george.co.uk', 'brand-value-joy', 'wont_fix', 'Not relevant');

            -- 4. Profanity check marked disproportionate_burden
            INSERT INTO remediation_rules (id, site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES (4, 2, 'page', 'h4', 'https://george.co.uk/blog', 'coga-profane', 'disproportionate_burden', 'Artistic expression');

            -- 5. True accessibility barrier marked legacy wont_fix
            INSERT INTO remediation_rules (id, site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES (5, 2, 'site', 'h5', NULL, 'pdf-untagged', 'wont_fix', 'Costly to remediate archives');

            -- 6. Already clean rule
            INSERT INTO remediation_rules (id, site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES (6, 2, 'site', 'h6', NULL, 'color-contrast', 'disproportionate_burden', '[JudgeMe Product Reviews] Star ratings contrast');
        ");

        $this->service = new RemediationTidyService($this->db);
    }

    public function testAnalyzeDetectsRequiredModifications(): void {
        $changes = $this->service->analyze(2);

        // Rule 6 is clean, so 5 changes expected
        $this->assertCount(5, $changes);

        $changesById = [];
        foreach ($changes as $c) {
            $changesById[$c['id']] = $c;
        }

        // Rule 1: JudgeMe vendor tag added
        $this->assertEquals('[JudgeMe Product Reviews] Form', $changesById[1]['new_justification']);
        $this->assertEquals('third_party', $changesById[1]['new_status']);

        // Rule 2: Shopify vendor tag added
        $this->assertEquals('[Shopify Core / Platform] Template', $changesById[2]['new_justification']);

        // Rule 3: Brand value reclassified to accepted_risk
        $this->assertEquals('accepted_risk', $changesById[3]['new_status']);

        // Rule 4: coga-profane reclassified to accepted_risk
        $this->assertEquals('accepted_risk', $changesById[4]['new_status']);

        // Rule 5: Accessibility wont_fix upgraded to disproportionate_burden
        $this->assertEquals('disproportionate_burden', $changesById[5]['new_status']);
    }

    public function testApplyExecutesUpdatesInDatabase(): void {
        $result = $this->service->apply(2);

        $this->assertTrue($result['success']);
        $this->assertEquals(5, $result['count']);

        // Re-analyzing should return 0 pending changes
        $pending = $this->service->analyze(2);
        $this->assertEmpty($pending);

        // Verify updated row in DB
        $stmt = $this->pdo->query("SELECT new_status, justification FROM remediation_rules WHERE id = 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->assertStringStartsWith('[JudgeMe Product Reviews]', $row['justification']);
    }

    public function testUpdateSingleAndApplyApproved(): void {
        // Test updateSingle
        $ok = $this->service->updateSingle(1, 'third_party', '[JudgeMe Product Reviews] User approved test');
        $this->assertTrue($ok);
        $stmt = $this->pdo->query("SELECT justification FROM remediation_rules WHERE id = 1");
        $this->assertEquals('[JudgeMe Product Reviews] User approved test', $stmt->fetchColumn());

        // Test applyApproved batch
        $batch = [
            ['id' => 2, 'status' => 'third_party', 'justification' => '[Shopify Core / Platform] Custom theme approved'],
            ['id' => 3, 'status' => 'accepted_risk', 'justification' => 'Approved internal accepted risk']
        ];
        $count = $this->service->applyApproved($batch);
        $this->assertEquals(2, $count);

        $stmt2 = $this->pdo->query("SELECT justification FROM remediation_rules WHERE id = 2");
        $this->assertEquals('[Shopify Core / Platform] Custom theme approved', $stmt2->fetchColumn());
    }

    public function testDeleteRuleAndBatch(): void {
        // Set up pages and issues to verify status restoration
        $this->pdo->exec("
            CREATE TABLE pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                url TEXT NOT NULL
            );
            CREATE TABLE issues (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL,
                match_hash TEXT,
                selector TEXT,
                status TEXT NOT NULL
            );

            INSERT INTO pages (id, site_id, url) VALUES (10, 2, 'https://george.co.uk');
            INSERT INTO issues (id, page_id, match_hash, selector, status) 
            VALUES (101, 10, 'h1', NULL, 'third_party'),
                   (102, 10, 'h2', NULL, 'third_party');
        ");

        // Delete single rule 1
        $ok = $this->service->deleteRule(1);
        $this->assertTrue($ok);

        // Rule 1 should be gone
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM remediation_rules WHERE id = 1");
        $this->assertEquals(0, (int)$stmt->fetchColumn());

        // Issue 101 should be restored to 'active'
        $stmt = $this->pdo->query("SELECT status FROM issues WHERE id = 101");
        $this->assertEquals('active', $stmt->fetchColumn());

        // Delete batch with rule 2
        $deleted = $this->service->deleteBatch([2]);
        $this->assertEquals(1, $deleted);

        // Issue 102 should now be 'active'
        $stmt = $this->pdo->query("SELECT status FROM issues WHERE id = 102");
        $this->assertEquals('active', $stmt->fetchColumn());
    }
}
