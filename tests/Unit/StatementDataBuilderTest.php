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
                statement_contact_name TEXT DEFAULT '',
                statement_contact_email TEXT DEFAULT '',
                statement_contact_phone TEXT DEFAULT '',
                statement_contact_address TEXT DEFAULT '',
                statement_contact_social TEXT DEFAULT '',
                statement_response_days TEXT DEFAULT '14',
                statement_feedback_contact TEXT DEFAULT '',
                statement_fix_date TEXT DEFAULT '',
                statement_approved_by TEXT DEFAULT '',
                statement_approver_role TEXT DEFAULT '',
                statement_approver_org TEXT DEFAULT '',
                statement_assessment_approach TEXT DEFAULT '',
                statement_tech_spec TEXT DEFAULT '',
                target_version TEXT DEFAULT '2.2',
                target_level TEXT DEFAULT 'AA',
                last_scan_date DATETIME,
                statement_assess_manual INTEGER DEFAULT 0,
                statement_review_date TEXT DEFAULT '',
                statement_org_type TEXT DEFAULT 'public_sector',
                statement_include_appendix INTEGER DEFAULT 1,
                statement_show_rule_codes INTEGER DEFAULT 0,
                content_ignore_ugc INTEGER DEFAULT 0,
                content_exclude_selectors TEXT DEFAULT NULL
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

    public function testBuildWithCustomGovernanceAndContactPiiConfig() {
        $this->pdo->exec("
            UPDATE sites SET
                statement_approved_by = 'Alex Taylor',
                statement_approver_role = 'Chief Executive',
                statement_approver_org = 'Acme Corporation',
                statement_contact_name = 'Digital Accessibility Lead',
                statement_contact_email = 'accessibility@example.com',
                statement_contact_phone = '+44 (0)20 7946 0123',
                statement_contact_address = '100 High Street, London, EC1A 1BB',
                statement_contact_social = '@AcmeGlobal',
                statement_response_days = '5',
                statement_fix_date = '7 April 2027',
                statement_assessment_approach = 'Independent third-party expert audit coupled with continuous automated regression monitoring.',
                statement_tech_spec = 'HTML, CSS, WAI-ARIA, ECMAScript, SVG'
            WHERE id = {$this->siteId}
        ");

        $data = $this->builder->build($this->siteId);

        $this->assertEquals('Alex Taylor', $data['approved_by']);
        $this->assertEquals('Chief Executive', $data['approver_role']);
        $this->assertEquals('Acme Corporation', $data['approver_org']);
        $this->assertTrue($data['has_approver_role']);

        $this->assertEquals('Digital Accessibility Lead', $data['contact_name']);
        $this->assertEquals('accessibility@example.com', $data['contact_email']);
        $this->assertEquals('+44 (0)20 7946 0123', $data['contact_phone']);
        $this->assertEquals('100 High Street, London, EC1A 1BB', $data['contact_address']);
        $this->assertEquals('@AcmeGlobal', $data['contact_social']);
        $this->assertEquals('5', $data['response_days']);
        $this->assertEquals('7 April 2027', $data['fix_date']);
        $this->assertTrue($data['has_contact_name']);
        $this->assertTrue($data['has_phone']);
        $this->assertTrue($data['has_address']);
        $this->assertTrue($data['has_social']);

        $this->assertStringContainsString('Independent third-party expert audit', $data['assessment_approach']);
        $this->assertEquals(5, count($data['tech_spec_items']));
        $this->assertEquals('ECMAScript', $data['tech_spec_items'][3]['name']);

        // Check HTML Rendering
        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);

        $this->assertStringContainsString('Alex Taylor', $html);
        $this->assertStringContainsString('Chief Executive', $html);
        $this->assertStringContainsString('Digital Accessibility Lead', $html);
        $this->assertStringContainsString('100 High Street, London, EC1A 1BB', $html);
        $this->assertStringContainsString('@AcmeGlobal', $html);
        $this->assertStringContainsString('5 days', $html);
        $this->assertStringContainsString('Independent third-party expert audit', $html);
        $this->assertStringContainsString('ECMAScript', $html);

        // Check Markdown Rendering
        $md = $renderer->render('statement.md', $data);
        $this->assertStringContainsString('**Alex Taylor** – *Chief Executive*', $md);
        $this->assertStringContainsString('100 High Street, London, EC1A 1BB', $md);
        $this->assertStringContainsString('@AcmeGlobal', $md);
        $this->assertStringContainsString('**5 days**', $md);
        $this->assertStringContainsString('Independent third-party expert audit', $md);
    }

    public function testIssueMessageHtmlSanitizationAndAppendix2() {
        // Test base URL with sitemap suffix
        $this->pdo->exec("
            UPDATE sites SET base_url = 'https://example.org/sitemap.xml' WHERE id = {$this->siteId};
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'COGA_G2_MULTIPLE_H1', 'error', 'Multiple <h1> elements found (2). There should ideally be only one main heading per page.', 'coga-readability', 'coga', 'active');
        ");

        $data = $this->builder->build($this->siteId);

        // Verify clean Base URL
        $this->assertEquals('https://example.org', $data['site_url']);

        // Verify sanitized title without raw <h1> breaking formatting
        $item = $data['non_compliance_items'][0];
        $this->assertStringNotContainsString('<h1>', $item['title']);
        $this->assertEquals('1.3.1: Info and Relationships', $item['success_criteria']);
        $this->assertEquals('AA', $item['conformance']);

        // Verify Appendix 2 Breakdown
        $this->assertNotEmpty($data['engine_breakdown_items']);
        $this->assertEquals('Static Accessibility (axe-core WCAG)', $data['engine_breakdown_items'][0]['name']);

        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);
        $this->assertStringContainsString('Appendix 2', $html);
        $this->assertStringContainsString('Smart Density Model', $html);

        $md = $renderer->render('statement.md', $data);
        $this->assertStringContainsString('## Appendix 2 – Accessibility score methodology & engine breakdown', $md);
    }

    public function testAppendix1EvaluationMethodsExemptionsAndManualTesting() {
        // Add a page, an active failing issue, and an exempted rule
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'focus-invisible', 'error', 'Keyboard focus indicator missing', 'wcag247aa', 'heuristic', 'active');

            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'rule-hash-1', '', 'video-caption', 'third_party', 'Hosted on YouTube player outside our control.');
        ");

        $data = $this->builder->build($this->siteId);
        $rows = $data['appendix_score_rows'];

        $this->assertNotEmpty($rows);

        // Find specific items in the score rows
        $manualItem = null;
        $failingItem = null;
        $exemptedItem = null;
        $passingItem = null;

        foreach ($rows as $row) {
            if ($row['score'] === 'Will require manual testing') {
                $manualItem = $row;
            }
            if ($row['success_criteria'] === '2.4.7: Focus Visible') {
                $failingItem = $row;
            }
            if ($row['success_criteria'] === '1.2.2: Captions (Prerecorded)') {
                $exemptedItem = $row;
            }
            if ($row['success_criteria'] === '2.4.2: Page Titled') {
                $passingItem = $row;
            }
        }

        // 1. Manual Testing Item verification
        $this->assertNotNull($manualItem);
        $this->assertEquals('Manual', $manualItem['status']);
        $this->assertEquals('status-manual', $manualItem['status_class']);
        $this->assertEquals('Will require manual testing', $manualItem['score']);
        $this->assertEquals('Manual Expert Evaluation', $manualItem['evaluation_method']);

        // 2. Failing Dynamic Heuristic Item verification
        $this->assertNotNull($failingItem);
        $this->assertEquals('Fail', $failingItem['status']);
        $this->assertEquals('status-fail', $failingItem['status_class']);
        $this->assertEquals('66.67/100', $failingItem['score']);
        $this->assertEquals('Dynamic Browser Interaction', $failingItem['evaluation_method']);

        // 3. Exempted Remediation Item verification
        $this->assertNotNull($exemptedItem);
        $this->assertEquals('Exempted', $exemptedItem['status']);
        $this->assertEquals('status-exempt', $exemptedItem['status_class']);
        $this->assertEquals('Exempted (Third Party)', $exemptedItem['score']);

        // 4. Passing Item verification
        $this->assertNotNull($passingItem);
        $this->assertEquals('Pass', $passingItem['status']);
        $this->assertEquals('status-pass', $passingItem['status_class']);
        $this->assertEquals('100/100', $passingItem['score']);

        // 5. Template Rendering verification
        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);
        $this->assertStringContainsString('Will require manual testing', $html);
        $this->assertStringContainsString('Exempted (Third Party)', $html);
        $this->assertStringContainsString('Dynamic Browser Interaction', $html);

        $md = $renderer->render('statement.md', $data);
        $this->assertStringContainsString('Will require manual testing', $md);
        $this->assertStringContainsString('Exempted (Third Party)', $md);
        $this->assertStringContainsString('Dynamic Browser Interaction', $md);
    }

    public function testHeuristicsStatusesInStatement() {
        // Insert a heuristic failure for pointer-gestures (WCAG 2.5.1 / 2.5.7)
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'pointer-gestures', 'heuristic', 'Interactive control requires multi-point drag gestures', 'wcag251a,wcag257aa', 'heuristic', 'active');
        ");

        $data = $this->builder->build($this->siteId);
        $rows = $data['appendix_score_rows'];

        $pointerGesturesItem = null;
        $draggingItem = null;

        foreach ($rows as $row) {
            if ($row['success_criteria'] === '2.5.1: Pointer Gestures') {
                $pointerGesturesItem = $row;
            }
            if ($row['success_criteria'] === '2.5.7: Dragging Movements') {
                $draggingItem = $row;
            }
        }

        $this->assertNotNull($pointerGesturesItem);
        $this->assertEquals('Dynamic Browser Interaction', $pointerGesturesItem['evaluation_method']);
        $this->assertEquals('Fail', $pointerGesturesItem['status']);

        $this->assertNotNull($draggingItem);
        $this->assertEquals('Dynamic Browser Interaction', $draggingItem['evaluation_method']);
        $this->assertEquals('Fail', $draggingItem['status']);

        // Verify it is also listed in Section 2 non-compliance items
        $nonComplianceCodes = array_column($data['non_compliance_items'], 'code');
        $this->assertContains('pointer-gestures', $nonComplianceCodes);
    }

    public function testStatementRecordsUgcExemptionWhenSiteSettingEnabled() {
        // Update site to enable UGC ignore and custom selectors
        $this->pdo->exec("
            UPDATE sites 
            SET content_ignore_ugc = 1, 
                 content_exclude_selectors = '.node-card, .comment-thread',
                 statement_show_rule_codes = 1
            WHERE id = {$this->siteId}
        ");

        $data = $this->builder->build($this->siteId);

        $this->assertTrue($data['content_ignore_ugc']);
        $this->assertEquals('.node-card, .comment-thread', $data['content_exclude_selectors']);
        $this->assertTrue($data['has_user_generated']);
        $this->assertTrue($data['has_out_of_scope']);

        $codes = array_column($data['user_generated_items'], 'code');
        $this->assertContains('UGC-EXEMPTION', $codes);
        $this->assertContains('CUSTOM-EXCLUSIONS', $codes);

        // Verify HTML rendering includes the section
        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);

        $this->assertStringContainsString('User-Generated and Archive Content', $html);
        $this->assertStringContainsString('UGC-EXEMPTION', $html);
        $this->assertStringContainsString('CUSTOM-EXCLUSIONS', $html);
    }

    public function testMetricsAndInfoIssuesAreExcludedFromStatement() {
        // Insert telemetry/metric info records that should NOT be in the accessibility statement
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'METRIC_COGA', 'info', '{\"issuesFound\":4}', 'neurodivergence', 'coga', 'active');
            
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'METRIC_UX', 'info', '{\"issuesFound\":2}', 'neurodivergence', 'heuristic', 'active');
        ");

        $data = $this->builder->build($this->siteId);

        $codes = array_column($data['non_compliance_items'], 'code');
        $this->assertNotContains('METRIC_COGA', $codes);
        $this->assertNotContains('METRIC_UX', $codes);

        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);
        $this->assertStringNotContainsString('{"issuesFound":4}', $html);
        $this->assertStringNotContainsString('METRIC_COGA', $html);
    }

    public function testNonComplianceIssuesAreSortedBySeverity() {
        // Insert Level AAA, Level AA, and Level A issues
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'coga-readability', 'warning', 'High reading level', '3.1.5', 'coga', 'active');

            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'color-contrast', 'error', 'Text contrast failure', '1.4.3', 'static', 'active');

            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'image-alt', 'error', 'Image missing alt', 'wcag111a', 'static', 'active');
        ");

        $data = $this->builder->build($this->siteId);
        $items = $data['non_compliance_items'];

        $this->assertGreaterThanOrEqual(3, count($items));
        // First item should be Level A
        $this->assertEquals('A', $items[0]['conformance']);
        // Second item should be Level AA
        $this->assertEquals('AA', $items[1]['conformance']);
    }

    public function testBrandAndSeoRulesAreExcludedFromExemptions() {
        // Insert non-accessibility remediation rules (brand values and SEO)
        $this->pdo->exec("
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'page', 'h_brand1', 'https://sample.edu/', 'brand-value-joy', 'wont_fix', 'Brand voice guidance');

            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'h_seo1', NULL, 'seo-missing-manifest', 'third_party', 'Shopify template lacks manifest');
        ");

        $data = $this->builder->build($this->siteId);

        $dispropCodes = array_column($data['disproportionate_burden_items'], 'code');
        $this->assertNotContains('brand-value-joy', $dispropCodes);

        $thirdPartyCodes = array_column($data['third_party_items'], 'code');
        $this->assertNotContains('seo-missing-manifest', $thirdPartyCodes);
    }

    public function testAppendix1ActiveFailureTakesPrecedenceOverSingleInstanceExemption() {
        // Insert an active failure for ambiguous link text across 2 pages
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (1, 'coga_heuristic_ambiguous_link', 'warning', 'Ambiguous link text', '2.4.4', 'coga', 'active');

            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES (2, 'coga_heuristic_ambiguous_link', 'warning', 'Ambiguous link text', '2.4.4', 'coga', 'active');
            
            -- Single instance exemption for a widget
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'instance', 'h_link_exempt', 'https://sample.edu/about', 'coga_heuristic_ambiguous_link', 'third_party', 'JudgeMe link');
        ");

        $data = $this->builder->build($this->siteId);
        $rows = $data['appendix_score_rows'];

        $linkRow = null;
        foreach ($rows as $row) {
            if ($row['success_criteria'] === '2.4.4: Link Purpose (In Context)') {
                $linkRow = $row;
                break;
            }
        }

        $this->assertNotNull($linkRow);
        // Active failure must NOT be marked "Exempted (Third Party)"
        $this->assertEquals('Fail', $linkRow['status']);
        $this->assertStringContainsString('33.33/100', $linkRow['score']);
        $this->assertStringContainsString('Partial Exemption', $linkRow['score']);
    }

    public function testAppendix2EngineWeightsAreDynamicWhenJourneysInactive() {
        $data = $this->builder->build($this->siteId);
        $items = $data['engine_breakdown_items'];

        // User journeys should NOT be present when site has no journeys configured
        $names = array_column($items, 'name');
        $this->assertNotContains('User Journeys (Interactive Flows)', $names);

        // Active engine weights should sum to 100%
        $totalWeight = 0;
        foreach ($items as $item) {
            $totalWeight += (int)rtrim($item['weight'], '%');
        }
        $this->assertEquals(100, $totalWeight);
    }

    public function testThirdPartyVendorAttributionIsParsedAndRendered() {
        $this->pdo->exec("
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'h_vendor_test', NULL, 'landmark-one-main', 'third_party', '[JudgeMe Product Reviews] Third-party review widget injects isolated landmark.');
        ");

        $data = $this->builder->build($this->siteId);
        $this->assertTrue($data['has_third_party']);
        
        $item = null;
        foreach ($data['third_party_items'] as $tp) {
            if ($tp['code'] === 'landmark-one-main') {
                $item = $tp;
                break;
            }
        }

        $this->assertNotNull($item);
        $this->assertEquals('JudgeMe Product Reviews', $item['vendor']);
        $this->assertEquals('Third-party review widget injects isolated landmark.', $item['justification']);

        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);
        $this->assertStringContainsString('JudgeMe Product Reviews', $html);
        $this->assertStringContainsString('&ndash;', $html);

        $md = $renderer->render('statement.md', $data);
        $this->assertStringContainsString('**JudgeMe Product Reviews**', $md);
    }

    public function testAcceptedRiskIsExcludedFromDisproportionateBurden() {
        $this->pdo->exec("
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'h_risk_test', NULL, 'target-size', 'accepted_risk', 'Internal commercial accepted risk for legacy footer icons.');
        ");

        $data = $this->builder->build($this->siteId);
        $dispropCodes = array_column($data['disproportionate_burden_items'], 'code');
        $this->assertNotContains('target-size', $dispropCodes);
    }

    public function testContactFallbackAndPrefixStrippingAndLegacyVendor() {
        // 1. Test legacy vendor auto-elevation (without [Vendor] bracket)
        $this->pdo->exec("
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'h_legacy_v', NULL, 'frame-title', 'third_party', 'JudgeMe review navigation');
            
            -- coga-profane should be excluded from disproportionate burden
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'h_profane', NULL, 'coga-profane', 'disproportionate_burden', 'Editorial slang');
        ");

        $data = $this->builder->build($this->siteId);
        
        // coga-profane not in disproportionate burden
        $dispropCodes = array_column($data['disproportionate_burden_items'], 'code');
        $this->assertNotContains('coga-profane', $dispropCodes);

        // legacy vendor auto-elevated
        $legacyItem = null;
        foreach ($data['third_party_items'] as $item) {
            if ($item['code'] === 'frame-title') {
                $legacyItem = $item;
                break;
            }
        }
        $this->assertNotNull($legacyItem);
        $this->assertEquals('JudgeMe Product Reviews', $legacyItem['vendor']);

        // 2. Test contact details fallback in templates when contact details are missing
        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $noContactData = $data;
        $noContactData['has_contact_details'] = false;
        $noContactData['has_email'] = false;
        $noContactData['has_phone'] = false;
        $noContactData['has_address'] = false;
        $noContactData['has_social'] = false;
        $noContactData['has_contact_name'] = false;
        $htmlNoContact = $renderer->render('statement.html', $noContactData);
        $this->assertStringContainsString('Please contact our customer support team', $htmlNoContact);

        // When contact details ARE present, it renders them
        $htmlWithContact = $renderer->render('statement.html', $data);
        $this->assertStringContainsString('accessibility@sample.edu', $htmlWithContact);
    }

    public function testPrivateSectorStatementRemovesPublicSectorBoilerplateAndIncludesSummary() {
        $this->pdo->exec("UPDATE sites SET statement_org_type = 'private' WHERE id = {$this->siteId}");
        $data = $this->builder->build($this->siteId);

        $this->assertTrue($data['is_private_sector']);
        $this->assertFalse($data['is_public_sector']);
        $this->assertNotEmpty($data['at_a_glance_summary']);

        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);

        $this->assertStringContainsString('At a glance:', $html);
        $this->assertStringContainsString('Known Limitations and Planned Improvements', $html);
        $this->assertStringContainsString('9. Escalation and further support', $html);
        $this->assertStringNotContainsString('Public Sector Bodies (Websites and Mobile Applications)', $html);
        $this->assertStringNotContainsString('Equality and Human Rights Commission (EHRC)', $html);
        $this->assertStringNotContainsString('Under Regulation 7', $html);
    }

    public function testStatementClampsReviewDateToAtLeastTestDate() {
        $this->pdo->exec("
            UPDATE sites
            SET last_scan_date = '2026-11-25 10:00:00',
                statement_review_date = '31 October 2026'
            WHERE id = {$this->siteId}
        ");

        $data = $this->builder->build($this->siteId);

        $this->assertEquals('25 November 2026', $data['date_tested']);
        $this->assertEquals('25 November 2026', $data['date_reviewed']);
    }

    public function testStatementHidesAppendicesAndRuleCodesWhenDisabled() {
        $this->pdo->exec("
            UPDATE sites
            SET statement_include_appendix = 0,
                statement_show_rule_codes = 0
            WHERE id = {$this->siteId}
        ");

        $this->pdo->exec("
            INSERT INTO remediation_rules (site_id, scope, match_hash, issue_code, new_status, justification)
            VALUES ({$this->siteId}, 'site', 'hash-rule', 'COGA_HEURISTIC_OVERLOADED_MENU', 'disproportionate_burden', 'Navigation menu is being simplified.')
        ");

        $data = $this->builder->build($this->siteId);
        $this->assertFalse($data['has_appendix']);
        $this->assertFalse($data['include_appendix']);

        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        $html = $renderer->render('statement.html', $data);

        $this->assertStringNotContainsString('id="appendix-1"', $html);
        $this->assertStringNotContainsString('id="appendix-2"', $html);
        $this->assertStringNotContainsString('(COGA_HEURISTIC_OVERLOADED_MENU)', $html);
    }

    public function testAppendix1SyncsTargetSizeAndConsistentNavigationWithSection6AndManualStatus() {
        $this->pdo->exec("
            UPDATE sites
            SET statement_assess_manual = 1
            WHERE id = {$this->siteId}
        ");

        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, wcag_criteria, source_type, status)
            VALUES
                (1, 'target-size', 'error', 'Target too small', '2.5.8', 'heuristic', 'active'),
                (1, 'coga_heuristic_overloaded_menu', 'error', 'Menu overloaded', '3.2.3', 'coga', 'active');
        ");

        $data = $this->builder->build($this->siteId);
        $rows = $data['appendix_score_rows'];

        $targetSizeRow = null;
        $navRow = null;
        $evaluatedManualRow = null;

        foreach ($rows as $row) {
            if ($row['success_criteria'] === '2.5.8: Target Size (Minimum)') {
                $targetSizeRow = $row;
            }
            if ($row['success_criteria'] === '3.2.3: Consistent Navigation') {
                $navRow = $row;
            }
            if ($row['score'] === 'Evaluated (Manual Expert Review)') {
                $evaluatedManualRow = $row;
            }
        }

        $this->assertNotNull($targetSizeRow);
        $this->assertEquals('Fail', $targetSizeRow['status']);
        $this->assertNotNull($navRow);
        $this->assertEquals('Fail', $navRow['status']);
        $this->assertNotNull($evaluatedManualRow);
    }
}
