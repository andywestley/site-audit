<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\RemediationService;

class RemediationServiceTest extends TestCase {
    public function testGetRemediationForCoga() {
        $service = new RemediationService();
        $rem = $service->getRemediation('coga', 'COGA_HEURISTIC_AMBIGUOUS_LINK');

        $this->assertNotNull($rem);
        $this->assertNotEmpty($rem['description']);
        $this->assertNotEmpty($rem['impact']);
        $this->assertNotEmpty($rem['remediation']);
        $this->assertNotEmpty($rem['references']);
    }

    public function testGetRemediationWithFallbackEngineLookup() {
        $service = new RemediationService();
        // Requesting with an arbitrary/different engine name should still find the rule via cross-section fallback
        $rem = $service->getRemediation('issues', 'COGA_G1_SEMANTICS');

        $this->assertNotNull($rem);
        $this->assertStringContainsString('Interactive element missing semantic role', $rem['description']);
    }

    public function testGetRemediationForHeuristicRules() {
        $service = new RemediationService();
        $rem = $service->getRemediation('heuristic', 'autoplay-media');

        $this->assertNotNull($rem);
        $this->assertNotEmpty($rem['description']);
    }

    public function testGetRemediationForContentNlpIssues() {
        $service = new RemediationService();

        foreach (['coga-passive', 'coga-simplify', 'reading-level-high', 'language-mismatch'] as $code) {
            $rem = $service->getRemediation('content', $code);
            $this->assertNotNull($rem, "Failed asserting remediation data exists for {$code}");
            $this->assertNotEmpty($rem['title'], "Failed asserting title for {$code}");
            $this->assertNotEmpty($rem['description'], "Failed asserting description for {$code}");
            $this->assertNotEmpty($rem['remediation'], "Failed asserting remediation for {$code}");
        }
    }

    public function testContentInsightServiceGetRemediationDirect() {
        $contentService = new \App\ContentInsightService();
        $remPassive = $contentService->getRemediation('coga-passive');
        $this->assertStringContainsString('active voice', $remPassive);

        $remSimplify = $contentService->getRemediation('coga-simplify', ['actual' => 'utilize', 'expected' => ['use']]);
        $this->assertStringContainsString('utilize', $remSimplify);
        $this->assertStringContainsString('use', $remSimplify);
    }
}
