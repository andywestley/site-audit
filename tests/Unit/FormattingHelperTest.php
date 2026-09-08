<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../public/includes/init.php';

class FormattingHelperTest extends TestCase {
    public function testRenderFormattedFailureDetailsWithAxeAny() {
        $input = "Fix any of the following:\n  Element should have focusable content\n  Element should be focusable";
        $html = renderFormattedFailureDetails($input);

        $this->assertStringContainsString('Fix at least one of the following:', $html);
        $this->assertStringContainsString('Element should have focusable content', $html);
        $this->assertStringContainsString('Element should be focusable', $html);
        $this->assertStringContainsString('<ul class="list-unstyled', $html);
        $this->assertStringContainsString('<li class="d-flex align-items-start', $html);
    }

    public function testRenderFormattedFailureDetailsWithAxeAll() {
        $input = "Fix all of the following:\n  Element has insufficient color contrast\n  Font size is too small";
        $html = renderFormattedFailureDetails($input);

        $this->assertStringContainsString('Fix all of the following:', $html);
        $this->assertStringContainsString('Element has insufficient color contrast', $html);
        $this->assertStringContainsString('Font size is too small', $html);
        $this->assertStringContainsString('bg-danger', $html);
    }

    public function testRenderFormattedFailureDetailsWithStandardText() {
        $input = "Text is rendered over a background image or visual media.";
        $html = renderFormattedFailureDetails($input);

        $this->assertStringContainsString('<p class="mb-2 text-dark fs-6 fw-medium">Text is rendered over a background image or visual media.</p>', $html);
    }

    public function testRenderFormattedFailureDetailsWithEmptyInput() {
        $this->assertSame('', renderFormattedFailureDetails(''));
        $this->assertSame('', renderFormattedFailureDetails(null));
    }
}
