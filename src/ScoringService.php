<?php
/**
 * @file ScoringService.php
 * @description Core engine for calculating accessibility scores and classifying WCAG tags.
 * Employs density-based penalties where unique violation types are weighted higher than total instances.
 * @package FourCore\Analytics
 * @author  FourCore
 * @addtogroup App_Core
 */

namespace App;

/**
 * Accessibility Scoring Engine
 */
class ScoringService {
    
    /**
     * Calculate a unified score by combining static, heuristic, and journey results.
     * 
     * @param array $staticStats Stats from static scans.
     * @param array $heuristicStats Stats from heuristic analysis.
     * @param array $journeyStats Stats from user journeys.
     * @return array Unified score results including label and sub-scores.
     */
    public function calculateUnifiedScore(array $staticStats, array $heuristicStats, array $journeyStats): array {
        $sScore = $staticStats['score'] ?? 0;
        $hScore = $heuristicStats['score'] ?? null;
        $jScore = $journeyStats['score'] ?? null;
        
        $hasHeuristic = ($heuristicStats['total_pages'] ?? 0) > 0;
        $hasJourneys = ($journeyStats['total_pages'] ?? 0) > 0;
        
        // Mode Determination
        if (!$hasHeuristic && !$hasJourneys) {
            return [
                'score' => $sScore,
                'label' => 'Static Page Only',
                'static_score' => $sScore,
                'heuristic_score' => null,
                'journey_score' => null
            ];
        }
        
        // Composite Calculation
        // Initial weights: 60% Static, 20% Heuristic, 20% Journey
        // If a category is missing, we redistribute its weight proportionally to the others?
        // Actually, simpler: calculate based on what we have.
        
        $totalWeight = 0.6;
        $weightedSum = ($sScore * 0.6);
        
        if ($hasHeuristic) {
            $weightedSum += ($hScore * 0.2);
            $totalWeight += 0.2;
        }
        
        if ($hasJourneys) {
            $weightedSum += ($jScore * 0.2);
            $totalWeight += 0.2;
        }
        
        $composite = $weightedSum / $totalWeight;
        $label = 'FourCore analysis';
        
        // --- SAFETY VALVES ---
        
        // 1. Critical Journey Fail (Journey Score < 40)
        // If journeys exist and are failing critically, cap at 60.
        if ($hasJourneys && $jScore < 40) {
            $composite = min($composite, 60);
            $label = 'Capped (Critical Journey Fail)';
        }
        
        // 2. Critical Heuristic Fail (Heuristic Score < 50)
        // If heuristics exist and are failing significantly, cap at 75.
        // Heuristics are broader than journeys but less "business critical" than a broken flow.
        if ($hasHeuristic && $hScore < 50) {
            $composite = min($composite, 75);
            if ($label === 'FourCore Composite') $label = 'Capped (Heuristic Fail)';
        }
        
        // 3. Static Excellence Floor
        // If Static is great (>90) but Interactive tiers are untested, we don't punish.
        // (Handled by the redistribution logic above)

        return [
            'score' => round($composite),
            'label' => $label,
            'static_score' => $sScore,
            'heuristic_score' => $hScore,
            'journey_score' => $jScore
        ];
    }

