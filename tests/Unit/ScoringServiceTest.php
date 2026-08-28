<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\ScoringService;

class ScoringServiceTest extends TestCase {
    private ScoringService $service;

    protected function setUp(): void {
        $this->service = new ScoringService();
    }

    public function testClassifyTag() {
        // WCAG 2.1 AA target
        $this->assertEquals('IN_SCOPE', $this->service->classifyTag('wcag22a', '2.2', 'AA'));
        $this->assertEquals('IN_SCOPE', $this->service->classifyTag('wcag22aa', '2.2', 'AA'));
        
        $this->assertEquals('BEYOND', $this->service->classifyTag('wcag22aaa', '2.2', 'AA'));
        $this->assertEquals('BEYOND', $this->service->classifyTag('wcag3a', '2.1', 'AA')); // Higher major version
        $this->assertEquals('BEYOND', $this->service->classifyTag('section508', '2.1', 'AA'));
        $this->assertEquals('BEYOND', $this->service->classifyTag('best-practice', '2.1', 'AA'));
    }

    public function testCalculateUnifiedScoreBasic() {
        $staticStats = ['score' => 80, 'total_pages' => 1];
        $heuristicStats = ['score' => 70, 'total_pages' => 1];
        $journeyStats = ['score' => 90, 'total_pages' => 1];
        
        $result = $this->service->calculateUnifiedScore($staticStats, $heuristicStats, $journeyStats);
        
        // Weights: 25% Static, 10% Heuristic, 15% Journey
        // Total Weight = 0.25 + 0.10 + 0.15 = 0.50
        // Weighted Sum = (80 * 0.25) + (70 * 0.10) + (90 * 0.15) = 20 + 7 + 13.5 = 40.5
        // Composite = 40.5 / 0.50 = 81
        
        $this->assertEquals(81, $result['score']);
        $this->assertEquals('Site Audit unified model', $result['label']);
    }

    public function testCalculateUnifiedScoreCriticalJourneyFail() {
        $staticStats = ['score' => 100, 'total_pages' => 1];
        $heuristicStats = ['score' => 100, 'total_pages' => 1];
        $journeyStats = ['score' => 30, 'total_pages' => 1]; // Critical fail (< 40)
        
        $result = $this->service->calculateUnifiedScore($staticStats, $heuristicStats, $journeyStats);
        
        // Score should be capped at 60
        $this->assertLessThanOrEqual(60, $result['score']);
        $this->assertEquals('Capped (Critical Journey Fail)', $result['label']);
    }

    public function testCalculateScoreDensity() {
        $snapshot = [
            'total_pages' => 10,
            'issue_breakdown' => json_encode([
                'wcag22aa' => 10, // 10 instances
            ]),
            'unique_breakdown' => json_encode([
                'wcag22aa' => 2, // 2 unique types
            ])
        ];
        
        $result = $this->service->calculateScore($snapshot, '2.2', 'AA');
        
        // Assessment logic:
        // weight for wcag22aa is 2.0
        // inScopeTotal = ((2 * 0.8) + (10 * 0.2)) * 2.0 = (1.6 + 2.0) * 2.0 = 7.2
        // density = 7.2 / 10 = 0.72
        // densityScore = 100 / (1 + (0.72 / 5)) = 100 / 1.144 = 87.41...
        
        $this->assertEquals(87, $result['breakdown']['compliance']);
        $this->assertEquals(10, $result['counts']['AA']);
    }

    public function testCalculateScoreValuesEngine() {
        $snapshot = [
            'total_pages' => 5,
            'issue_breakdown' => json_encode([
                'brand-value' => 5,
            ]),
            'unique_breakdown' => json_encode([
                'brand-value' => 1,
            ])
        ];
        
        $result = $this->service->calculateScore($snapshot, '2.2', 'AA', 'values');
        
        // brand-value tag weight is 1.0 because $isInScopeEngine is true and tag does not contain wcag.
        // inScopeTotal = ((1 * 0.8) + (5 * 0.2)) * 1.0 = 1.8 * 1.0 = 1.8
        // density = 1.8 / 5 = 0.36
        // densityScore = 100 / (1 + (0.36 / 5)) = 100 / 1.072 = 93.28
        $this->assertEquals(93, $result['breakdown']['compliance']);
    }

    public function testCalculateIssueImpact() {
        $snapshot = [
            'total_pages' => 1,
            'issue_breakdown' => json_encode([
                'wcag22aa' => 4,
                'wcag22a' => 2
            ]),
            'unique_breakdown' => json_encode([
                'wcag22aa' => 1,
                'wcag22a' => 1
            ])
        ];

        // Current score has penalties for both wcag22aa and wcag22a
        $current = $this->service->calculateScore($snapshot, '2.2', 'AA');
        
        // Calculate impact of fixing wcag22aa (all 4 instances, 1 unique type)
        $impact = $this->service->calculateIssueImpact($snapshot, ['wcag22aa' => 4], ['wcag22aa' => 1], '2.2', 'AA');

        $this->assertGreaterThan(0, $impact);
        
        // Simulating the fix manually should yield the same score delta
        $fixedSnapshot = $snapshot;
        $fixedSnapshot['issue_breakdown'] = json_encode(['wcag22a' => 2]);
        $fixedSnapshot['unique_breakdown'] = json_encode(['wcag22a' => 1]);
        $fixedResult = $this->service->calculateScore($fixedSnapshot, '2.2', 'AA');

        $expectedDelta = round($fixedResult['score'] - $current['score'], 1);
        $this->assertEquals($expectedDelta, $impact);
    }

    public function testCalculateRemediationLift() {
        $activeSnapshot = [
            'total_pages' => 1,
            'issue_breakdown' => json_encode([
                'wcag22a' => 2
            ]),
            'unique_breakdown' => json_encode([
                'wcag22a' => 1
            ])
        ];

        $remediatedTags = ['wcag22aa' => 5];
        $remediatedUniqueTags = ['wcag22aa' => 1];

        $lift = $this->service->calculateRemediationLift($activeSnapshot, $remediatedTags, $remediatedUniqueTags, '2.2', 'AA');

        $this->assertArrayHasKey('current_score', $lift);
        $this->assertArrayHasKey('baseline_score', $lift);
        $this->assertArrayHasKey('points_saved', $lift);

        $this->assertGreaterThan($lift['baseline_score'], $lift['current_score']);
        $this->assertEquals(round($lift['current_score'] - $lift['baseline_score'], 1), $lift['points_saved']);
    }
}
