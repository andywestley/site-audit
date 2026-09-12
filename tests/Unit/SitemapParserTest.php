<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\SitemapParser;

require_once __DIR__ . '/../../public/includes/init.php';

class SitemapParserTest extends TestCase {
    public function testIsExcludedWithoutDatabaseOrExclusions() {
        $parser = new SitemapParser();
        $this->assertFalse($parser->isExcluded('https://example.com/'));
        $this->assertFalse($parser->isExcluded('https://example.com/about'));
        $this->assertFalse($parser->isExcluded('https://example.com/page.html'));
    }

    public function testIsExcludedWithExclusionsSet() {
        $parser = new SitemapParser();
        
        // Use reflection to set exclusions array directly
        $reflection = new \ReflectionClass($parser);
        $prop = $reflection->getProperty('exclusions');
        $prop->setAccessible(true);
        $prop->setValue($parser, ['pdf', 'jpg', 'png', 'zip']);

        $this->assertFalse($parser->isExcluded('https://example.com/'));
        $this->assertFalse($parser->isExcluded('https://example.com/about'));
        $this->assertFalse($parser->isExcluded('https://example.com/contact/'));
        $this->assertFalse($parser->isExcluded('https://example.com/page.html'));
        $this->assertTrue($parser->isExcluded('https://example.com/document.pdf'));
        $this->assertTrue($parser->isExcluded('https://example.com/IMAGE.JPG'));
        $this->assertTrue($parser->isExcluded('https://example.com/archive.zip?version=1'));
    }
}
