<?php
namespace App;

class ScoringService {
    
    public function calculateUnifiedScore(array $staticStats, array $interactiveStats): array {
        $sScore = $staticStats['score'];
        $iScore = $interactiveStats['score'];
        
        // Check if Journeys exist (if total_pages/journeys > 0)
        $hasJourneys = ($interactiveStats['total_pages'] ?? 0) > 0;
        
        if (!$hasJourneys) {
            return [
                'score' => $sScore,
                'label' => 'Static Only',
                'static_score' => $sScore,
                'interactive_score' => null
            ];
        }
        
        // Composite Calculation
        // 80% Static, 20% Interactive
        $composite = ($sScore * 0.8) + ($iScore * 0.2);
        
        // Critical Path Safety Valve
        // If Interactive Score < 40 (Critical Fail), Cap Overall at 60.
        if ($iScore < 40) {
            $composite = min($composite, 60);
            $label = 'Capped (Critical Journey Fail)';
        } else {
            $label = 'Composite';
        }
        
        return [
            'score' => round($composite),
            'label' => $label,
            'static_score' => $sScore,
            'interactive_score' => $iScore
        ];
    }

    public function calculateScore(array $snapshot): array {
        if (!$snapshot || ($snapshot['total_pages'] ?? 0) <= 0) {
            return [
                'score' => 0, 
                'breakdown' => ['compliance' => 0, 'best_practice' => 0, 'excellence' => 0],
                'counts' => ['A'=>0,'AA'=>0,'AAA'=>0,'508'=>0,'BP'=>0,'Review'=>0],
                'total_pages' => 0
            ];
        }

        $bd = json_decode($snapshot['issue_breakdown'] ?? '{}', true);
        if (!is_array($bd)) $bd = [];
        
        // Unique Breakdown
        $uniqueBd = isset($snapshot['unique_breakdown']) ? json_decode($snapshot['unique_breakdown'], true) : $bd; // Fallback to total
        if (!is_array($uniqueBd)) $uniqueBd = $bd;

        // 1. Consolidate Counts (Total vs Unique)
        // Helper to sum tags
        $sumTags = fn($arr, $tags) => array_sum(array_map(fn($t) => $arr[$t]??0, $tags));
        
        $tagsA = ['wcag2a', 'wcag21a', 'wcag22a'];
        $tagsAA = ['wcag2aa', 'wcag21aa', 'wcag22aa'];
        $tagsAAA = ['wcag2aaa', 'wcag21aaa', 'wcag22aaa'];
        
        $totalA = $sumTags($bd, $tagsA);
        $totalAA = $sumTags($bd, $tagsAA);
        $totalAAA = $sumTags($bd, $tagsAAA);
        $total508 = $bd['section508'] ?? 0;
        
        $uniqueA = $sumTags($uniqueBd, $tagsA);
        $uniqueAA = $sumTags($uniqueBd, $tagsAA);
        $uniqueAAA = $sumTags($uniqueBd, $tagsAAA);
        
        $totalPages = $snapshot['total_pages'];
        
        // --- SCORE COMPONENT 1: ISSUE DENSITY (60%) ---
        // Formula: Effective Errors = (Unique * 0.8) + (Total * 0.2)
        // We sum effective errors across categories with Weights.
        
        $calcEffective = function($total, $unique, $weight) {
            $effCount = ($unique * 0.8) + ($total * 0.2);
            return $effCount * $weight;
        };

        $wA = 3.0; $wAA = 2.0; $w508 = 2.0;
        
        $effA = $calcEffective($totalA, $uniqueA, $wA);
        $effAA = $calcEffective($totalAA, $uniqueAA, $wAA);
        $eff508 = $calcEffective($total508, ($uniqueBd['section508']??0), $w508);
        
        $totalEffectiveErrors = $effA + $effAA + $eff508;
        $density = $totalEffectiveErrors / $totalPages;
        
        // Decay K=5 (5 weighted effective errors per page = 50% score)
        $kDensity = 5; 
        $densityScore = $density > 0 ? (100 / (1 + ($density / $kDensity))) : 100;

        // --- SCORE COMPONENT 2: CRITERIA BREADTH (20%) ---
        // Penalty for % of WCAG criteria failed.
        // Baseline: 50 success criteria.
        
        $uniqueCriteriaCount = 0;
        foreach ($uniqueBd as $tag => $cnt) {
             if ($cnt > 0 && (str_contains($tag, 'wcag') || $tag === 'section508')) {
                 $uniqueCriteriaCount++;
             }
        }
        // Baseline
        $baseline = 50; 
        $breadthPenalty = ($uniqueCriteriaCount / $baseline) * 100; // % of criteria failed
        $breadthScore = max(0, 100 - $breadthPenalty);

        // --- SCORE COMPONENT 3: EXCELLENCE (20%) ---
        // Bonus for Best Practice / AAA
        
        $effAAA = $calcEffective($totalAAA, $uniqueAAA, 1.0);
        $effBP = $calcEffective(($bd['best-practice']??0), ($uniqueBd['best-practice']??0), 0.5);
        
        $effExcellence = $effAAA + $effBP;
        $excDensity = $effExcellence / $totalPages;
        $kExc = 15;
        $excScore = $excDensity > 0 ? (100 / (1 + ($excDensity / $kExc))) : 100;

        // FINAL WEIGHTS
        $finalScore = ($densityScore * 0.60) + ($breadthScore * 0.20) + ($excScore * 0.20);
        $finalScore = round($finalScore);

        return [
            'score' => $finalScore,
            'breakdown' => [
                'compliance' => round($densityScore),
                'breadth' => round($breadthScore),
                'excellence' => round($excScore)
            ],
            'counts' => [ // Total Counts for Display
                'A' => $totalA,
                'AA' => $totalAA,
                'AAA' => $totalAAA,
                '508' => $total508,
                'BP' => $bd['best-practice']??0,
                'Review' => $bd['review-item']??0
            ],
            'unique_counts' => [ // Pass back for UI if needed
                'A' => $uniqueA,
                'AA' => $uniqueAA
            ],
            'total_pages' => $totalPages
        ];
    }
}
