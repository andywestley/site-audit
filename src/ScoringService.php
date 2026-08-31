<?php
/**
 * @file ScoringService.php
 * @description Core engine for calculating accessibility scores and classifying WCAG tags.
 * Employs density-based penalties where unique violation types are weighted higher than total instances.
 * @package Site Audit\Analytics
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

/**
 * Accessibility Scoring Engine
 */
class ScoringService {
    
    // WCAG 3.0 draft mapping: success criterion ID -> [WCAG 3 Category, Outcome Name]
    private static array $WCAG3_MAPPING = [
        'color-contrast' => ['Visual', 'Text Contrast'],
        'color-contrast-image-overlay' => ['Visual', 'Text Contrast'],
        'html-has-lang' => ['Language', 'Primary Language'],
        'image-alt' => ['Vision', 'Text Alternatives'],
        'label' => ['Cognitive', 'Form Labels'],
        'link-name' => ['Keyboard', 'Accessible Names'],
        'tabindex' => ['Keyboard', 'Focus Order'],
        'focus-visible' => ['Keyboard', 'Focus Appearance'],
        'reading-level-high' => ['Cognitive', 'Clear Language'],
        'coga-simplify' => ['Cognitive', 'Simple Vocabulary'],
        'coga-readability' => ['Cognitive', 'Reading Level'],
        'language-mismatch' => ['Language', 'Language Consistency'],
        'meta-viewport' => ['Vision', 'Visual Presentation'],
        'button-name' => ['Keyboard', 'Accessible Names'],
        'document-title' => ['Cognitive', 'Page Titled'],
        'area-alt' => ['Vision', 'Text Alternatives'],
        'video-caption' => ['Hearing', 'Captions'],
        'focus-invisible' => ['Keyboard', 'Focus Appearance'],
        'keyboard-trap' => ['Keyboard', 'Keyboard Access'],
        'vanishing-content' => ['Cognitive', 'Content Timing'],
        'target-size' => ['Motor', 'Target Size'],
        'focus-not-obscured' => ['Keyboard', 'Focus Appearance'],
        'focus-not-obscured-enhanced' => ['Keyboard', 'Focus Appearance'],
        'accessible-authentication' => ['Cognitive', 'Accessible Authentication'],
        'redundant-entry' => ['Cognitive', 'Redundant Entry']
    ];
    
