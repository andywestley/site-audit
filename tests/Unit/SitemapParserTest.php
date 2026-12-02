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

    public function testSiteSpecificExclusionsViaConstructorAndSetter() {
        // String format (as stored in database per site)
        $parser = new SitemapParser(null, 'pdf, docx, zip');
        $this->assertEquals(['pdf', 'docx', 'zip'], $parser->getExclusions());
        $this->assertTrue($parser->isExcluded('https://example.com/manual.pdf'));
        $this->assertTrue($parser->isExcluded('https://example.com/report.docx'));
        $this->assertFalse($parser->isExcluded('https://example.com/photo.jpg'));

        // Dynamic setter with array
        $parser->setExclusions(['jpg', 'png']);
        $this->assertEquals(['jpg', 'png'], $parser->getExclusions());
        $this->assertFalse($parser->isExcluded('https://example.com/manual.pdf'));
        $this->assertTrue($parser->isExcluded('https://example.com/photo.jpg'));

        // Leading dots (e.g. user entering .ojf or .pdf)
        $parser->setExclusions('.ojf, .PDF, .docx');
        $this->assertEquals(['ojf', 'pdf', 'docx'], $parser->getExclusions());
        $this->assertTrue($parser->isExcluded('https://ptolemy.example.com/samples/b2b-software-purchase.ojf'));
        $this->assertTrue($parser->isExcluded('https://ptolemy.example.com/samples/doc.PDF'));
        $this->assertFalse($parser->isExcluded('https://ptolemy.example.com/dashboard/'));
    }

    public function testResolveUrl() {
        $baseUrl = 'https://auth-testbed.andrewwestley.co.uk/sitemap.xml';
        
        $this->assertEquals(
            'https://auth-testbed.andrewwestley.co.uk/token-auth/embed-report.php',
            SitemapParser::resolveUrl('/token-auth/embed-report.php', $baseUrl)
        );
        $this->assertEquals(
            'https://auth-testbed.andrewwestley.co.uk/page.php',
            SitemapParser::resolveUrl('page.php', $baseUrl)
        );
        $this->assertEquals(
            'https://otherdomain.com/test.php',
            SitemapParser::resolveUrl('https://otherdomain.com/test.php', $baseUrl)
        );
        $this->assertEquals(
            'https://cdn.example.com/asset.php',
            SitemapParser::resolveUrl('//cdn.example.com/asset.php', $baseUrl)
        );
    }

    public function testParseMethodSignatureAcceptsAuthConfig() {
        $parser = new SitemapParser();
        $siteConfig = [
            'auth_type' => 'form',
            'base_url' => 'https://example.com',
            'auth_username' => 'testuser',
            'auth_password' => 'secret',
            'auth_login_url' => 'https://example.com/login',
            'auth_user_selector' => '#user',
            'auth_pass_selector' => '#pass'
        ];

        // Should accept siteConfig as 5th argument without error
        $reflection = new \ReflectionMethod($parser, 'parse');
        $params = $reflection->getParameters();
        $this->assertCount(5, $params);
        $this->assertEquals('siteConfig', $params[4]->getName());
    }

    public function testIsXmlContent() {
        $this->assertTrue(SitemapParser::isXmlContent("<?xml version=\"1.0\"?><urlset></urlset>"));
        $this->assertTrue(SitemapParser::isXmlContent("  <urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\"></urlset>"));
        $this->assertTrue(SitemapParser::isXmlContent("<sitemapindex></sitemapindex>"));
        $this->assertFalse(SitemapParser::isXmlContent("<!DOCTYPE html><html><body>Login</body></html>"));
        $this->assertFalse(SitemapParser::isXmlContent(""));
        $this->assertFalse(SitemapParser::isXmlContent(null));
    }

    public function testRelativeSitemapResolution() {
        $baseUrl = 'https://ptolemy.andrewwestley.co.uk/';
        $this->assertEquals(
            'https://ptolemy.andrewwestley.co.uk/audit-sitemap.xml',
            SitemapParser::resolveUrl('/audit-sitemap.xml', $baseUrl)
        );
        $this->assertEquals(
            'https://ptolemy.andrewwestley.co.uk/audit-sitemap.xml',
            SitemapParser::resolveUrl('audit-sitemap.xml', $baseUrl)
        );
    }
}

