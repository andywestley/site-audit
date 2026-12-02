<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../public/includes/init.php';

class FormattingHelperTest extends TestCase {
    public function testRenderFormattedFailureDetailsWithAxeAny() {
        $input = "Fix any of the following:\n  Element should have focusable content\n  Element should be focusable";
        $html = renderFormattedFailureDetails($input);

        $this->assertStringContainsString('Fix any of the following:', $html);
        $this->assertStringContainsString('<ul class="mb-3 ps-3">', $html);
        $this->assertStringContainsString('<li class="mb-1">Element should have focusable content</li>', $html);
        $this->assertStringContainsString('<li class="mb-1">Element should be focusable</li>', $html);
    }

    public function testRenderFormattedFailureDetailsWithAxeAll() {
        $input = "Fix all of the following:\n  Element has insufficient color contrast\n  Font size is too small";
        $html = renderFormattedFailureDetails($input);

        $this->assertStringContainsString('Fix all of the following:', $html);
        $this->assertStringContainsString('<li class="mb-1">Element has insufficient color contrast</li>', $html);
        $this->assertStringContainsString('<li class="mb-1">Font size is too small</li>', $html);
    }

    public function testRenderFormattedFailureDetailsWithStandardText() {
        $input = "Text is rendered over a background image or visual media.";
        $html = renderFormattedFailureDetails($input);

        $this->assertStringContainsString('<p class="mb-2">Text is rendered over a background image or visual media.</p>', $html);
    }

    public function testRenderFormattedFailureDetailsWithMarkdownLinksAndCode() {
        $input = "[Avoid chaining critical requests](https://developer.chrome.com/docs/performance/insights/network-dependency-tree) by reducing `length` of chains.";
        $html = renderFormattedFailureDetails($input);

        $this->assertStringContainsString('<a href="https://developer.chrome.com/docs/performance/insights/network-dependency-tree" target="_blank" rel="noopener noreferrer" class="text-primary text-decoration-underline">Avoid chaining critical requests</a>', $html);
        $this->assertStringContainsString('<code class="bg-light px-1.5 py-0.5 rounded text-dark border small">length</code>', $html);
    }

    public function testRenderFormattedFailureDetailsWithEmptyInput() {
        $this->assertSame('', renderFormattedFailureDetails(''));
        $this->assertSame('', renderFormattedFailureDetails(null));
    }

    public function testIsPageQueued() {
        $this->assertTrue(isPageQueued('queued'));
        $this->assertTrue(isPageQueued('new'));
        $this->assertTrue(isPageQueued('processing'));
        $this->assertFalse(isPageQueued('scanned'));
        $this->assertFalse(isPageQueued('completed'));
        $this->assertFalse(isPageQueued('error'));
        $this->assertFalse(isPageQueued('discovered'));
        $this->assertFalse(isPageQueued(null));
        $this->assertFalse(isPageQueued(''));
    }

    public function testRenderPageQueueBadge() {
        $queuedHtml = renderPageQueueBadge('queued');
        $this->assertStringContainsString('Queued', $queuedHtml);
        $this->assertStringContainsString('badge bg-warning', $queuedHtml);
        $this->assertStringContainsString('aria-label="Queued for scan"', $queuedHtml);
        $this->assertStringContainsString('aria-hidden="true"', $queuedHtml);
        $this->assertStringContainsString('visually-hidden', $queuedHtml);

        $processingHtml = renderPageQueueBadge('processing');
        $this->assertStringContainsString('Scanning', $processingHtml);
        $this->assertStringContainsString('spinner-border', $processingHtml);
        $this->assertStringContainsString('aria-label="Scan in progress"', $processingHtml);

        $this->assertSame('', renderPageQueueBadge('scanned'));
        $this->assertSame('', renderPageQueueBadge(null));
    }
}
