<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\StatementDataBuilder;
use App\TemplateRenderer;
use PDO;

class StatementDataBuilderTest extends TestCase {
    private Database $db;
    private PDO $pdo;
    private StatementDataBuilder $builder;
    private int $siteId;

    protected function setUp(): void {
        $this->db = new Database(':memory:');
        $this->pdo = $this->db->getPdo();
        $this->builder = new StatementDataBuilder($this->db);

        // Build test schema
        $this->pdo->exec("
            CREATE TABLE sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                base_url TEXT NOT NULL,
                org_name TEXT DEFAULT '',
                statement_contact_email TEXT DEFAULT '',
                statement_contact_phone TEXT DEFAULT '',
                statement_response_days TEXT DEFAULT '14',
                statement_feedback_contact TEXT DEFAULT '',
                statement_fix_date TEXT DEFAULT '',
                target_version TEXT DEFAULT '2.2',
                target_level TEXT DEFAULT 'AA',
                last_scan_date DATETIME
            );

            CREATE TABLE pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                url TEXT NOT NULL,
                title TEXT,
                status TEXT DEFAULT 'completed'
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
                match_hash TEXT
            );

            CREATE TABLE remediation_rules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                scope TEXT NOT NULL,
                match_hash TEXT NOT NULL,
                page_url TEXT,
                issue_code TEXT,
                new_status TEXT NOT NULL,
                justification TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE wcag_definitions (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                level TEXT NOT NULL,
                description TEXT
            );
        ");

        // Insert sample site
        $stmt = $this->pdo->prepare("
            INSERT INTO sites (name, base_url, org_name, statement_contact_email, statement_contact_phone, statement_response_days, statement_fix_date, target_version, target_level)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            'Sample University',
            'https://sample.edu',
            'Sample University Higher Education Trust',
            'accessibility@sample.edu',
            '01234 567890',
            '7',
            '31 December 2026',
            '2.2',
            'AA'
        ]);
        $this->siteId = (int)$this->pdo->lastInsertId();

        // Insert sample pages
        $this->pdo->exec("
            INSERT INTO pages (site_id, url, title) VALUES ({$this->siteId}, 'https://sample.edu/', 'Home');
            INSERT INTO pages (site_id, url, title) VALUES ({$this->siteId}, 'https://sample.edu/about', 'About Us');
            INSERT INTO pages (site_id, url, title) VALUES ({$this->siteId}, 'https://sample.edu/contact', 'Contact');
        ");

        // Insert WCAG Definitions
        $this->pdo->exec("
            INSERT INTO wcag_definitions (id, name, level, description) VALUES ('wcag111a', 'Non-text Content', 'A', 'All non-text content has text alternative');
            INSERT INTO wcag_definitions (id, name, level, description) VALUES ('wcag143aa', 'Contrast (Minimum)', 'AA', 'Visual presentation of text has a contrast ratio of at least 4.5:1');
            INSERT INTO wcag_definitions (id, name, level, description) VALUES ('wcag211a', 'Keyboard', 'A', 'All functionality is operable through a keyboard interface');
        ");
    }

    public function testBuildFullyCompliantSite() {
        $data = $this->builder->build($this->siteId);

        $this->assertEquals('Sample University', $data['site_name']);
        $this->assertEquals('Sample University Higher Education Trust', $data['org_name']);
        $this->assertEquals('fully compliant', $data['compliance_status']);
        $this->assertTrue($data['is_fully_compliant']);
        $this->assertFalse($data['has_non_compliance']);
        $this->assertFalse($data['has_disproportionate_burden']);
        $this->assertFalse($data['has_out_of_scope']);
        $this->assertEquals(3, $data['total_pages_scanned']);
    }

    public function testBuildWithActiveNonComplianceAndExemptions() {
        // Insert active static issue
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'img-alt-missing', 'error', 'Image missing alt text', 'wcag111a', 'static', 'active');
            
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (2, 'img-alt-missing', 'error', 'Image missing alt text', 'wcag111a', 'static', 'active');
        ");

        // Insert NLP issue (should be EXCLUDED from accessibility statement)
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'nlp-readability-hard', 'warning', 'Text is complex', '', 'content', 'active');
        ");

        // Insert remediation rule: wont_fix (disproportionate burden)
        $this->pdo->exec("
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'hash_wontfix', NULL, 'pdf-untagged', 'wont_fix', 'Historic PDF archives disproportionate cost to remediate.');
        ");

        // Insert remediation rule: third_party (statutory exemption)
        $this->pdo->exec("
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'page', 'hash_3rdparty', 'https://sample.edu/contact', 'google-map-embed', 'third_party', 'Embedded third-party interactive map widget.');
        ");

        $data = $this->builder->build($this->siteId);

        $this->assertEquals('partially compliant', $data['compliance_status']);
        $this->assertTrue($data['has_non_compliance']);
        $this->assertEquals(1, $data['non_compliance_count']); // Only img-alt-missing, nlp is excluded!
        $this->assertEquals('img-alt-missing', $data['non_compliance_items'][0]['code']);
        $this->assertEquals(2, $data['non_compliance_items'][0]['total_instances']);
        $this->assertEquals(2, $data['non_compliance_items'][0]['page_count']);

        // Check Disproportionate Burden
        $this->assertTrue($data['has_disproportionate_burden']);
        $this->assertEquals(1, $data['disproportionate_burden_count']);
        $this->assertEquals('pdf-untagged', $data['disproportionate_burden_items'][0]['code']);
        $this->assertStringContainsString('Historic PDF archives', $data['disproportionate_burden_items'][0]['justification']);

        // Check Third Party
        $this->assertTrue($data['has_out_of_scope']);
        $this->assertTrue($data['has_third_party']);
        $this->assertEquals(1, $data['third_party_count']);
        $this->assertEquals('google-map-embed', $data['third_party_items'][0]['code']);

        // Check Template Rendering
        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);
        $this->assertStringContainsString('Accessibility Statement for Sample University', $html);
        $this->assertStringContainsString('partially compliant', $html);
        $this->assertStringContainsString('Disproportionate Burden', $html);
        $this->assertStringContainsString('Third-Party Systems', $html);

        $md = $renderer->render('statement.md', $data);
        $this->assertStringContainsString('# Accessibility statement for Sample University', $md);
        $this->assertStringContainsString('partially compliant', $md);
    }
}