    public function calculateUnifiedScore(array $staticStats, array $heuristicStats, array $journeyStats, array $metadataStats = [], array $contentStats = [], array $insightStats = [], array $valuesStats = [], array $neuroStats = [], array $cogaStats = []): array {
        $sScore = $staticStats['score'] ?? null;
        $hScore = $heuristicStats['score'] ?? null;
        $jScore = $journeyStats['score'] ?? null;
        $mScore = $metadataStats['score'] ?? null;
        $cScore = $contentStats['score'] ?? null;
        $iScore = $insightStats['score'] ?? null;
        $vScore = $valuesStats['score'] ?? null;
        $nScore = $neuroStats['score'] ?? null;
        $cgScore = $cogaStats['score'] ?? null;
        
        $hasStatic = ($staticStats['total_pages'] ?? 0) > 0;
        $hasHeuristic = ($heuristicStats['total_pages'] ?? 0) > 0;
        $hasJourneys = ($journeyStats['total_pages'] ?? 0) > 0;
        $hasMetadata = ($metadataStats['total_pages'] ?? 0) > 0;
        $hasContent = ($contentStats['total_pages'] ?? 0) > 0;
        $hasInsights = ($insightStats['total_pages'] ?? 0) > 0;
        $hasValues = !empty($valuesStats) && ($valuesStats['total_matches'] ?? 0) > 0;
        $hasNeuro = !empty($neuroStats) && ($neuroStats['total_pages'] ?? 0) > 0;
        $hasCoga = !empty($cogaStats) && ($cogaStats['total_pages'] ?? 0) > 0;
        
        // Mode Determination
        if (!$hasStatic && !$hasHeuristic && !$hasJourneys && !$hasMetadata && !$hasContent && !$hasInsights && !$hasValues && !$hasNeuro && !$hasCoga) {
            return [
                'score' => 0,
                'label' => 'No Data Available',
                'static_score' => null,
                'heuristic_score' => null,
                'journey_score' => null,
                'metadata_score' => null,
                'content_score' => null,
                'insights_score' => null,
                'values_score' => null,
                'neuro_score' => null
            ];
        }
        
        // Composite Calculation
        // Base Weights adjusted for neurodivergence: 20% Static, 10% Heuristic, 15% Journey, 10% Metadata, 15% Content, 10% Insights, 10% Neurodivergence, 10% Brand Values
        
        $totalWeight = 0;
        $weightedSum = 0;
        
        if ($hasStatic && $sScore !== null) {
            $weightedSum += ($sScore * 0.20);
            $totalWeight += 0.20;
        }

        if ($hasHeuristic && $hScore !== null) {
            $weightedSum += ($hScore * 0.10);
            $totalWeight += 0.10;
        }
        
        if ($hasJourneys && $jScore !== null) {
            $weightedSum += ($jScore * 0.15);
            $totalWeight += 0.15;
        }

        if ($hasMetadata && $mScore !== null) {
            $weightedSum += ($mScore * 0.10);
            $totalWeight += 0.10;
        }

        if ($hasContent && $cScore !== null) {
            $weightedSum += ($cScore * 0.15);
            $totalWeight += 0.15;
        }

        if ($hasInsights && $iScore !== null) {
            $weightedSum += ($iScore * 0.10);
            $totalWeight += 0.10;
        }

        if ($hasNeuro && $nScore !== null) {
            $weightedSum += ($nScore * 0.10);
            $totalWeight += 0.10;
        }

        if ($hasValues && $vScore !== null) {
            $weightedSum += ($vScore * 0.10);
            $totalWeight += 0.10;
        }

        if ($hasCoga && $cgScore !== null) {
            $weightedSum += ($cgScore * 0.10);
            $totalWeight += 0.10;
        }
        
        $composite = $totalWeight > 0 ? ($weightedSum / $totalWeight) : 0;
        $label = 'Site Audit unified model';
        
        // --- SAFETY VALVES ---
        
        // 1. Critical Journey Fail (Journey Score < 40)
        if ($hasJourneys && $jScore !== null && $jScore < 40) {
            $composite = min($composite, 60);
            $label = 'Capped (Critical Journey Fail)';
        }
        
        // 2. Critical Heuristic Fail (Heuristic Score < 50)
        if ($hasHeuristic && $hScore !== null && $hScore < 50) {
            $composite = min($composite, 75);
            if ($label !== 'Capped (Critical Journey Fail)') $label = 'Capped (Heuristic Fail)';
        }
        
        return [
            'score' => (int)round($composite),
            'label' => $label,
            'static_score' => $sScore,
            'heuristic_score' => $hScore,
            'journey_score' => $jScore,
            'metadata_score' => $mScore,
            'content_score' => $cScore,
            'insights_score' => $iScore,
            'values_score' => $vScore,
            'neuro_score' => $nScore,
            'coga_score' => $cgScore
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
    public function calculateScore(array $snapshot, string $targetVersion = '2.2', string $targetLevel = 'AA', ?string $engine = null): array {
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

        $totalA = 0; $totalAA = 0; $totalAAA = 0; $total508 = 0; $totalBP = 0; $totalBV = 0;
        $uniqueA = 0; $uniqueAA = 0; $uniqueAAA = 0; $unique508 = 0; $uniqueBP = 0; $uniqueReview = 0; $uniqueBV = 0;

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
            } elseif ($tag === 'brand-value') {
                $totalBV += $count;
                $uniqueBV += $uniqueCount;
            } elseif ($tag === 'review-item') {
                $uniqueReview += $uniqueCount;
            }

            $isInScopeEngine = in_array($engine, ['metadata', 'content', 'insights', 'heuristic', 'heuristics', 'values', 'coga', 'neurodivergence']);
            
            if ($classification === 'IN_SCOPE' || $isInScopeEngine) {
                $weight = $this->getTagWeight($tag);
                // For non-WCAG engines, if we don't have a weight for the tag (like metadata keys), default to 1.0 or use BP weight
                if ($isInScopeEngine && !str_contains($tag, 'wcag')) {
                    $weight = 1.0; 
                }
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
        $baseline = 86; // Now baseline is the full WCAG 2.2 set
        $breadthPenalty = ($uniqueCriteriaCount > 0) ? ($uniqueCriteriaCount / $baseline) * 100 : 0;
        $breadthScore = max(0, 100 - $breadthPenalty);

        // --- SCORE COMPONENT 3: EXCELLENCE (20%) ---
        // Excellence is penalized by beyond-scope failures and BP failures
        $excDensity = $beyondScopeTotal / $totalPages;
        $kExc = 15;
        $excScore = $excDensity > 0 ? (100 / (1 + ($excDensity / $kExc))) : 100;

        // FINAL WEIGHTS
        $finalScoreRaw = ($densityScore * 0.60) + ($breadthScore * 0.20) + ($excScore * 0.20);
        $finalScore = round($finalScoreRaw);

        return [
            'score' => (int)$finalScore,
            'score_raw' => $finalScoreRaw,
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
                'BV' => $totalBV,
                'Review' => $bd['review-item'] ?? 0
            ],
            'unique_counts' => [
                'A' => $uniqueA,
                'AA' => $uniqueAA,
                'AAA' => $uniqueAAA,
                '508' => $unique508,
                'BP' => $uniqueBP,
                'BV' => $uniqueBV,
                'Review' => $uniqueReview
            ],
            'total_pages' => $totalPages
        ];
    }

    /**
     * Calculate the point impact (score gain) of resolving a specific issue / set of occurrences.
     * 
     * @param array $snapshot Current snapshot with issue_breakdown and unique_breakdown.
     * @param array $tagsToRemove Key-value array of [tag => count_to_remove].
     * @param array $uniqueTagsToRemove Key-value array of [tag => unique_count_to_remove].
     * @param string $targetVersion
     * @param string $targetLevel
     * @param string|null $engine
     * @return float Score delta (e.g. +4.2).
     */
    public function calculateIssueImpact(
        array $snapshot, 
        array $tagsToRemove, 
        array $uniqueTagsToRemove = [], 
        string $targetVersion = '2.2', 
        string $targetLevel = 'AA', 
        ?string $engine = null
    ): float {
        $current = $this->calculateScore($snapshot, $targetVersion, $targetLevel, $engine);
        $currentScore = $current['score'];

        $bd = json_decode($snapshot['issue_breakdown'] ?? '{}', true);
        if (!is_array($bd)) $bd = [];
        $uniqueBd = isset($snapshot['unique_breakdown']) ? json_decode($snapshot['unique_breakdown'], true) : $bd;
        if (!is_array($uniqueBd)) $uniqueBd = $bd;

        // Create hypothetical snapshot with removed tags
        $hypotheticalBd = $bd;
        foreach ($tagsToRemove as $tag => $count) {
            if (isset($hypotheticalBd[$tag])) {
                $hypotheticalBd[$tag] = max(0, $hypotheticalBd[$tag] - (int)$count);
            }
        }

        $hypotheticalUniqueBd = $uniqueBd;
        foreach ($uniqueTagsToRemove as $tag => $uCount) {
            if (isset($hypotheticalUniqueBd[$tag])) {
                $hypotheticalUniqueBd[$tag] = max(0, $hypotheticalUniqueBd[$tag] - (int)$uCount);
            }
        }

        $hypoSnapshot = $snapshot;
        $hypoSnapshot['issue_breakdown'] = json_encode($hypotheticalBd);
        $hypoSnapshot['unique_breakdown'] = json_encode($hypotheticalUniqueBd);

        $hypoResult = $this->calculateScore($hypoSnapshot, $targetVersion, $targetLevel, $engine);
        $hypoScore = $hypoResult['score'];

        return round(max(0, $hypoScore - $currentScore), 1);
    }

    /**
     * Calculate points saved/protected by active remediations.
     * 
     * @param array $activeSnapshot Snapshot containing current active issues.
     * @param array $remediatedTags Breakdown of remediated issues [tag => count].
     * @param array $remediatedUniqueTags Breakdown of remediated unique issues [tag => unique_count].
     * @param string $targetVersion
     * @param string $targetLevel
     * @param string|null $engine
     * @return array ['current_score' => int, 'baseline_score' => int, 'points_saved' => float]
     */
    public function calculateRemediationLift(
        array $activeSnapshot,
        array $remediatedTags,
        array $remediatedUniqueTags = [],
        string $targetVersion = '2.2',
        string $targetLevel = 'AA',
        ?string $engine = null
    ): array {
        $current = $this->calculateScore($activeSnapshot, $targetVersion, $targetLevel, $engine);
        $currentScore = $current['score'];

        $bd = json_decode($activeSnapshot['issue_breakdown'] ?? '{}', true);
        if (!is_array($bd)) $bd = [];
        $uniqueBd = isset($activeSnapshot['unique_breakdown']) ? json_decode($activeSnapshot['unique_breakdown'], true) : $bd;
        if (!is_array($uniqueBd)) $uniqueBd = $bd;

        // Baseline includes both active and remediated issues
        $baselineBd = $bd;
        foreach ($remediatedTags as $tag => $count) {
            $baselineBd[$tag] = ($baselineBd[$tag] ?? 0) + (int)$count;
        }

        $baselineUniqueBd = $uniqueBd;
        foreach ($remediatedUniqueTags as $tag => $uCount) {
            $baselineUniqueBd[$tag] = ($baselineUniqueBd[$tag] ?? 0) + (int)$uCount;
        }

        $baselineSnapshot = $activeSnapshot;
        $baselineSnapshot['issue_breakdown'] = json_encode($baselineBd);
        $baselineSnapshot['unique_breakdown'] = json_encode($baselineUniqueBd);

        $baselineResult = $this->calculateScore($baselineSnapshot, $targetVersion, $targetLevel, $engine);
        $baselineScore = $baselineResult['score'];

        $pointsSaved = round(max(0, $currentScore - $baselineScore), 1);

        return [
            'current_score' => $currentScore,
            'baseline_score' => $baselineScore,
            'points_saved' => $pointsSaved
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
        if ($tag === 'section508') return 'BEYOND'; 
        if (!str_contains($tag, 'wcag')) return 'BEYOND'; 

        // 1. Handle Versioned Level Tags (e.g., wcag22aa)
        if (preg_match('/wcag(\d)(\d)?(a+)/', $tag, $m)) {
            $vMajor = $m[1];
            $vMinor = $m[2] === '' ? 0 : (int)$m[2];
            $level = strlen($m[3]); 
            $tagVNum = (float)($vMajor . '.' . $vMinor);
        } 
        // 2. Handle Specific Criteria Tags (e.g., wcag111 or wcag2411)
        elseif (preg_match('/wcag(\d)(\d)(\d{1,2})/', $tag, $m)) {
            // We need to know the level and version of this specific criterion.
            // Since we know 2.2 is the standard, we focus on whether it's A, AA, or AAA.
            $criteriaLevels = [
                '111'=>1, '121'=>1, '122'=>1, '123'=>1, '131'=>1, '132'=>1, '133'=>1, '141'=>1, '211'=>1, '212'=>1, '214'=>1, '221'=>1, '222'=>1, '231'=>1, '241'=>1, '242'=>1, '243'=>1, '244'=>1, '251'=>1, '252'=>1, '253'=>1, '254'=>1, '311'=>1, '321'=>1, '322'=>1, '331'=>1, '332'=>1, '411'=>1, '412'=>1,
                '124'=>2, '125'=>2, '134'=>2, '135'=>2, '143'=>2, '144'=>2, '145'=>2, '1410'=>2, '1411'=>2, '1412'=>2, '1413'=>2, '245'=>2, '246'=>2, '247'=>2, '2411'=>2, '257'=>2, '258'=>2, '312'=>2, '323'=>2, '324'=>2, '326'=>2, '333'=>2, '334'=>2, '337'=>2, '338'=>2, '413'=>2,
                '126'=>3, '127'=>3, '128'=>3, '129'=>3, '136'=>3, '146'=>3, '147'=>3, '148'=>3, '149'=>3, '213'=>3, '223'=>3, '224'=>3, '225'=>3, '226'=>3, '232'=>3, '233'=>3, '248'=>3, '249'=>3, '2410'=>3, '2412'=>3, '2413'=>3, '255'=>3, '256'=>3, '313'=>3, '314'=>3, '315'=>3, '316'=>3, '325'=>3, '335'=>3, '336'=>3, '339'=>3
            ];
            $cid = $m[1] . $m[2] . $m[3];
            $level = $criteriaLevels[$cid] ?? 2; // Default to AA if unknown
            $tagVNum = 2.0; // Most are 2.0+
        } else {
            return 'BEYOND';
        }

        $targetVNum = (float)$targetVersion;
        if ($targetVNum < 2.2) $targetVNum = 2.2; 
        
        $targetLvlNum = ['A'=>1, 'AA'=>2, 'AAA'=>3][$targetLevel] ?? 2;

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
        if ($tag === 'brand-value') return 0.5;
        return 1.0;
    }

    /**
     * Calculate a site-wide resonance score (0-100) from a values snapshot.
     */
    public function calculateValuesScore(array $snapshot): array {
        $aggregates = $snapshot['aggregates'] ?? [];
        if (empty($aggregates)) {
            return ['score' => 0, 'total_matches' => 0, 'total_occurrences' => 0, 'resonating_pages' => 0];
        }

        $totalAvgResonance = 0;
        $allMatches = 0;
        $allOccurrences = 0;
        foreach ($aggregates as $agg) {
            $totalAvgResonance += ($agg['avg_score'] ?? 0);
            $allMatches += ($agg['total_matches'] ?? 0);
            $allOccurrences += ($agg['total_occurrences'] ?? 0);
        }

        $siteResonance = count($aggregates) > 0 ? round($totalAvgResonance / count($aggregates), 1) : 0;
        
        return [
            'score' => (int)min(100, round($siteResonance * 2)), // Normalized score (e.g. 10% resonance is 20/100)
            'resonance' => $siteResonance,
            'total_matches' => $allMatches,
            'total_occurrences' => $allOccurrences,
            'resonating_pages' => $snapshot['total_resonating_pages'] ?? 0,
            'total_values' => $snapshot['total_values'] ?? 0
        ];
    }

    /**
     * Calculate an experimental WCAG 3.0 Preview score based on existing snapshot data.
     * 
     * @param array $snapshot
     * @return array WCAG 3.0 Preview metrics (scores 0-4 per category).
     */
    public function calculateWcag3Preview(array $snapshot): array {
        // Use code_breakdown (rule IDs like 'color-contrast') for mapping, 
        // fall back to issue_breakdown (WCAG tags) if code_breakdown is missing.
        $bd = json_decode($snapshot['code_breakdown'] ?? $snapshot['issue_breakdown'] ?? '{}', true);
        if (!is_array($bd)) $bd = [];
        
        $totalPages = max(1, $snapshot['total_pages'] ?? 1);
        
        $categories = [
            'Vision' => ['count' => 0, 'total' => 0],
            'Visual' => ['count' => 0, 'total' => 0],
            'Hearing' => ['count' => 0, 'total' => 0],
            'Motor' => ['count' => 0, 'total' => 0],
            'Keyboard' => ['count' => 0, 'total' => 0],
            'Cognitive' => ['count' => 0, 'total' => 0],
            'Language' => ['count' => 0, 'total' => 0]
        ];

        foreach ($bd as $tag => $count) {
            // Find the rule code if the tag is a criterion
            $code = $tag; 
            if (isset(self::$WCAG3_MAPPING[$code])) {
                $cat = self::$WCAG3_MAPPING[$code][0];
                if (isset($categories[$cat])) {
                    $categories[$cat]['count'] += $count;
                    $categories[$cat]['total']++;
                }
            }
        }

        $scores = [];
        $totalSum = 0;
        $activeCats = 0;
        $allAbove35 = true;

        foreach ($categories as $name => $stats) {
            $density = $stats['count'] / $totalPages;
            // Map density to 0-4 scale. 
            // 0 issues = 4.0, >2 issues per page = 0.0
            $score = max(0, 4.0 - ($density * 2));
            $scores[$name] = round($score, 1);
            
            $totalSum += $score;
            $activeCats++;
            if ($score < 3.5) $allAbove35 = false;
        }

        $avgScore = $activeCats > 0 ? round($totalSum / $activeCats, 1) : 4.0;
        $isBronze = ($avgScore >= 3.5 && $allAbove35);

        return [
            'average_score' => $avgScore,
            'category_scores' => $scores,
            'bronze_eligible' => $isBronze,
            'status' => $isBronze ? 'Bronze' : 'Below Bronze',
            'note' => 'Experimental WCAG 3.0 (Draft) Preview'
        ];
    }

    /**
     * Convert a numeric 0-100 score to a human-readable status.
     * 
     * @param int|float $score
     * @return string
     */
    public function getHealthStatus($score): string {
        if ($score >= 90) return "EXCELLENT";
        if ($score >= 70) return "FAIR";
        return "POOR";
    }
}
