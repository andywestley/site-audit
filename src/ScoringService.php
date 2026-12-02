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
    
    /**
     * WCAG 3.0 Working Draft outcome mapping.
     * Maps rule code -> [Outcome Category, Outcome Name, Requirement Type (foundational|supplemental), Is Critical Error].
     */
    private static array $WCAG3_MAPPING = [
        // Text Alternatives (including Documents/PDF)
        'image-alt'                   => ['Text Alternatives', 'Text Alternatives', 'foundational', false],
        'area-alt'                    => ['Text Alternatives', 'Text Alternatives', 'foundational', false],
        'input-image-alt'             => ['Text Alternatives', 'Text Alternatives', 'foundational', false],
        'object-alt'                  => ['Text Alternatives', 'Text Alternatives', 'foundational', false],
        'svg-img-alt'                 => ['Text Alternatives', 'Text Alternatives', 'foundational', false],
        'role-img-alt'                => ['Text Alternatives', 'Text Alternatives', 'foundational', false],
        'pdf-alt'                     => ['Text Alternatives', 'Document Text Alternatives', 'foundational', false],
        'document-missing-alt'        => ['Text Alternatives', 'Document Text Alternatives', 'foundational', false],

        // Contrast & Visual Presentation
        'color-contrast'              => ['Contrast & Visual Presentation', 'Text Contrast', 'foundational', false],
        'color-contrast-image-overlay'=> ['Contrast & Visual Presentation', 'Text Contrast', 'foundational', false],
        'apca-contrast'               => ['Contrast & Visual Presentation', 'Perceptual Contrast (APCA)', 'supplemental', false],
        'meta-viewport'               => ['Contrast & Visual Presentation', 'Visual Presentation & Zoom', 'foundational', false],
        'target-size'                 => ['Contrast & Visual Presentation', 'Target Size', 'supplemental', false],

        // Audio & Video
        'video-caption'               => ['Audio & Video', 'Captions', 'foundational', false],
        'audio-caption'               => ['Audio & Video', 'Captions', 'foundational', false],
        'no-autoplay-audio'           => ['Audio & Video', 'Audio Control', 'foundational', true],

        // Keyboard & Focus
        'keyboard-trap'               => ['Keyboard & Focus', 'No Keyboard Traps', 'foundational', true],
        'tabindex'                    => ['Keyboard & Focus', 'Focus Order', 'foundational', false],
        'focus-visible'               => ['Keyboard & Focus', 'Focus Appearance', 'foundational', false],
        'focus-invisible'             => ['Keyboard & Focus', 'Focus Appearance', 'foundational', false],
        'focus-not-obscured'          => ['Keyboard & Focus', 'Focus Not Obscured', 'foundational', false],
        'focus-not-obscured-enhanced' => ['Keyboard & Focus', 'Focus Not Obscured (Enhanced)', 'supplemental', false],
        'button-name'                 => ['Keyboard & Focus', 'Accessible Names', 'foundational', true],
        'link-name'                   => ['Keyboard & Focus', 'Accessible Names', 'foundational', true],

        // Forms & Error Handling
        'label'                       => ['Forms & Error Handling', 'Form Labels', 'foundational', false],
        'select-name'                 => ['Forms & Error Handling', 'Form Labels', 'foundational', false],
        'accessible-authentication'   => ['Forms & Error Handling', 'Accessible Authentication', 'foundational', true],
        'COG.BLOCKED_PASTE'           => ['Forms & Error Handling', 'Accessible Authentication', 'foundational', true],
        'redundant-entry'             => ['Forms & Error Handling', 'Redundant Entry', 'supplemental', false],

        // Clear Language & Cognitive
        'html-has-lang'               => ['Clear Language & Cognitive', 'Primary Language', 'foundational', false],
        'html-lang-valid'             => ['Clear Language & Cognitive', 'Primary Language', 'foundational', false],
        'language-mismatch'           => ['Clear Language & Cognitive', 'Language Consistency', 'supplemental', false],
        'reading-level-high'          => ['Clear Language & Cognitive', 'Reading Level', 'supplemental', false],
        'coga-simplify'               => ['Clear Language & Cognitive', 'Simple Vocabulary', 'supplemental', false],
        'coga-readability'            => ['Clear Language & Cognitive', 'Clear Language', 'supplemental', false],
        'COG.COMPLEX_WORDING'         => ['Clear Language & Cognitive', 'Clear Language', 'supplemental', false],
        'document-title'              => ['Clear Language & Cognitive', 'Page Titled', 'foundational', false],

        // Navigation & Structure
        'heading-order'               => ['Navigation & Structure', 'Clear Headings', 'foundational', false],
        'HEADING_SKIPPED'             => ['Navigation & Structure', 'Clear Headings', 'foundational', false],
        'NO_HEADING'                  => ['Navigation & Structure', 'Clear Headings', 'foundational', false],
        'landmark-one-main'           => ['Navigation & Structure', 'Landmarks & Regions', 'foundational', false],
        'region'                      => ['Navigation & Structure', 'Landmarks & Regions', 'foundational', false],
        'bypass'                      => ['Navigation & Structure', 'Skip Navigation', 'foundational', false],
        'aria-valid-attr'             => ['Navigation & Structure', 'Programmatic Structure', 'foundational', false],
        'aria-required-attr'          => ['Navigation & Structure', 'Programmatic Structure', 'foundational', false],
        'aria-roles'                  => ['Navigation & Structure', 'Programmatic Structure', 'foundational', false],
        'pdf-tagged'                  => ['Navigation & Structure', 'Document Structure', 'foundational', false],
        'untagged-pdf'                => ['Navigation & Structure', 'Document Structure', 'foundational', false],
        'pdf-title'                   => ['Clear Language & Cognitive', 'Document Titled', 'foundational', false],
        'pdf-lang'                    => ['Clear Language & Cognitive', 'Document Language', 'foundational', false],

        // Timing & Motion
        'vanishing-content'           => ['Timing & Motion', 'Content Timing', 'foundational', false],
        'meta-refresh'                => ['Timing & Motion', 'Auto-Refresh Control', 'foundational', true],
        'blink'                       => ['Timing & Motion', 'Flashing & Distraction', 'foundational', true],
        'marquee'                     => ['Timing & Motion', 'Flashing & Distraction', 'foundational', true],
    ];

    /**
     * Fallback mapping from WCAG 2.x criteria tags to WCAG 3.0 Outcome Categories.
     */
    private static array $WCAG3_TAG_FALLBACK = [
        'wcag111'  => ['Text Alternatives', 'Text Alternatives', 'foundational', false],
        'wcag121'  => ['Audio & Video', 'Media Alternatives', 'foundational', false],
        'wcag122'  => ['Audio & Video', 'Captions', 'foundational', false],
        'wcag123'  => ['Audio & Video', 'Audio Description', 'foundational', false],
        'wcag143'  => ['Contrast & Visual Presentation', 'Text Contrast', 'foundational', false],
        'wcag144'  => ['Contrast & Visual Presentation', 'Text Resize', 'foundational', false],
        'wcag148'  => ['Contrast & Visual Presentation', 'Visual Presentation', 'supplemental', false],
        'wcag1410' => ['Contrast & Visual Presentation', 'Reflow', 'foundational', false],
        'wcag1411' => ['Contrast & Visual Presentation', 'Non-Text Contrast', 'foundational', false],
        'wcag1412' => ['Contrast & Visual Presentation', 'Text Spacing', 'foundational', false],
        'wcag258'  => ['Contrast & Visual Presentation', 'Target Size', 'supplemental', false],
        'wcag211'  => ['Keyboard & Focus', 'Keyboard Access', 'foundational', false],
        'wcag212'  => ['Keyboard & Focus', 'No Keyboard Traps', 'foundational', true],
        'wcag243'  => ['Keyboard & Focus', 'Focus Order', 'foundational', false],
        'wcag247'  => ['Keyboard & Focus', 'Focus Appearance', 'foundational', false],
        'wcag2411' => ['Keyboard & Focus', 'Focus Not Obscured', 'foundational', false],
        'wcag331'  => ['Forms & Error Handling', 'Error Identification', 'foundational', false],
        'wcag332'  => ['Forms & Error Handling', 'Form Labels', 'foundational', false],
        'wcag333'  => ['Forms & Error Handling', 'Error Suggestion', 'foundational', false],
        'wcag337'  => ['Forms & Error Handling', 'Redundant Entry', 'supplemental', false],
        'wcag338'  => ['Forms & Error Handling', 'Accessible Authentication', 'foundational', true],
        'wcag311'  => ['Clear Language & Cognitive', 'Primary Language', 'foundational', false],
        'wcag312'  => ['Clear Language & Cognitive', 'Language Consistency', 'supplemental', false],
        'wcag313'  => ['Clear Language & Cognitive', 'Unusual Words', 'supplemental', false],
        'wcag315'  => ['Clear Language & Cognitive', 'Reading Level', 'supplemental', false],
        'wcag131'  => ['Navigation & Structure', 'Programmatic Structure', 'foundational', false],
        'wcag132'  => ['Navigation & Structure', 'Meaningful Sequence', 'foundational', false],
        'wcag241'  => ['Navigation & Structure', 'Skip Navigation', 'foundational', false],
        'wcag242'  => ['Clear Language & Cognitive', 'Page Titled', 'foundational', false],
        'wcag244'  => ['Navigation & Structure', 'Link Purpose', 'foundational', false],
        'wcag412'  => ['Navigation & Structure', 'Name, Role, Value', 'foundational', false],
        'wcag221'  => ['Timing & Motion', 'Timing Adjustable', 'foundational', false],
        'wcag222'  => ['Timing & Motion', 'Pause, Stop, Hide', 'foundational', false],
        'wcag231'  => ['Timing & Motion', 'Seizures & Flashing', 'foundational', true],
    ];

    /**
     * Total number of rule definitions per engine for calculating Criteria Breadth penalties.
     */
    public static array $ENGINE_BASELINES = [
        'ux' => 11,
        'heuristic' => 8,
        'heuristics' => 8,
        'coga' => 12,
        'neurodivergence' => 8,
        'values' => 6,
        'content' => 10,
        'metadata' => 8,
        'insights' => 6,
        'journey' => 10,
        'journeys' => 10
    ];
    
    public function calculateUnifiedScore(array $staticStats, array $heuristicStats, array $journeyStats, array $metadataStats = [], array $contentStats = [], array $insightStats = [], array $valuesStats = [], array $neuroStats = [], array $cogaStats = [], array $uxStats = []): array {
        $sScore = $staticStats['score'] ?? null;
        $hScore = $heuristicStats['score'] ?? null;
        $jScore = $journeyStats['score'] ?? null;
        $mScore = $metadataStats['score'] ?? null;
        $cScore = $contentStats['score'] ?? null;
        $iScore = $insightStats['score'] ?? null;
        $vScore = $valuesStats['score'] ?? null;
        $nScore = $neuroStats['score'] ?? null;
        $cgScore = $cogaStats['score'] ?? null;
        $uxScore = $uxStats['score'] ?? null;
        
        $hasStatic = ($staticStats['total_pages'] ?? 0) > 0;
        $hasHeuristic = ($heuristicStats['total_pages'] ?? 0) > 0;
        $hasJourneys = ($journeyStats['total_pages'] ?? 0) > 0;
        $hasMetadata = ($metadataStats['total_pages'] ?? 0) > 0;
        $hasContent = ($contentStats['total_pages'] ?? 0) > 0;
        $hasInsights = ($insightStats['total_pages'] ?? 0) > 0;
        $hasValues = !empty($valuesStats) && ($valuesStats['total_matches'] ?? 0) > 0;
        $hasNeuro = !empty($neuroStats) && ($neuroStats['total_pages'] ?? 0) > 0;
        $hasCoga = !empty($cogaStats) && ($cogaStats['total_pages'] ?? 0) > 0;
        $hasUx = !empty($uxStats) && ($uxStats['total_pages'] ?? 0) > 0;
        
        // Mode Determination
        if (!$hasStatic && !$hasHeuristic && !$hasJourneys && !$hasMetadata && !$hasContent && !$hasInsights && !$hasValues && !$hasNeuro && !$hasCoga && !$hasUx) {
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
                'neuro_score' => null,
                'coga_score' => null,
                'ux_score' => null
            ];
        }
        
        // Composite Calculation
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

        if ($hasUx && $uxScore !== null) {
            $weightedSum += ($uxScore * 0.10);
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
            'coga_score' => $cgScore,
            'ux_score' => $uxScore
        ];
    }

    /**
     * Calculate pure accessibility score combining only active accessibility engines:
     * - Static WCAG (axe-core)
     * - Interaction Heuristics
     * - User Journeys
     * - COGA (Cognitive Accessibility)
     * - Neurodivergence
     * 
     * Explicitly omits: Metadata/SEO, Content NLP, Lighthouse Insights, Brand Values.
     */
    public function calculateAccessibilityScore(array $staticStats, array $heuristicStats, array $journeyStats, array $neuroStats = [], array $cogaStats = []): array {
        $sScore = $staticStats['score'] ?? null;
        $hScore = $heuristicStats['score'] ?? null;
        $jScore = $journeyStats['score'] ?? null;
        $nScore = $neuroStats['score'] ?? null;
        $cgScore = $cogaStats['score'] ?? null;
        
        $hasStatic = ($staticStats['total_pages'] ?? 0) > 0;
        $hasHeuristic = ($heuristicStats['total_pages'] ?? 0) > 0;
        $hasJourneys = ($journeyStats['total_pages'] ?? 0) > 0;
        $hasNeuro = !empty($neuroStats) && ($neuroStats['total_pages'] ?? 0) > 0;
        $hasCoga = !empty($cogaStats) && ($cogaStats['total_pages'] ?? 0) > 0;

        if (!$hasStatic && !$hasHeuristic && !$hasJourneys && !$hasNeuro && !$hasCoga) {
            return [
                'score' => 0,
                'label' => 'No Accessibility Data',
                'static_score' => null,
                'heuristic_score' => null,
                'journey_score' => null,
                'neuro_score' => null,
                'coga_score' => null
            ];
        }

        $totalWeight = 0;
        $weightedSum = 0;

        // Base Accessibility Weights: Static 35%, Heuristic 20%, Journey 15%, COGA 15%, Neurodivergence 15%
        if ($hasStatic && $sScore !== null) {
            $weightedSum += ($sScore * 0.35);
            $totalWeight += 0.35;
        }
        if ($hasHeuristic && $hScore !== null) {
            $weightedSum += ($hScore * 0.20);
            $totalWeight += 0.20;
        }
        if ($hasJourneys && $jScore !== null) {
            $weightedSum += ($jScore * 0.15);
            $totalWeight += 0.15;
        }
        if ($hasCoga && $cgScore !== null) {
            $weightedSum += ($cgScore * 0.15);
            $totalWeight += 0.15;
        }
        if ($hasNeuro && $nScore !== null) {
            $weightedSum += ($nScore * 0.15);
            $totalWeight += 0.15;
        }

        $score = $totalWeight > 0 ? round($weightedSum / $totalWeight, 1) : 0;

        return [
            'score' => $score,
            'label' => 'Accessibility Compliance Model',
            'static_score' => $sScore,
            'heuristic_score' => $hScore,
            'journey_score' => $jScore,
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

            $isInScopeEngine = in_array($engine, ['metadata', 'content', 'insights', 'heuristic', 'heuristics', 'values', 'coga', 'neurodivergence', 'ux', 'issues', 'overview', null]);
            
            if ($classification === 'IN_SCOPE' || $isInScopeEngine) {
                $weight = $this->getTagWeight($tag);
                // For non-WCAG engines/tags, if we don't have a weight for the tag, default to 1.0 or use BP weight
                if (!str_contains($tag, 'wcag')) {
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
        $isSpecializedEngine = $engine !== null && isset(self::$ENGINE_BASELINES[$engine]);
        $baseline = $isSpecializedEngine ? self::$ENGINE_BASELINES[$engine] : 86; // 86 for WCAG 2.2 criteria set

        if ($isSpecializedEngine) {
            // For specialized engines, measure breadth against distinct rule violations rather than generic WCAG tags
            $uniqueRuleCount = (int)($snapshot['total_unique_issues'] ?? 0);
            if ($uniqueRuleCount <= 0) {
                // Fallback: sum unique counts from unique_breakdown or count distinct in-scope tags
                $uniqueRuleCount = !empty($uniqueBd) ? (int)array_sum($uniqueBd) : count(array_unique($inScopeUniqueCriteria));
            }
            if (empty($inScopeUniqueCriteria) && empty($uniqueBd) && ($snapshot['total_unique_issues'] ?? 0) <= 0) {
                $uniqueCriteriaCount = 0;
            } else {
                $uniqueCriteriaCount = min($baseline, max(0, $uniqueRuleCount));
            }
        } else {
            $uniqueCriteriaCount = count(array_unique($inScopeUniqueCriteria));
        }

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
     * Standard WCAG 3.0 Organizational / Process Assertions required for Silver & Gold tiers.
     */
    public static array $WCAG3_ASSERTIONS = [
        'usability_testing_disabled_users' => [
            'label'       => 'Usability Testing with Disabled Users',
            'description' => 'Regular task-based testing conducted with assistive technology and disabled participants.',
        ],
        'plain_language_style_guide' => [
            'label'       => 'Plain-Language & Editorial Style Guide',
            'description' => 'Documented content guidelines enforcing clear language, headings, and cognitive accessibility.',
        ],
        'staff_a11y_training' => [
            'label'       => 'Staff Accessibility Training Program',
            'description' => 'Ongoing role-specific accessibility training for developers, designers, and content authors.',
        ],
        'remediation_sla' => [
            'label'       => 'Documented Remediation SLA & Governance',
            'description' => 'Defined triage, prioritization, and turnaround targets for resolving accessibility barriers.',
        ],
        'published_a11y_statement' => [
            'label'       => 'Published & Maintained Accessibility Statement',
            'description' => 'Public statement with contact mechanism, review date, and known-issues disclosure.',
        ],
    ];

    /**
     * Resolve WCAG 3.0 Assertions for a site, merging explicit JSON attestations with auto-detected statement signals.
     *
     * @param array $site Site row from DB.
     * @return array Keyed by assertion key -> ['verified' => bool, 'auto_detected' => bool, 'evidence_url' => string, 'notes' => string].
     */
    public static function resolveAssertionsForSite(array $site): array {
        $raw = json_decode((string)($site['wcag3_assertions'] ?? '{}'), true);
        if (!is_array($raw)) {
            $raw = [];
        }

        $resolved = [];
        foreach (self::$WCAG3_ASSERTIONS as $key => $meta) {
            $entry = is_array($raw[$key] ?? null) ? $raw[$key] : [];
            $explicit = !empty($entry['verified']);
            $auto = false;

            if ($key === 'usability_testing_disabled_users' && !empty($site['statement_assess_user_testing'])) {
                $auto = true;
            } elseif ($key === 'published_a11y_statement' && (!empty($site['statement_review_date']) || !empty($site['statement_contact_email']))) {
                $auto = true;
            }

            $resolved[$key] = [
                'verified'      => $explicit || $auto,
                'auto_detected' => !$explicit && $auto,
                'evidence_url'  => (string)($entry['evidence_url'] ?? ''),
                'notes'         => (string)($entry['notes'] ?? ''),
            ];
        }

        return $resolved;
    }

    /**
     * Calculate a WCAG 3.0 Working Draft Readiness score across one or more engine snapshots.
     * Supports either a single snapshot array (legacy) or an associative array of engine snapshots
     * keyed by engine name (e.g. ['static' => ..., 'heuristic' => ..., 'journey' => ..., 'content' => ..., 'coga' => ..., 'neurodivergence' => ...]).
     *
     * @param array $snapshots Single snapshot or ['engine' => snapshot] map.
     * @param array $assertions Optional resolved assertions map (from resolveAssertionsForSite) or raw assertion booleans.
     * @return array WCAG 3.0 Readiness metrics (0-4 outcome scores, Foundational/Supplemental, Critical Error gates, Bronze/Silver/Gold tiers).
     */
    public function calculateWcag3Preview(array $snapshots, array $assertions = []): array {
        // Normalize input: detect single snapshot vs multi-engine map
        $isSingleSnapshot = empty($snapshots)
            || array_key_exists('total_pages', $snapshots)
            || array_key_exists('code_breakdown', $snapshots)
            || array_key_exists('issue_breakdown', $snapshots);

        $engineSnapshots = $isSingleSnapshot ? ['static' => $snapshots] : $snapshots;

        $categoryNames = [
            'Text Alternatives',
            'Contrast & Visual Presentation',
            'Audio & Video',
            'Keyboard & Focus',
            'Forms & Error Handling',
            'Clear Language & Cognitive',
            'Navigation & Structure',
            'Timing & Motion',
        ];

        $categories = [];
        foreach ($categoryNames as $name) {
            $categories[$name] = [
                'foundational_count' => 0,
                'supplemental_count' => 0,
                'total_count'        => 0,
            ];
        }

        $maxPages = 1;
        $enginesIncluded = [];
        $criticalErrors = [];

        foreach ($engineSnapshots as $engine => $snap) {
            if (!is_array($snap) || empty($snap)) {
                continue;
            }

            $pages = (int)($snap['total_pages'] ?? 0);
            if ($pages > $maxPages) {
                $maxPages = $pages;
            }

            $codeBd = json_decode($snap['code_breakdown'] ?? '{}', true);
            $issueBd = json_decode($snap['issue_breakdown'] ?? '{}', true);
            $hasCodeBd = is_array($codeBd) && !empty($codeBd);
            $bd = $hasCodeBd ? $codeBd : (is_array($issueBd) ? $issueBd : []);

            if (!empty($bd) || $pages > 0) {
                $enginesIncluded[] = (string)$engine;
            }

            // Journey failures carry higher outcome weight because they block end-to-end user tasks
            $weight = ($engine === 'journey') ? 1.5 : 1.0;

            foreach ($bd as $key => $count) {
                $count = (int)$count;
                if ($count <= 0) {
                    continue;
                }

                $mapping = $this->resolveWcag3Mapping((string)$key);
                if ($mapping === null) {
                    continue;
                }

                [$cat, $outcome, $reqType, $isCritical] = $mapping;
                if (!isset($categories[$cat])) {
                    continue;
                }

                $weightedCount = $count * $weight;
                $categories[$cat]['total_count'] += $weightedCount;
                if ($reqType === 'supplemental') {
                    $categories[$cat]['supplemental_count'] += $weightedCount;
                } else {
                    $categories[$cat]['foundational_count'] += $weightedCount;
                }

                if ($isCritical) {
                    $errKey = $key . '|' . $cat;
                    if (!isset($criticalErrors[$errKey])) {
                        $criticalErrors[$errKey] = [
                            'code'     => (string)$key,
                            'outcome'  => $outcome,
                            'category' => $cat,
                            'count'    => 0,
                        ];
                    }
                    $criticalErrors[$errKey]['count'] += $count;
                }
            }
        }

        $scores = [];
        $foundationalScores = [];
        $supplementalScores = [];
        $totalSum = 0.0;
        $allFoundationalAbove35 = true;

        foreach ($categories as $name => $stats) {
            $density = $stats['total_count'] / $maxPages;
            // Map density to 0-4 scale (0 issues = 4.0, >= 2 weighted issues/page = 0.0)
            $score = round(max(0.0, 4.0 - ($density * 2.0)), 1);
            $scores[$name] = $score;
            $totalSum += $score;

            $foundationalDensity = $stats['foundational_count'] / $maxPages;
            $foundationalScore = round(max(0.0, 4.0 - ($foundationalDensity * 2.0)), 1);
            $foundationalScores[] = $foundationalScore;
            if ($foundationalScore < 3.5) {
                $allFoundationalAbove35 = false;
            }

            if ($stats['supplemental_count'] > 0) {
                $suppDensity = $stats['supplemental_count'] / $maxPages;
                $supplementalScores[] = round(max(0.0, 4.0 - ($suppDensity * 2.0)), 1);
            } else {
                $supplementalScores[] = 4.0;
            }
        }

        $catCount = count($categories);
        $avgScore = $catCount > 0 ? round($totalSum / $catCount, 1) : 4.0;
        $foundationalAvg = !empty($foundationalScores) ? round(array_sum($foundationalScores) / count($foundationalScores), 1) : 4.0;
        $supplementalAvg = !empty($supplementalScores) ? round(array_sum($supplementalScores) / count($supplementalScores), 1) : 4.0;

        $criticalErrorList = array_values($criticalErrors);
        $criticalErrorCount = count($criticalErrorList);

        $assertionsTotal = count(self::$WCAG3_ASSERTIONS);
        $assertionsVerified = 0;
        foreach (self::$WCAG3_ASSERTIONS as $aKey => $aMeta) {
            $val = $assertions[$aKey] ?? false;
            if ((is_array($val) && !empty($val['verified'])) || $val === true || $val === 1) {
                $assertionsVerified++;
            }
        }

        $isBronze = ($criticalErrorCount === 0) && ($foundationalAvg >= 3.5) && $allFoundationalAbove35;
        $isSilver = $isBronze && ($supplementalAvg >= 3.0) && ($assertionsVerified >= 2);
        $isGold = $isSilver && ($foundationalAvg >= 3.8) && ($supplementalAvg >= 3.5) && ($assertionsVerified >= 4);

        if ($criticalErrorCount > 0) {
            $status = 'Blocked (Critical Error)';
        } elseif ($isGold) {
            $status = 'Gold';
        } elseif ($isSilver) {
            $status = 'Silver';
        } elseif ($isBronze) {
            $status = 'Bronze';
        } else {
            $status = 'Below Bronze';
        }

        return [
            'average_score'        => $avgScore,
            'foundational_score'   => $foundationalAvg,
            'supplemental_score'   => $supplementalAvg,
            'category_scores'      => $scores,
            'bronze_eligible'      => $isBronze,
            'silver_eligible'      => $isSilver,
            'gold_eligible'        => $isGold,
            'tier'                 => $status,
            'assertions_verified'  => $assertionsVerified,
            'assertions_total'     => $assertionsTotal,
            'critical_error_count' => $criticalErrorCount,
            'critical_errors'      => $criticalErrorList,
            'engines_included'     => array_values(array_unique($enginesIncluded)),
            'status'               => $status,
            'note'                 => 'WCAG 3.0 (Working Draft) Readiness — Coexists with WCAG 2.2 AA',
        ];
    }

    /**
     * Resolve a rule code or WCAG tag to [Category, Outcome, RequirementType, IsCritical].
     */
    private function resolveWcag3Mapping(string $key): ?array {
        if (isset(self::$WCAG3_MAPPING[$key])) {
            return self::$WCAG3_MAPPING[$key];
        }

        $normalized = strtolower(trim($key));
        // Strip trailing level suffix (e.g. wcag315aaa -> wcag315, wcag143aa -> wcag143)
        if (preg_match('/^(wcag\d{3,4})(?:a{1,3})?$/', $normalized, $m)) {
            $baseTag = $m[1];
            if (isset(self::$WCAG3_TAG_FALLBACK[$baseTag])) {
                return self::$WCAG3_TAG_FALLBACK[$baseTag];
            }
        }

        return null;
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
