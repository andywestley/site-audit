<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\ContentInsightService;

class ContentTermsTest extends TestCase {

    private ContentInsightService $service;

    protected function setUp(): void {
        $this->service = new ContentInsightService();
    }

    public function testExtractFlaggedTermStructured() {
        $context = 'We utilize this software|||Simplify complex vocabulary|||{"actual":"utilize","expected":["use","apply"]}';
        $res = $this->service->extractFlaggedTerm($context, 'Simplify complex vocabulary');

        $this->assertEquals('utilize', $res['word']);
        $this->assertEquals('Simplify complex vocabulary', $res['reason']);
        $this->assertContains('use', $res['expected']);
    }

    public function testExtractFlaggedTermLegacyFound() {
        $context = 'Unexpected potentially insensitive use of `Just`, try not to use it (Found: "Just")';
        $res = $this->service->extractFlaggedTerm($context);

        $this->assertEquals('Just', $res['word']);
        $this->assertStringNotContainsString('(Found: "Just")', $res['reason']);
        $this->assertStringContainsString('Unexpected potentially insensitive', $res['reason']);
    }

    public function testExtractFlaggedTermBackticks() {
        $context = 'Unexpected `dummy`, in some cases `test double` may be better (Found: "dummy")';
        $res = $this->service->extractFlaggedTerm($context);

        $this->assertEquals('dummy', $res['word']);
        $this->assertContains('test double', $res['expected']);
    }

    public function testParseWhitelistVariations() {
        // 1. Modern JSON matrix
        $json = json_encode([
            ['word' => 'poster', 'scopes' => ['overuse']],
            ['word' => 'Christian', 'scopes' => ['equality', 'all']]
        ]);
        $matrix = $this->service->parseWhitelist($json);
        $this->assertCount(2, $matrix);
        $this->assertEquals('poster', $matrix[0]['word']);
        $this->assertEquals(['overuse'], $matrix[0]['scopes']);

        // 2. Simple JSON strings
        $simple = json_encode(['foo', 'bar']);
        $matrixSimple = $this->service->parseWhitelist($simple);
        $this->assertCount(2, $matrixSimple);
        $this->assertEquals('foo', $matrixSimple[0]['word']);
        $this->assertEquals(['all'], $matrixSimple[0]['scopes']);

        // 3. Comma-separated legacy
        $csv = "apple, banana\norange";
        $matrixCsv = $this->service->parseWhitelist($csv);
        $this->assertCount(3, $matrixCsv);
        $this->assertEquals('apple', $matrixCsv[0]['word']);
    }

    public function testScopeMapping() {
        $this->assertEquals('equality', $this->service->getScopeForCode('coga-equality'));
        $this->assertEquals('simplify', $this->service->getScopeForCode('coga-simplify'));
        $this->assertEquals('profane', $this->service->getScopeForCode('coga-profane'));
        $this->assertEquals('cliches', $this->service->getScopeForCode('coga-cliches'));
        $this->assertEquals('intensify', $this->service->getScopeForCode('coga-intensify'));
        $this->assertEquals('overuse', $this->service->getScopeForCode('coga-overuse'));
        $this->assertEquals('all', $this->service->getScopeForCode('coga-other'));
    }

    public function testGetFlaggedTermsForSiteInMemory() {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $pdo->exec("
            CREATE TABLE sites (id INTEGER PRIMARY KEY, name TEXT, content_whitelist TEXT);
            CREATE TABLE pages (id INTEGER PRIMARY KEY, site_id INTEGER, url TEXT);
            CREATE TABLE issues (id INTEGER PRIMARY KEY, page_id INTEGER, code TEXT, message TEXT, context TEXT, status TEXT);
        ");

        $pdo->exec("INSERT INTO sites (id, name, content_whitelist) VALUES (1, 'Test Site', '" . json_encode([['word' => 'poster', 'scopes' => ['all']]]) . "')");
        $pdo->exec("INSERT INTO pages (id, site_id, url) VALUES (10, 1, 'https://example.com/page1'), (20, 1, 'https://example.com/page2')");

        // Issue 1: "utilize" (coga-simplify) on page 10
        $pdo->exec("INSERT INTO issues (id, page_id, code, message, context, status) VALUES 
            (101, 10, 'coga-simplify', 'Simplify complex vocabulary', 'We utilize tools|||Simplify vocabulary|||{\"actual\":\"utilize\",\"expected\":[\"use\"]}', 'active')");
        // Issue 2: "utilize" on page 20
        $pdo->exec("INSERT INTO issues (id, page_id, code, message, context, status) VALUES 
            (102, 20, 'coga-simplify', 'Simplify complex vocabulary', 'We utilize tools|||Simplify vocabulary|||{\"actual\":\"utilize\",\"expected\":[\"use\"]}', 'active')");
        // Issue 3: "just" (coga-equality) on page 10
        $pdo->exec("INSERT INTO issues (id, page_id, code, message, context, status) VALUES 
            (103, 10, 'coga-equality', 'Inclusive language', 'Unexpected use of `just` (Found: \"just\")', 'active')");

        $summary = $this->service->getFlaggedTermsForSite($pdo, 1);

        $this->assertGreaterThanOrEqual(3, $summary['total_unique']); // utilize, just, poster
        $this->assertEquals(3, $summary['total_occurrences']);
        $this->assertEquals(2, $summary['flagged_count']); // utilize and just
        $this->assertEquals(1, $summary['approved_count']); // poster

        // Find "utilize"
        $utilizeTerm = null;
        foreach ($summary['terms'] as $t) {
            if ($t['word_lower'] === 'utilize') {
                $utilizeTerm = $t;
                break;
            }
        }
        $this->assertNotNull($utilizeTerm);
        $this->assertEquals(2, $utilizeTerm['occurrences']);
        $this->assertEquals(2, $utilizeTerm['pages_count']);
        $this->assertEquals('flagged', $utilizeTerm['status']);
    }
}

