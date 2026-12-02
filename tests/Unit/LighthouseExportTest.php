<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class LighthouseExportTest extends TestCase {
    private string $testDir;
    private int $testPageId = 888123;
    private string $snapshotFile;

    protected function setUp(): void {
        parent::setUp();
        $this->testDir = __DIR__ . '/../../data/lighthouse';
        if (!is_dir($this->testDir)) {
            mkdir($this->testDir, 0755, true);
        }
        $this->snapshotFile = $this->testDir . '/' . $this->testPageId . '.json.gz';

        // Create a dummy pruned LHR snapshot
        $dummyLhr = [
            'lighthouseVersion' => '13.5.0',
            'fetchTime' => '2026-10-31T11:00:00.000Z',
            'requestedUrl' => 'https://test-site.com/products/sample',
            'finalDisplayedUrl' => 'https://test-site.com/products/sample',
            'categories' => [
                'performance' => [
                    'id' => 'performance',
                    'title' => 'Performance',
                    'score' => 0.88,
                    'auditRefs' => []
                ],
                'best-practices' => [
                    'id' => 'best-practices',
                    'title' => 'Best Practices',
                    'score' => 0.96,
                    'auditRefs' => []
                ]
            ],
            'audits' => [
                'is-on-https' => [
                    'id' => 'is-on-https',
                    'title' => 'Uses HTTPS',
                    'score' => 1
                ]
            ],
            'configSettings' => [
                'formFactor' => 'mobile',
                'locale' => 'en'
            ]
        ];

        $compressed = gzencode(json_encode($dummyLhr), 9);
        file_put_contents($this->snapshotFile, $compressed);
    }

    protected function tearDown(): void {
        if (file_exists($this->snapshotFile)) {
            @unlink($this->snapshotFile);
        }
        parent::tearDown();
    }

    public function testSnapshotCompressionAndDecompression(): void {
        $this->assertFileExists($this->snapshotFile);
        $compressed = file_get_contents($this->snapshotFile);
        $this->assertNotEmpty($compressed);

        // Decompress with native PHP gzdecode
        $decompressed = gzdecode($compressed);
        $this->assertNotFalse($decompressed);

        $decoded = json_decode($decompressed, true);
        $this->assertIsArray($decoded);
        $this->assertEquals('13.5.0', $decoded['lighthouseVersion']);
        $this->assertEquals(0.88, $decoded['categories']['performance']['score']);
    }

    public function testCliRendererGeneratesHtmlWithCaveatBanner(): void {
        $script = realpath(__DIR__ . '/../../bin/render_lighthouse.js');
        $this->assertNotFalse($script);

        $cmd = "node " . escapeshellarg($script) . " --pageId={$this->testPageId} --format=html";
        $output = shell_exec($cmd);

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('<!doctype html>', $output);
        $this->assertStringContainsString('Site Audit Snapshot Notice', $output);
        $this->assertStringContainsString('This is an unmodified point-in-time report generated directly by Google Lighthouse', $output);
        $this->assertStringContainsString('Performance', $output);
    }

    public function testCliRendererGeneratesJsonAndCsv(): void {
        $script = realpath(__DIR__ . '/../../bin/render_lighthouse.js');

        // Test JSON
        $cmdJson = "node " . escapeshellarg($script) . " --pageId={$this->testPageId} --format=json";
        $jsonOut = shell_exec($cmdJson);
        $parsed = json_decode($jsonOut, true);
        $this->assertIsArray($parsed);
        $this->assertEquals('https://test-site.com/products/sample', $parsed['requestedUrl']);

        // Test CSV
        $cmdCsv = "node " . escapeshellarg($script) . " --pageId={$this->testPageId} --format=csv";
        $csvOut = shell_exec($cmdCsv);
        $this->assertNotEmpty($csvOut);
        $this->assertStringContainsString('category', strtolower($csvOut));
    }

    public function testBulkLighthouseZipGenerator(): void {
        $script = realpath(__DIR__ . '/../../bin/bulk_lighthouse_zip.js');
        $this->assertNotFalse($script);

        $outZip = sys_get_temp_dir() . '/test_lh_bulk_' . uniqid() . '.zip';
        $manifestPath = sys_get_temp_dir() . '/test_lh_manifest_' . uniqid() . '.json';

        $manifestData = [
            'site_id' => 99,
            'site_name' => 'Unit Test Shop',
            'site_url' => 'https://test-site.com',
            'format' => 'html',
            'output_zip' => $outZip,
            'pages' => [
                [
                    'id' => $this->testPageId,
                    'url' => 'https://test-site.com/products/sample',
                    'snapshot_path' => $this->snapshotFile
                ]
            ]
        ];

        file_put_contents($manifestPath, json_encode($manifestData));

        $cmd = "node " . escapeshellarg($script) . " --manifest=" . escapeshellarg($manifestPath);
        $output = shell_exec($cmd);

        $this->assertFileExists($outZip);
        $this->assertGreaterThan(500, filesize($outZip));

        // Verify ZIP content using PHP ZipArchive
        $zip = new \ZipArchive();
        $res = $zip->open($outZip);
        $this->assertTrue($res === true);

        // Check for README_SNAPSHOT_NOTICE.txt
        $readme = $zip->getFromName('README_SNAPSHOT_NOTICE.txt');
        $this->assertNotFalse($readme);
        $this->assertStringContainsString('IMPORTANT NOTICE REGARDING LIGHTHOUSE SNAPSHOTS', $readme);
        $this->assertStringContainsString('Unit Test Shop', $readme);

        // Check for generated page HTML
        $expectedPageFile = "lighthouse_products_sample_{$this->testPageId}.html";
        $pageHtml = $zip->getFromName($expectedPageFile);
        $this->assertNotFalse($pageHtml);
        $this->assertStringContainsString('Site Audit Snapshot Notice', $pageHtml);

        $zip->close();
        @unlink($outZip);
        @unlink($manifestPath);
    }
}
