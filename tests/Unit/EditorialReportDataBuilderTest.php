<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\EditorialReportDataBuilder;
use PDO;

class EditorialReportDataBuilderTest extends TestCase {
    private Database $db;
    private PDO $pdo;
    private EditorialReportDataBuilder $builder;
    private int $siteId;

    protected function setUp(): void {
        $this->db = new Database(':memory:');
        $this->pdo = $this->db->getPdo();
        $this->builder = new EditorialReportDataBuilder($this->db);

        $this->pdo->exec("
            CREATE TABLE sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                base_url TEXT NOT NULL,
                org_name TEXT DEFAULT ''
            );

            CREATE TABLE pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                url TEXT NOT NULL,
                og_details TEXT,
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
        ");

        $this->pdo->exec("INSERT INTO sites (name, base_url, org_name) VALUES ('Sample Shop', 'https://sampleshop.co.uk', 'Sample Brand Ltd');");
        $this->siteId = (int)$this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO pages (site_id, url, og_details) VALUES ({$this->siteId}, 'https://sampleshop.co.uk/products/mug', '{\"title\":\"Ceramic Mug\"}');");
        $this->pdo->exec("INSERT INTO pages (site_id, url, og_details) VALUES ({$this->siteId}, 'https://sampleshop.co.uk/about', '{\"title\":\"About Us\"}');");

        // Insert issues: 1 technical (color-contrast), 4 editorial (image-alt, coga-readability, coga-ambiguous-link, og-missing-description)
        $this->pdo->exec("
            INSERT INTO issues (page_id, code, type, message, context, selector, wcag_criteria, source_type, status, match_hash)
            VALUES 
            (1, 'color-contrast', 'error', 'Low contrast on text', '<p>Hello</p>', 'p', 'wcag143aa', 'axe', 'active', 'hash_tech_1'),
            (1, 'image-alt', 'error', 'Image missing alt text', '<img src=\"mug.jpg\">', 'img.product', 'wcag111a', 'axe', 'active', 'hash_edit_1'),
            (1, 'coga-readability', 'warning', 'Sentence reading level too high', 'This is an excessively long and complicated sentence that requires advanced vocabulary.|||Complex sentence structure|||{}', 'p.desc', 'wcag315aaa', 'content', 'active', 'hash_edit_2'),
            (1, 'coga-ambiguous-link', 'warning', 'Ambiguous link text', '<a href=\"/more\">Read More</a>', 'a.read-more', 'wcag244a', 'coga', 'active', 'hash_edit_3'),
            (2, 'og-missing-description', 'warning', 'Missing open graph description', 'meta', 'head > meta', 'seo', 'metadata', 'active', 'hash_edit_4');
        ");
    }

    public function testIsEditorialIssue(): void {
        $this->assertTrue($this->builder->isEditorialIssue('image-alt', 'axe'));
        $this->assertTrue($this->builder->isEditorialIssue('coga-readability', 'content'));
        $this->assertTrue($this->builder->isEditorialIssue('coga-ambiguous-link', 'coga'));
        $this->assertTrue($this->builder->isEditorialIssue('coga_g3_wall_of_text', 'coga'));
        $this->assertTrue($this->builder->isEditorialIssue('document-title', 'axe'));
        $this->assertTrue($this->builder->isEditorialIssue('og-missing-description', 'metadata'));

        // Subjective brand values and technical issues should return false
        $this->assertFalse($this->builder->isEditorialIssue('brand-value-sustainability', 'values'));
        $this->assertFalse($this->builder->isEditorialIssue('values-non-inclusive-term', 'values'));
        $this->assertFalse($this->builder->isEditorialIssue('color-contrast', 'axe'));
        $this->assertFalse($this->builder->isEditorialIssue('focus-invisible', 'heuristic'));
        $this->assertFalse($this->builder->isEditorialIssue('unminified-javascript', 'lighthouse'));
    }

    public function testCategorizeIssue(): void {
        $this->assertEquals('media_and_alt_text', $this->builder->categorizeIssue('image-alt', 'axe'));
        $this->assertEquals('readability_and_plain_english', $this->builder->categorizeIssue('coga-readability', 'content'));
        $this->assertEquals('links_and_navigation', $this->builder->categorizeIssue('coga-ambiguous-link', 'coga'));
        $this->assertEquals('cognitive_and_structure', $this->builder->categorizeIssue('coga_g3_wall_of_text', 'coga'));
        $this->assertEquals('titles_and_metadata', $this->builder->categorizeIssue('document-title', 'axe'));
        $this->assertNull($this->builder->categorizeIssue('brand-value-quality', 'values'));
    }

    public function testBuildFiltersOutTechnicalIssuesAndGroupsEditorial(): void {
        $data = $this->builder->build($this->siteId);

        $this->assertEquals('Sample Shop', $data['site_name']);
        $this->assertEquals('Sample Brand Ltd', $data['org_name']);
        $this->assertEquals(4, $data['total_editorial_issues']); // color-contrast ignored
        $this->assertEquals(2, $data['affected_pages_count']);

        // Check category breakdown
        $this->assertEquals(1, $data['category_counts']['media_and_alt_text']);
        $this->assertEquals(1, $data['category_counts']['readability_and_plain_english']);
        $this->assertEquals(1, $data['category_counts']['links_and_navigation']);
        $this->assertEquals(1, $data['category_counts']['titles_and_metadata']);
        $this->assertEquals(0, $data['category_counts']['cognitive_and_structure']);

        // Check quick wins
        $this->assertGreaterThan(0, count($data['quick_wins']));

        // Verify snippet extraction
        $readabilityItem = null;
        foreach ($data['items'] as $item) {
            if ($item['code'] === 'coga-readability') {
                $readabilityItem = $item;
                break;
            }
        }
        $this->assertNotNull($readabilityItem);
        $this->assertStringContainsString('This is an excessively long and complicated sentence', $readabilityItem['current_text']);
        $this->assertNotEmpty($readabilityItem['guidance']);
    }

    public function testToCsvProducesBomAndHeaders(): void {
        $data = $this->builder->build($this->siteId);
        $csv = $this->builder->toCsv($data);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Issue ID', $csv);
        $this->assertStringContainsString('Page Title', $csv);
        $this->assertStringContainsString('Ceramic Mug', $csv);
        $this->assertStringContainsString('Read More', $csv);
    }

    public function testToJson(): void {
        $data = $this->builder->build($this->siteId);
        $json = $this->builder->toJson($data);

        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->assertEquals(4, $decoded['total_editorial_issues']);
    }

    public function testExtractSnippetHandlesIframesAndUnclosedTagsDefensively(): void {
        // Iframe with attributes
        $iframeContext = '<iframe id="merchantwidgetiframe" src="https://www.google.com/widget" style="position: absolute; ...">';
        $iframeSnippet = $this->builder->extractSnippet($iframeContext, 'Frame missing name');
        $this->assertStringNotContainsString('<iframe', $iframeSnippet);
        $this->assertStringContainsString('Embedded Frame [iframe]', $iframeSnippet);
        $this->assertStringContainsString('https://www.google.com/widget', $iframeSnippet);

        // Spotify iframe
        $spotify = '<iframe src="https://open.spotify.com/embed/track/123" width="100%" height="352"></iframe>';
        $spotifySnippet = $this->builder->extractSnippet($spotify, 'Frame title');
        $this->assertStringNotContainsString('<iframe', $spotifySnippet);
        $this->assertStringContainsString('open.spotify.com', $spotifySnippet);

        // Cut off image tag
        $cutOffImg = '<img src="https://cdn.shopify.com/banner.jpg" class="hero';
        $imgSnippet = $this->builder->extractSnippet($cutOffImg, 'Image alt');
        $this->assertStringNotContainsString('<img', $imgSnippet);
        $this->assertStringContainsString('banner.jpg', $imgSnippet);
    }

    public function testEscapeForHtmlAndMarkdown(): void {
        $raw = [
            'selector' => 'p:nth-child(3) > iframe',
            'title' => 'Art & Design <Special Edition>',
            'text_with_pipes' => 'Col1 | Col2'
        ];

        $htmlEscaped = $this->builder->escapeForHtml($raw);
        $this->assertEquals('p:nth-child(3) &gt; iframe', $htmlEscaped['selector']);
        $this->assertEquals('Art &amp; Design &lt;Special Edition&gt;', $htmlEscaped['title']);

        $mdEscaped = $this->builder->escapeForMarkdown($raw);
        $this->assertEquals('Col1 \| Col2', $mdEscaped['text_with_pipes']);
    }

    public function testTemplateRendering(): void {
        $data = $this->builder->build($this->siteId);
        $this->assertNotEmpty($data['pages']);
        $this->assertEquals(1, $data['pages'][0]['page_index']);
        $this->assertArrayHasKey('categories', $data['pages'][0]);
        $this->assertNotEmpty($data['pages'][0]['categories']);

        $renderer = new \App\TemplateRenderer(__DIR__ . '/../../templates');

        $htmlData = $this->builder->escapeForHtml($data);
        $html = $renderer->render('editorial_report.html', $htmlData);
        $this->assertStringContainsString('Content & Editorial Remediation Report', $html);
        $this->assertStringContainsString('Sample Shop', $html);
        $this->assertStringContainsString('Ceramic Mug', $html);
        $this->assertStringContainsString('Read More', $html);
        // Verify document-centric structure elements
        $this->assertStringContainsString('Table of Contents', $html);
        $this->assertStringContainsString('toc-section', $html);
        $this->assertStringContainsString('page-worksheet', $html);
        $this->assertStringContainsString('issue-entry', $html);
        $this->assertStringContainsString('checkbox-symbol', $html);
        $this->assertStringContainsString('editorial-action', $html);

        $mdData = $this->builder->escapeForMarkdown($data);
        $md = $renderer->render('editorial_report.md', $mdData);
        $this->assertStringContainsString('# Content & Editorial Remediation Report: Sample Shop', $md);
        $this->assertStringContainsString('### 1.', $md);
        $this->assertStringContainsString('##### [ ]', $md);
        $this->assertStringContainsString('Ceramic Mug', $md);
        $this->assertStringContainsString('Read More', $md);
    }
}

