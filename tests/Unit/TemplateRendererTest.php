<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\TemplateRenderer;

class TemplateRendererTest extends TestCase {
    private TemplateRenderer $renderer;

    protected function setUp(): void {
        parent::setUp();
        $this->renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    }

    public function testRendersNestedConditionalsCorrectly(): void {
        $tempDir = sys_get_temp_dir();
        $tempTemplate = tempnam($tempDir, 'tpl_');
        $filename = basename($tempTemplate);

        $templateContent = '{{#if outer}}OUTER_START [{{#if inner}}INNER: {{inner_val}}{{/if}}] OUTER_END{{/if}}';
        file_put_contents($tempTemplate, $templateContent);

        $renderer = new TemplateRenderer($tempDir);

        // Both true
        $outBoth = $renderer->render($filename, ['outer' => true, 'inner' => true, 'inner_val' => 'Hello']);
        $this->assertEquals('OUTER_START [INNER: Hello] OUTER_END', $outBoth);

        // Outer true, inner false
        $outOuterOnly = $renderer->render($filename, ['outer' => true, 'inner' => false, 'inner_val' => 'Hello']);
        $this->assertEquals('OUTER_START [] OUTER_END', $outOuterOnly);

        // Outer false
        $outNone = $renderer->render($filename, ['outer' => false, 'inner' => true, 'inner_val' => 'Hello']);
        $this->assertEquals('', $outNone);

        @unlink($tempTemplate);
    }

    public function testRendersNestedInvertedConditionalsCorrectly(): void {
        $tempDir = sys_get_temp_dir();
        $tempTemplate = tempnam($tempDir, 'tpl_');
        $filename = basename($tempTemplate);

        $templateContent = '{{#if outer}}OUTER {{^disabled}}ENABLED: {{val}}{{/if}}{{/if}}';
        file_put_contents($tempTemplate, $templateContent);

        $renderer = new TemplateRenderer($tempDir);

        $out = $renderer->render($filename, ['outer' => true, 'disabled' => false, 'val' => 'Active']);
        $this->assertEquals('OUTER ENABLED: Active', $out);

        $outDisabled = $renderer->render($filename, ['outer' => true, 'disabled' => true, 'val' => 'Active']);
        $this->assertEquals('OUTER ', $outDisabled);

        @unlink($tempTemplate);
    }

    public function testAccessibilityStatementTemplatesHaveNoStrayPlaceholders(): void {
        $data = [
            'site_name' => "George's Shopify site",
            'site_url' => 'https://georginawestley.co.uk/',
            'org_name' => "George's Studio",
            'has_contact_details' => true,
            'has_contact_name' => true,
            'contact_name' => 'Georgina Westley',
            'has_email' => true,
            'contact_email' => 'georgina@georginawestley.co.uk',
            'has_phone' => false,
            'has_address' => false,
            'has_social' => false,
            'response_days' => '14',
            'date_prepared' => '30 October 2026',
            'date_reviewed' => '30 October 2026',
            'date_tested' => '30 October 2026',
            'total_pages_scanned' => '10',
            'accessibility_score' => '92',
            'compliance_status' => 'partially compliant',
            'standard_name' => 'WCAG 2.2 AA',
        ];

        $html = $this->renderer->render('statement.html', $data);
        $this->assertStringNotContainsString('{{#if', $html, 'Found unrendered {{#if in statement.html');
        $this->assertStringNotContainsString('{{/if}}', $html, 'Found unrendered {{/if}} in statement.html');
        $this->assertStringNotContainsString('{{^', $html, 'Found unrendered {{^ in statement.html');
        $this->assertStringContainsString('Contact:</strong> Georgina Westley', $html);
        $this->assertStringContainsString('mailto:georgina@georginawestley.co.uk', $html);
        $this->assertStringContainsString('within <strong>14 days</strong>', $html);

        $md = $this->renderer->render('statement.md', $data);
        $this->assertStringNotContainsString('{{#if', $md, 'Found unrendered {{#if in statement.md');
        $this->assertStringNotContainsString('{{/if}}', $md, 'Found unrendered {{/if}} in statement.md');
        $this->assertStringNotContainsString('{{^', $md, 'Found unrendered {{^ in statement.md');
        $this->assertStringContainsString('* **Contact:** Georgina Westley', $md);
        $this->assertStringContainsString('[georgina@georginawestley.co.uk](mailto:georgina@georginawestley.co.uk)', $md);
        $this->assertStringContainsString('within **14 days**', $md);
    }
}
