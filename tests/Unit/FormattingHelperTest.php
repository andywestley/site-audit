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

    public function testRenderFormattedFailureDetailsWithEmptyInput() {
        $this->assertSame('', renderFormattedFailureDetails(''));
        $this->assertSame('', renderFormattedFailureDetails(null));
    }
}
