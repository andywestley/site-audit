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
}
