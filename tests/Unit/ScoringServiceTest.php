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

    public function testCalculateWcag3PreviewMultiEngineAggregation() {
        $result = $this->service->calculateWcag3Preview([
            'static' => [
                'total_pages' => 10,
                'code_breakdown' => json_encode(['color-contrast' => 5]),
            ],
            'content' => [
                'total_pages' => 10,
                'code_breakdown' => json_encode(['reading-level-high' => 10]),
            ],
            'coga' => [
                'total_pages' => 10,
                'code_breakdown' => json_encode(['coga-simplify' => 5]),
            ],
        ]);

        $this->assertCount(8, $result['category_scores']);
        $this->assertEquals(['static', 'content', 'coga'], $result['engines_included']);
        // 5 / 10 = 0.5 density -> 4.0 - 1.0 = 3.0
        $this->assertEquals(3.0, $result['category_scores']['Contrast & Visual Presentation']);
        // (10 + 5) / 10 = 1.5 density -> 4.0 - 3.0 = 1.0
        $this->assertEquals(1.0, $result['category_scores']['Clear Language & Cognitive']);
        // Supplemental issues lower supplemental_score without failing foundational_score
        $this->assertLessThan(4.0, $result['supplemental_score']);
        $this->assertFalse($result['bronze_eligible']);
        $this->assertEquals('Below Bronze', $result['status']);
    }

    public function testCalculateWcag3PreviewCriticalErrorBlocksBronze() {
        $result = $this->service->calculateWcag3Preview([
            'static' => [
                'total_pages' => 100,
                'code_breakdown' => json_encode([]),
            ],
            'heuristic' => [
                'total_pages' => 100,
                'code_breakdown' => json_encode(['keyboard-trap' => 1]),
            ],
        ]);

        // Even with near-4.0 scores across all categories, 1 critical error blocks Bronze
        $this->assertGreaterThanOrEqual(3.9, $result['average_score']);
        $this->assertEquals(1, $result['critical_error_count']);
        $this->assertEquals('keyboard-trap', $result['critical_errors'][0]['code']);
        $this->assertFalse($result['bronze_eligible']);
        $this->assertEquals('Blocked (Critical Error)', $result['status']);
    }

    public function testCalculateWcag3PreviewTagFallbackAndLegacySingleSnapshot() {
        $result = $this->service->calculateWcag3Preview([
            'total_pages' => 4,
            'issue_breakdown' => json_encode(['wcag315aaa' => 4]),
        ]);

        $this->assertEquals(2.0, $result['category_scores']['Clear Language & Cognitive']);
        $this->assertEquals(['static'], $result['engines_included']);
        $this->assertEquals(0, $result['critical_error_count']);
    }

    public function testCalculateWcag3PreviewSilverAndGoldTiersWithAssertions() {
        $cleanSnapshots = [
            'static' => ['total_pages' => 10, 'code_breakdown' => json_encode([])],
            'content' => ['total_pages' => 10, 'code_breakdown' => json_encode([])],
        ];

        // 0 assertions -> Bronze only
        $bronze = $this->service->calculateWcag3Preview($cleanSnapshots, []);
        $this->assertTrue($bronze['bronze_eligible']);
        $this->assertFalse($bronze['silver_eligible']);
        $this->assertFalse($bronze['gold_eligible']);
        $this->assertEquals('Bronze', $bronze['status']);

        // 2 verified assertions -> Silver
        $silver = $this->service->calculateWcag3Preview($cleanSnapshots, [
            'usability_testing_disabled_users' => ['verified' => true],
            'published_a11y_statement' => ['verified' => true],
        ]);
        $this->assertTrue($silver['silver_eligible']);
        $this->assertFalse($silver['gold_eligible']);
        $this->assertEquals('Silver', $silver['status']);

        // 4 verified assertions + high scores -> Gold
        $gold = $this->service->calculateWcag3Preview($cleanSnapshots, [
            'usability_testing_disabled_users' => ['verified' => true],
            'plain_language_style_guide' => ['verified' => true],
            'staff_a11y_training' => ['verified' => true],
            'published_a11y_statement' => ['verified' => true],
        ]);
        $this->assertTrue($gold['gold_eligible']);
        $this->assertEquals('Gold', $gold['status']);
    }

    public function testResolveAssertionsAutoDetectsStatementSignals() {
        $resolved = ScoringService::resolveAssertionsForSite([
            'statement_assess_user_testing' => 1,
            'statement_review_date' => '2026-01-15',
            'wcag3_assertions' => json_encode([
                'staff_a11y_training' => ['verified' => true, 'evidence_url' => 'https://example.com/training'],
            ]),
        ]);

        $this->assertTrue($resolved['usability_testing_disabled_users']['verified']);
        $this->assertTrue($resolved['usability_testing_disabled_users']['auto_detected']);
        $this->assertTrue($resolved['published_a11y_statement']['verified']);
        $this->assertTrue($resolved['staff_a11y_training']['verified']);
        $this->assertFalse($resolved['staff_a11y_training']['auto_detected']);
        $this->assertEquals('https://example.com/training', $resolved['staff_a11y_training']['evidence_url']);
    }

    public function testCalculateWcag3PreviewApcaSupplementalRule() {
        $result = $this->service->calculateWcag3Preview([
            'static' => [
                'total_pages' => 10,
                'code_breakdown' => json_encode(['apca-contrast' => 10]),
            ],
        ]);

        // apca-contrast is supplemental: lowers Contrast category & supplemental_score, not foundational_score
        $this->assertEquals(2.0, $result['category_scores']['Contrast & Visual Presentation']);
        $this->assertEquals(4.0, $result['foundational_score']);
        $this->assertLessThan(4.0, $result['supplemental_score']);
        $this->assertEquals(0, $result['critical_error_count']);
        $this->assertTrue($result['bronze_eligible']);
    }
}
