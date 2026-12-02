<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\StatementPublishService;

class StatementPublishServiceTest extends TestCase {
    public function testExtractFragmentStripsWrapperFooterAndH1ByDefault() {
        $fullHtml = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><title>Test</title><style>body { color: red; }</style></head>
<body>
    <header>
        <h1>Accessibility Statement - Demo</h1>
        <p>Summary info</p>
    </header>
    <nav class="toc-box no-print" aria-label="Table of contents"><ul><li><a href="#measures">1. Measures</a></li></ul></nav>
    <main>
        <h2 id="measures">1. Measures</h2>
        <p>Details here.</p>
    </main>
    <footer class="print-only">Footer text</footer>
</body>
</html>
HTML;

        $fragment = StatementPublishService::extractFragmentFromFullHtml($fullHtml);

        $this->assertStringStartsWith('<section class="a11y-statement" aria-label="Accessibility Statement">', $fragment);
        $this->assertStringNotContainsString('<!DOCTYPE', $fragment);
        $this->assertStringNotContainsString('<style>', $fragment);
        $this->assertStringNotContainsString('<h1>', $fragment);
        $this->assertStringNotContainsString('<footer', $fragment);
        $this->assertStringNotContainsString('<main', $fragment);
        $this->assertStringNotContainsString('<header', $fragment);
        $this->assertStringContainsString('<div class="a11y-statement-header">', $fragment);
        $this->assertStringContainsString('<div class="a11y-statement-body">', $fragment);
        $this->assertStringContainsString('<h2 id="measures">1. Measures</h2>', $fragment);
        $this->assertStringContainsString('toc-box', $fragment);
    }

    public function testExtractFragmentRespectsIncludeH1AndExcludeToc() {
        $fullHtml = '<body><header><h1>Title</h1></header><nav class="toc-box no-print">TOC</nav><main><p>Body</p></main></body>';

        $fragment = StatementPublishService::extractFragmentFromFullHtml($fullHtml, [
            'include_h1'  => true,
            'include_toc' => false,
        ]);

        $this->assertStringContainsString('<h1>Title</h1>', $fragment);
        $this->assertStringNotContainsString('toc-box', $fragment);
    }

    public function testNormalizeShopDomain() {
        $this->assertEquals('my-store.myshopify.com', StatementPublishService::normalizeShopDomain('https://My-Store.myshopify.com/admin'));
        $this->assertEquals('my-store.myshopify.com', StatementPublishService::normalizeShopDomain('  http://my-store.myshopify.com/  '));
    }
}
