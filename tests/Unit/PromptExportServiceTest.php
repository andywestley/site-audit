<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\PromptExportService;

class PromptExportServiceTest extends TestCase {
    private PromptExportService $service;

    protected function setUp(): void {
        $this->service = new PromptExportService();
    }

    public function testBuildPromptStaticContrastIssue() {
        $page = [
            'id' => 10,
            'site_id' => 2,
            'url' => 'https://example.com/shop',
            'title' => 'Shop Page',
            'last_checked' => '2026-09-16 08:30:00'
        ];

        $issue = [
            'id' => 101,
            'page_id' => 10,
            'code' => 'color-contrast',
            'message' => 'Element has insufficient color contrast',
            'selector' => 'header.header-wrapper > div.announcement-bar > p',
            'type' => 'error',
            'wcag_criteria' => '1.4.3,wcag2aa',
            'line_number' => 45,
            'source_type' => 'static',
            'shared_page_count' => 12,
            'shared_instance_count' => 12,
            'context' => '<p class="text-gray">Free shipping</p>|||Element has insufficient color contrast of 3.24 (foreground color: #767676, background color: #ffffff, font size: 14pt (18.66px), font weight: normal). Expected contrast ratio of 4.5:1|||{"fgColor":"#767676","bgColor":"#ffffff","ratio":3.24,"expectedRatio":4.5,"boundingBox":{"x":10,"y":20,"width":100,"height":30}}'
        ];

        $prompt = $this->service->buildPrompt($page, $issue, 'static');

        $this->assertEquals('Site Audit', $prompt['audit']['tool']);
        $this->assertEquals('static', $prompt['audit']['engine']);
        $this->assertNotEmpty($prompt['audit']['scannedAt']);
        $this->assertNotEmpty($prompt['audit']['exportedAt']);
        
        // Page
        $this->assertEquals('https://example.com/shop', $prompt['page']['url']);
        $this->assertEquals(10, $prompt['page']['pageId']);

        // Scope analysis
        $this->assertEquals('template', $prompt['scope']['type']);
        $this->assertEquals('high', $prompt['scope']['confidence']);
        $this->assertEquals(12, $prompt['scope']['sharedAcrossPages']['pageCount']);
        $this->assertEquals('global_component_or_theme_layout', $prompt['scope']['probableFileTarget']);
        $this->assertStringContainsString('shared template/component', $prompt['scope']['agentGuidance']);

        // Target
        $this->assertEquals('header.header-wrapper > div.announcement-bar > p', $prompt['target']['selector']);
        $this->assertContains('header.header-wrapper', $prompt['target']['domBreadcrumbs']);
        $this->assertEquals(10, $prompt['target']['boundingBox']['x']);

        // Evidence
        $this->assertArrayHasKey('contrast', $prompt['evidence']);
        $this->assertEquals('#767676', $prompt['evidence']['contrast']['foregroundColor']);
        $this->assertEquals(3.24, $prompt['evidence']['contrast']['actualRatio']);

        // Remediation
        $this->assertNotEmpty($prompt['remediation']['summary']);
        $this->assertNotEmpty($prompt['remediation']['suggestedFixes']);
    }

    public function testClassifyScopePageSpecific() {
        $page = [
            'id' => 10,
            'site_id' => 2,
            'url' => 'https://example.com/blog/my-post'
        ];

        $issue = [
            'id' => 102,
            'page_id' => 10,
            'code' => 'image-alt',
            'selector' => 'article.blog-post > figure.custom-chart > img',
            'type' => 'error',
            'shared_page_count' => 1,
            'context' => '<img src="chart.png">|||Img lacks alt|||{}'
        ];

        $scope = $this->service->classifyScope($issue, $page);

        $this->assertEquals('page-specific', $scope['type']);
        $this->assertEquals('high', $scope['confidence']);
        $this->assertEquals('page_template_or_content', $scope['probableFileTarget']);
        $this->assertFalse($scope['sharedAcrossPages']['isShared']);
    }

    public function testClassifyScopeSinglePageLandmarkHeuristic() {
        $page = ['id' => 10, 'site_id' => 2, 'url' => 'https://example.com/'];
        $issue = [
            'id' => 103,
            'page_id' => 10,
            'code' => 'link-name',
            'selector' => 'footer.site-footer > div.social-links > a.icon-tw',
            'type' => 'error',
            'shared_page_count' => 1,
            'context' => '<a>Twitter</a>|||Link lacks name|||{}'
        ];

        $scope = $this->service->classifyScope($issue, $page);

        $this->assertEquals('template', $scope['type']);
        $this->assertEquals('medium', $scope['confidence']);
        $this->assertEquals('footer', $scope['domLandmark']);
        $this->assertEquals('global_component_or_theme_layout', $scope['probableFileTarget']);
    }

    public function testRemediationPreservesHtmlElementTags() {
        $page = ['id' => 1, 'site_id' => 1, 'url' => 'https://example.com/form'];
        $issue = [
            'id' => 201,
            'code' => 'select-name',
            'type' => 'error',
            'selector' => '#pick-your-station',
            'context' => '<select id="pick-your-station"></select>|||Select missing accessible name|||{}'
        ];

        $prompt = $this->service->buildPrompt($page, $issue, 'static');
        $this->assertNotEmpty($prompt['remediation']['suggestedFixes']);
        
        $joinedFixes = implode(' ', $prompt['remediation']['suggestedFixes']);
        $this->assertStringContainsString('<select>', $joinedFixes);
        $this->assertStringContainsString('<label>', $joinedFixes);
    }
}
