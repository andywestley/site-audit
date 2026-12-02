<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\UxService;
use App\ScoringService;

class UxServiceTest extends TestCase {
    private UxService $uxService;
    private ScoringService $scoringService;

    protected function setUp(): void {
        $this->uxService = new UxService();
        $this->scoringService = new ScoringService();
    }

    public function testPillarCategorization() {
        $this->assertEquals('Form & Input Usability', $this->uxService->getPillar('ux-inputmode-missing'));
        $this->assertEquals('Form & Input Usability', $this->uxService->getPillar('ux-autocomplete-missing'));
        $this->assertEquals('Form & Input Usability', $this->uxService->getPillar('ux-paste-disabled'));
        $this->assertEquals('Form & Input Usability', $this->uxService->getPillar('ux-placeholder-as-label'));
        $this->assertEquals('Navigation & Wayfinding', $this->uxService->getPillar('ux-active-nav-missing'));
        $this->assertEquals('Navigation & Wayfinding', $this->uxService->getPillar('ux-scroll-escape-missing'));
        $this->assertEquals('Navigation & Wayfinding', $this->uxService->getPillar('ux-target-touch-size'));
        $this->assertEquals('User Freedom & Safety', $this->uxService->getPillar('ux-modal-escape-missing'));
        $this->assertEquals('User Freedom & Safety', $this->uxService->getPillar('ux-destructive-unconfirmed'));
        $this->assertEquals('Ethical UX & Deceptive Design', $this->uxService->getPillar('ux-prechecked-consent'));
        $this->assertEquals('Ethical UX & Deceptive Design', $this->uxService->getPillar('ux-confirmshaming'));
        $this->assertEquals('Ethical UX & Deceptive Design', $this->uxService->getPillar('ux-deceptive-asymmetry'));
    }

    public function testTitlesAndSuggestions() {
        $title = $this->uxService->getTitle('ux-inputmode-missing', ['recommendedInputmode' => 'numeric']);
        $this->assertStringContainsString('inputmode="numeric"', $title);

        $impact = $this->uxService->getImpactSummary('ux-inputmode-missing');
        $this->assertNotEmpty($impact);

        $solution = $this->uxService->getRecommendedSolution('ux-autocomplete-missing', ['recommendedAutocomplete' => 'email']);
        $this->assertStringContainsString('autocomplete="email"', $solution);

        $suggestions = $this->uxService->getSuggestions('ux-password-toggle-missing');
        $this->assertNotEmpty($suggestions);
        $this->assertIsArray($suggestions);

        // New UX Rules
        $this->assertStringContainsString('Clipboard paste blocked', $this->uxService->getTitle('ux-paste-disabled', ['fieldName' => 'pwd']));
        $this->assertNotEmpty($this->uxService->getImpactSummary('ux-paste-disabled'));
        $this->assertNotEmpty($this->uxService->getRecommendedSolution('ux-paste-disabled'));
        $this->assertNotEmpty($this->uxService->getSuggestions('ux-paste-disabled'));

        $this->assertStringContainsString('placeholder as label', $this->uxService->getTitle('ux-placeholder-as-label', ['fieldName' => 'account']));
        $this->assertNotEmpty($this->uxService->getImpactSummary('ux-placeholder-as-label'));
        $this->assertNotEmpty($this->uxService->getRecommendedSolution('ux-placeholder-as-label'));
        $this->assertNotEmpty($this->uxService->getSuggestions('ux-placeholder-as-label'));

        $this->assertStringContainsString('touch target size', $this->uxService->getTitle('ux-target-touch-size', ['width' => 18, 'height' => 18]));
        $this->assertEquals('Sub-standard touch target size (< 24x24px)', $this->uxService->getTitle('ux-target-touch-size'));
        $this->assertEquals('Destructive action missing confirmation step', $this->uxService->getTitle('ux-destructive-unconfirmed'));
        $this->assertEquals('Clipboard paste blocked on input', $this->uxService->getTitle('ux-paste-disabled'));
        $this->assertEquals('Input relies solely on placeholder as label', $this->uxService->getTitle('ux-placeholder-as-label'));
        $this->assertEquals('Missing inputmode attribute on mobile input', $this->uxService->getTitle('ux-inputmode-missing'));
        $this->assertEquals('Missing standard HTML5 autocomplete token', $this->uxService->getTitle('ux-autocomplete-missing'));
        $this->assertNotEmpty($this->uxService->getImpactSummary('ux-target-touch-size'));
        $this->assertNotEmpty($this->uxService->getRecommendedSolution('ux-target-touch-size'));
        $this->assertNotEmpty($this->uxService->getSuggestions('ux-target-touch-size'));

        $this->assertStringContainsString('Asymmetric choice architecture', $this->uxService->getTitle('ux-deceptive-asymmetry'));
        $this->assertNotEmpty($this->uxService->getImpactSummary('ux-deceptive-asymmetry'));
        $this->assertNotEmpty($this->uxService->getRecommendedSolution('ux-deceptive-asymmetry'));
        $this->assertNotEmpty($this->uxService->getSuggestions('ux-deceptive-asymmetry'));
    }

    public function testUnifiedScoreWithUxEngine() {
        $staticStats = ['score' => 90, 'total_pages' => 5];
        $heuristicStats = ['score' => 85, 'total_pages' => 5];
        $journeyStats = ['score' => 95, 'total_pages' => 5];
        $metadataStats = ['score' => 80, 'total_pages' => 5];
        $contentStats = ['score' => 88, 'total_pages' => 5];
        $insightStats = ['score' => 92, 'total_pages' => 5];
        $valuesStats = [];
        $neuroStats = ['score' => 86, 'total_pages' => 5];
        $cogaStats = ['score' => 84, 'total_pages' => 5];
        $uxStats = ['score' => 90, 'total_pages' => 5];

        $result = $this->scoringService->calculateUnifiedScore(
            $staticStats,
            $heuristicStats,
            $journeyStats,
            $metadataStats,
            $contentStats,
            $insightStats,
            $valuesStats,
            $neuroStats,
            $cogaStats,
            $uxStats
        );

        $this->assertIsArray($result);
        $this->assertEquals(90, $result['ux_score']);
        $this->assertGreaterThan(0, $result['score']);
    }

    public function testUxScoreCalculationDensity() {
        $snapshot = [
            'total_pages' => 5,
            'issue_breakdown' => json_encode([
                'best-practice' => 4,
            ]),
            'unique_breakdown' => json_encode([
                'best-practice' => 2,
            ])
        ];

        $score = $this->scoringService->calculateScore($snapshot, '2.2', 'AA', 'ux');
        $this->assertIsArray($score);
        $this->assertGreaterThan(50, $score['score']);
    }
}