    /**
     * Calculate a composite score for a specific scan snapshot.
     * 
     * @param array $snapshot Scan data including issue breakdowns.
     * @param string $targetVersion WCAG version (e.g. '2.2').
     * @param string $targetLevel WCAG level (e.g. 'AA').
     * @return array Score breakdown and issue counts.
     */
    public function calculateScore(array $snapshot, string $targetVersion = '2.2', string $targetLevel = 'AA'): array {
        if (!$snapshot || ($snapshot['total_pages'] ?? 0) <= 0) {
            return [
                'score' => 0, 
                'breakdown' => ['compliance' => 0, 'breadth' => 0, 'excellence' => 0],
                'counts' => ['A'=>0,'AA'=>0,'AAA'=>0,'508'=>0,'BP'=>0,'Review'=>0],
                'total_pages' => 0,
                'target' => "WCAG $targetVersion $targetLevel"
            ];
        }

        $bd = json_decode($snapshot['issue_breakdown'] ?? '{}', true);
        if (!is_array($bd)) $bd = [];
        
        $uniqueBd = isset($snapshot['unique_breakdown']) ? json_decode($snapshot['unique_breakdown'], true) : $bd;
        if (!is_array($uniqueBd)) $uniqueBd = $bd;

        $totalPages = $snapshot['total_pages'];

        // --- TAG CLASSIFICATION ---
        $inScopeTotal = 0;
        $inScopeUniqueCount = 0;
        $inScopeUniqueCriteria = [];
        
        $beyondScopeTotal = 0;
        $beyondScopeUniqueCount = 0;

        $totalA = 0; $totalAA = 0; $totalAAA = 0; $total508 = 0; $totalBP = 0;
        $uniqueA = 0; $uniqueAA = 0; $uniqueAAA = 0; $unique508 = 0; $uniqueBP = 0; $uniqueReview = 0;

        foreach ($bd as $tag => $count) {
            $uniqueCount = $uniqueBd[$tag] ?? 0;
            $classification = $this->classifyTag($tag, $targetVersion, $targetLevel);

            // Basic Counts for UI
            if (str_contains($tag, 'wcag')) {
                if (str_ends_with($tag, 'aaa')) { $totalAAA += $count; $uniqueAAA += $uniqueCount; }
                elseif (str_ends_with($tag, 'aa')) { $totalAA += $count; $uniqueAA += $uniqueCount; }
                elseif (str_ends_with($tag, 'a')) { $totalA += $count; $uniqueA += $uniqueCount; }
            } elseif ($tag === 'section508') {
                $total508 += $count;
                $unique508 += $uniqueCount;
            } elseif ($tag === 'best-practice') {
                $totalBP += $count;
                $uniqueBP += $uniqueCount;
            } elseif ($tag === 'review-item') {
                $uniqueReview += $uniqueCount;
            }

            if ($classification === 'IN_SCOPE') {
                $weight = $this->getTagWeight($tag);
                $inScopeTotal += (($uniqueCount * 0.8) + ($count * 0.2)) * $weight;
                if ($uniqueCount > 0) $inScopeUniqueCriteria[] = $tag;
            } else {
                // Beyond target or Best Practice
                $weight = $this->getTagWeight($tag);
                $beyondScopeTotal += (($uniqueCount * 0.8) + ($count * 0.2)) * $weight;
            }
        }

        // --- SCORE COMPONENT 1: COMPLIANCE DENSITY (60%) ---
        $density = $inScopeTotal / $totalPages;
        $kDensity = 5; 
        $densityScore = $density > 0 ? (100 / (1 + ($density / $kDensity))) : 100;

        // --- SCORE COMPONENT 2: CRITERIA BREADTH (20%) ---
        $uniqueCriteriaCount = count(array_unique($inScopeUniqueCriteria));
        $baseline = 30; // Reduced baseline for targeted criteria
        $breadthPenalty = ($uniqueCriteriaCount / $baseline) * 100;
        $breadthScore = max(0, 100 - $breadthPenalty);

        // --- SCORE COMPONENT 3: EXCELLENCE (20%) ---
        // Excellence is penalized by beyond-scope failures and BP failures
        $excDensity = $beyondScopeTotal / $totalPages;
        $kExc = 15;
        $excScore = $excDensity > 0 ? (100 / (1 + ($excDensity / $kExc))) : 100;

        // FINAL WEIGHTS
        $finalScore = ($densityScore * 0.60) + ($breadthScore * 0.20) + ($excScore * 0.20);
        $finalScore = round($finalScore);

        return [
            'score' => $finalScore,
            'target' => "WCAG $targetVersion $targetLevel",
            'breakdown' => [
                'compliance' => round($densityScore),
                'breadth' => round($breadthScore),
                'excellence' => round($excScore)
            ],
            'counts' => [
                'A' => $totalA,
                'AA' => $totalAA,
                'AAA' => $totalAAA,
                '508' => $total508,
                'BP' => $totalBP,
                'Review' => $bd['review-item'] ?? 0
            ],
            'unique_counts' => [
                'A' => $uniqueA,
                'AA' => $uniqueAA,
                'AAA' => $uniqueAAA,
                '508' => $unique508,
                'BP' => $uniqueBP,
                'Review' => $uniqueReview
            ],
            'total_pages' => $totalPages
        ];
    }

    /**
     * Classify a WCAG tag as IN_SCOPE or BEYOND based on target version and level.
     * 
     * @param string $tag The violation tag (e.g. 'wcag21aa').
     * @param string $targetVersion Target WCAG version.
     * @param string $targetLevel Target WCAG level.
     * @return string 'IN_SCOPE' or 'BEYOND'.
     */
    public function classifyTag(string $tag, string $targetVersion, string $targetLevel): string {
        if ($tag === 'section508') return 'BEYOND'; // Treat as extra-compliance beyond WCAG
        if (!str_contains($tag, 'wcag')) return 'BEYOND'; // Best practice, act rules etc

        // Extract version and level
        // Tag format: wcag2a, wcag21aa, wcag22aaa
        if (!preg_match('/wcag(\d)(\d)?(a+)/', $tag, $m)) return 'BEYOND';
        
        $vMajor = $m[1];
        $vMinor = $m[2] === '' ? 0 : (int)$m[2];
        $level = strlen($m[3]); // 1=A, 2=AA, 3=AAA

        $targetVNum = (float)$targetVersion;
        if ($targetVNum < 2.2) $targetVNum = 2.2; // WCAG 2.2 is the floor
        $tagVNum = (float)($vMajor . '.' . $vMinor);
        
        $targetLvlNum = ['A'=>1, 'AA'=>2, 'AAA'=>3][$targetLevel] ?? 2;

        // In scope if version <= target AND level <= target
        if ($tagVNum <= $targetVNum && $level <= $targetLvlNum) {
            return 'IN_SCOPE';
        }

        return 'BEYOND';
    }

    /**
     * Get the penalty weight for a specific tag.
     * 
     * @param string $tag
     * @return float Weight value (higher means more impact on score).
     */
    private function getTagWeight(string $tag): float {
        if (str_contains($tag, 'wcag')) {
            if (str_ends_with($tag, 'aaa')) return 1.0;
            if (str_ends_with($tag, 'aa')) return 2.0;
            if (str_ends_with($tag, 'a')) return 3.0;
        }
        if ($tag === 'section508') return 2.0;
        if ($tag === 'best-practice') return 0.5;
        return 1.0;
    }
}
