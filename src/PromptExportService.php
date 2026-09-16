<?php
namespace App;

/**
 * PromptExportService
 * 
 * Assembles structured, high-fidelity JSON diagnostic prompts for AI coding assistants
 * (Google Antigravity, Claude, Gemini, ChatGPT, Cursor) across all audit engines.
 */
class PromptExportService {
    private RemediationService $remediationService;

    public function __construct(?RemediationService $remediationService = null) {
        $this->remediationService = $remediationService ?: new RemediationService();
    }

    /**
     * Build the universal AI prompt payload for a given issue instance.
     * 
     * @param array  $page        Page record
     * @param array  $issue       Specific issue occurrence record
     * @param string $engine      Analysis engine (static, heuristic, journey, insights, etc.)
     * @param array|null $site    Site configuration
     * @return array
     */
    public function buildPrompt(array $page, array $issue, string $engine = 'static', ?array $site = null): array {
        $normalizedEngine = $this->normalizeEngine($engine ?: ($issue['source_type'] ?? 'static'));
        $engineLabel = $this->getEngineLabel($normalizedEngine);
        $code = (string)($issue['code'] ?? '');

        // 1. Audit Envelope & Timestamps
        $scannedAt = null;
        if (!empty($page['last_checked'])) {
            $scannedAt = date('c', strtotime($page['last_checked']));
        } elseif (!empty($issue['created_at'])) {
            $scannedAt = date('c', strtotime($issue['created_at']));
        } else {
            $scannedAt = date('c');
        }

        $audit = [
            'tool' => 'Site Audit',
            'toolVersion' => '2.4.0',
            'engine' => $normalizedEngine,
            'engineLabel' => $engineLabel,
            'scannedAt' => $scannedAt,
            'exportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'viewport' => [
                'width' => 1280,
                'height' => 800,
                'devicePixelRatio' => 1,
                'isMobile' => false
            ]
        ];

        // 2. Page Information
        $pageData = [
            'url' => (string)($page['url'] ?? ''),
            'title' => (string)($page['title'] ?? ''),
            'pageId' => (int)($page['id'] ?? 0),
            'siteId' => (int)($page['site_id'] ?? ($site['id'] ?? 0))
        ];

        // 3. Scope & Template Analysis
        $scope = $this->classifyScope($issue, $page);

        // 4. Issue Taxonomy
        $wcagRaw = (string)($issue['wcag_criteria'] ?? '');
        $wcagCriteria = [];
        if (!empty($wcagRaw)) {
            $tokens = explode(',', $wcagRaw);
            foreach ($tokens as $t) {
                $t = trim($t);
                if ($t !== '') {
                    $wcagCriteria[] = str_starts_with(strtoupper($t), 'WCAG') ? $t : 'WCAG ' . $t;
                }
            }
        }
        $wcagLevel = $this->determineWcagLevel($wcagRaw);

        $severity = $this->determineSeverity($issue);
        $issueData = [
            'ruleId' => $code,
            'type' => (string)($issue['type'] ?? 'error'),
            'severity' => $severity,
            'wcagCriteria' => !empty($wcagCriteria) ? $wcagCriteria : ['N/A'],
            'wcagLevel' => $wcagLevel,
            'title' => (string)($issue['message'] ?? $code),
            'lineNumber' => !empty($issue['line_number']) ? (int)$issue['line_number'] : null
        ];

        // 5. Target & DOM Details
        $selector = (string)($issue['selector'] ?? '');
        $context = (string)($issue['context'] ?? '');
        $ctxParts = explode('|||', $context);
        $htmlSnippet = trim($ctxParts[0] ?? '');
        $metaJson = $ctxParts[2] ?? null;
        $metaDecoded = $metaJson ? (json_decode($metaJson, true) ?: []) : [];

        $domBreadcrumbs = $this->buildDomBreadcrumbs($selector);
        $boundingBox = null;
        if (!empty($metaDecoded['boundingBox']) && is_array($metaDecoded['boundingBox'])) {
            $boundingBox = $metaDecoded['boundingBox'];
        } elseif (isset($metaDecoded['x'], $metaDecoded['y'], $metaDecoded['width'], $metaDecoded['height'])) {
            $boundingBox = [
                'x' => $metaDecoded['x'],
                'y' => $metaDecoded['y'],
                'width' => $metaDecoded['width'],
                'height' => $metaDecoded['height']
            ];
        }

        $target = [
            'selector' => $selector ?: 'N/A',
            'domBreadcrumbs' => $domBreadcrumbs,
            'html' => $htmlSnippet ?: 'N/A'
        ];
        if ($boundingBox) {
            $target['boundingBox'] = $boundingBox;
        }

        // 6. Polymorphic Diagnostic Evidence
        $evidence = $this->extractEvidence($issue, $normalizedEngine, $ctxParts, $metaDecoded);

        // 7. Remediation Guidance
        $rem = $this->remediationService->getRemediation($normalizedEngine, $code);
        $remediation = $this->buildRemediation($issue, $rem, $normalizedEngine);

        if (!empty($rem['references'][0]['url'])) {
            $issueData['helpUrl'] = $rem['references'][0]['url'];
        }

        $payload = [
            'audit' => $audit,
            'page' => $pageData,
            'scope' => $scope,
            'issue' => $issueData,
            'target' => $target,
            'evidence' => $evidence,
            'remediation' => $remediation
        ];

        return $payload;
    }

    /**
     * Determine if an issue is a template element or page-specific.
     */
    public function classifyScope(array $issue, array $page): array {
        $sharedPageCount = (int)($issue['shared_page_count'] ?? 1);
        $sharedInstanceCount = (int)($issue['shared_instance_count'] ?? $sharedPageCount);
        $selector = (string)($issue['selector'] ?? '');
        $context = (string)($issue['context'] ?? '');

        $isShared = $sharedPageCount >= 2;
        $detectedLandmark = $this->detectLandmark($selector, $context);

        if ($isShared) {
            $type = 'template';
            $confidence = 'high';
            $reason = "Identical element signature detected across {$sharedPageCount} scanned pages ({$sharedInstanceCount} total instances).";
            $fileTarget = 'global_component_or_theme_layout';
            $landmarkText = $detectedLandmark ? " ({$detectedLandmark} area)" : "";
            $guidance = "This issue originates in a shared template/component{$landmarkText}. Inspect shared theme partials, layouts, or navigation components rather than the specific page template so the fix applies site-wide.";
        } elseif ($detectedLandmark && in_array($detectedLandmark, ['header', 'footer', 'nav', 'navigation', 'announcement_bar', 'cookie_banner', 'modal'])) {
            $type = 'template';
            $confidence = 'medium';
            $reason = "Element resides within a global layout container (<{$detectedLandmark}>) which is typically shared across the site.";
            $fileTarget = 'global_component_or_theme_layout';
            $guidance = "Element is located within the site {$detectedLandmark}. Check whether this markup is defined in a master layout, theme section, or shared component before editing page-specific templates.";
        } else {
            $type = 'page-specific';
            $confidence = 'high';
            $reason = "Element signature only occurs on this specific page and does not match global layout landmarks.";
            $fileTarget = 'page_template_or_content';
            $guidance = "This issue appears specific to this page. Inspect the page template, content editor, or dedicated route component.";
        }

        return [
            'type' => $type,
            'confidence' => $confidence,
            'classificationReason' => $reason,
            'sharedAcrossPages' => [
                'isShared' => $isShared,
                'pageCount' => $sharedPageCount,
                'totalInstancesSiteWide' => $sharedInstanceCount
            ],
            'domLandmark' => $detectedLandmark ?: 'page-content',
            'probableFileTarget' => $fileTarget,
            'agentGuidance' => $guidance
        ];
    }

    /**
     * Detect semantic landmark from selector or context.
     */
    private function detectLandmark(string $selector, string $context): ?string {
        $lower = strtolower($selector . ' ' . $context);
        
        if (preg_match('/\b(announcement[_-]?bar|slider--everywhere)\b/i', $lower)) {
            return 'announcement_bar';
        }
        if (preg_match('/\b(header|site-header|header-wrapper|masthead)\b/i', $lower)) {
            return 'header';
        }
        if (preg_match('/\b(footer|site-footer|footer-wrapper|colophon)\b/i', $lower)) {
            return 'footer';
        }
        if (preg_match('/\b(navbar|nav|navigation|menu-drawer|site-nav)\b/i', $lower)) {
            return 'nav';
        }
        if (preg_match('/\b(cookie[_-]?banner|consent|modal|dialog|popup)\b/i', $lower)) {
            return 'modal_or_overlay';
        }
        if (preg_match('/\b(sidebar|aside)\b/i', $lower)) {
            return 'aside';
        }
        if (preg_match('/\b(main|article|page-content|entry-content)\b/i', $lower)) {
            return 'main';
        }

        return null;
    }

    /**
     * Build breadcrumbs from CSS selector string.
     */
    private function buildDomBreadcrumbs(string $selector): array {
        if (empty($selector)) return [];
        $parts = preg_split('/\s*>\s*|\s+/', trim($selector));
        $crumbs = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') {
                $crumbs[] = $p;
            }
        }
        return !empty($crumbs) ? $crumbs : [$selector];
    }

    /**
     * Extract structured evidence payload based on engine type and raw context.
     */
    private function extractEvidence(array $issue, string $engine, array $ctxParts, array $meta): array {
        $evidence = [];
        $code = (string)($issue['code'] ?? '');
        $snippet = $ctxParts[0] ?? '';
        $explanation = $ctxParts[1] ?? ($issue['message'] ?? '');

        // 1. Contrast Evidence
        if (str_contains($code, 'color-contrast') || isset($meta['contrastRatio']) || isset($meta['ratio'])) {
            $contrast = [];
            if (isset($meta['fgColor'])) $contrast['foregroundColor'] = $meta['fgColor'];
            if (isset($meta['bgColor'])) $contrast['backgroundColor'] = $meta['bgColor'];
            if (isset($meta['ratio'])) $contrast['actualRatio'] = (float)$meta['ratio'];
            if (isset($meta['expectedRatio'])) $contrast['expectedRatio'] = (float)$meta['expectedRatio'];
            
            // Regex fallback if not in JSON
            $search = $explanation . ' ' . ($issue['context'] ?? '');
            if (empty($contrast['foregroundColor']) && preg_match('/foreground color:\s*(#[0-9a-fA-F]{3,6}|rgba?\([^)]+\))/i', $search, $m)) {
                $contrast['foregroundColor'] = $m[1];
            }
            if (empty($contrast['backgroundColor']) && preg_match('/background color:\s*(#[0-9a-fA-F]{3,6}|rgba?\([^)]+\))/i', $search, $m)) {
                $contrast['backgroundColor'] = $m[1];
            }
            if (empty($contrast['actualRatio']) && preg_match('/(?:contrast of|contrast ratio of)\s*([\d\.]+)/i', $search, $m)) {
                $contrast['actualRatio'] = (float)$m[1];
            }
            if (empty($contrast['expectedRatio']) && preg_match('/expected (?:contrast ratio of |contrast of )?([\d\.]+)/i', $search, $m)) {
                $contrast['expectedRatio'] = (float)$m[1];
            }
            if (!empty($contrast)) {
                $evidence['contrast'] = $contrast;
            }
        }

        // 2. Scroll / Focus / Heuristic Metrics
        if ($engine === 'heuristic') {
            if (isset($meta['clientWidth']) || isset($meta['scrollWidth']) || str_contains($code, 'scrollable')) {
                $evidence['scrollMetrics'] = [
                    'clientWidth' => $meta['clientWidth'] ?? null,
                    'scrollWidth' => $meta['scrollWidth'] ?? null,
                    'isScrollable' => $meta['isScrollable'] ?? true,
                    'computedOverflowX' => $meta['computedOverflowX'] ?? 'auto'
                ];
            }
            if (isset($meta['occluding_element']) || isset($meta['occluded_by'])) {
                $evidence['occlusion'] = [
                    'occludedBy' => $meta['occluded_by'] ?? ($meta['occludingSelector'] ?? 'unknown'),
                    'occludedElement' => $meta['occluded_element'] ?? ($issue['selector'] ?? '')
                ];
            }
            if (isset($meta['cycle'])) {
                $evidence['focusTrap'] = [
                    'cycle' => $meta['cycle']
                ];
            }
        }

        // 3. User Journey Details
        if ($engine === 'journey' || str_starts_with($issue['selector'] ?? '', 'JOURNEY:') || str_contains($explanation, 'Step')) {
            $stepIdx = 0;
            if (preg_match('/^\[Step (\d+)[:\]]/', $explanation, $sm)) {
                $stepIdx = (int)$sm[1];
            }
            $evidence['journey'] = [
                'stepIndex' => $stepIdx,
                'explanation' => $explanation,
                'details' => $meta
            ];
        }

        // 4. NLP / Cognitive / Content Evidence
        if (in_array($engine, ['coga', 'content', 'values'])) {
            $nlp = [];
            if (!empty($meta['actual'])) $nlp['flaggedWord'] = $meta['actual'];
            if (!empty($meta['grade'])) $nlp['readingGrade'] = $meta['grade'];
            if (!empty($meta['declared'])) $nlp['declaredLanguage'] = $meta['declared'];
            if (!empty($meta['detected'])) $nlp['detectedLanguage'] = $meta['detected'];
            if (!empty($meta['replacements'])) $nlp['suggestedReplacements'] = $meta['replacements'];
            if (!empty($nlp)) {
                $evidence['nlp'] = $nlp;
            }
        }

        // 5. Metadata / Social
        if ($engine === 'metadata') {
            $evidence['metadata'] = [
                'rawDetails' => $explanation,
                'metrics' => $meta
            ];
        }

        // 6. Lighthouse / Insights Performance
        if ($engine === 'insights') {
            $evidence['performance'] = [
                'details' => $explanation,
                'metrics' => $meta
            ];
        }

        // Preserve any remaining metadata cleanly if not already included
        if (!empty($meta) && empty($evidence)) {
            $evidence['diagnosticDetails'] = $meta;
        }

        return !empty($evidence) ? $evidence : ['rawContext' => $explanation];
    }

    /**
     * Build remediation object.
     */
    private function buildRemediation(array $issue, ?array $rem, string $engine): array {
        $summary = $rem['description'] ?? ($rem['remediation'] ?? "Fix {$issue['code']} to meet accessibility standards.");
        $suggestedFixes = [];

        if (!empty($rem['remediation'])) {
            $rawRem = (string)$rem['remediation'];
            // Normalize formatting tags (<br>, <p>, <li>) without stripping literal HTML element references (e.g. <select>, <label>, <input>)
            $normalized = preg_replace('/<br\s*\/?>/i', "\n", $rawRem);
            $normalized = preg_replace('/<\/?(p|div|ul|ol)>/i', "\n", $normalized);
            $normalized = preg_replace('/<\/?li>/i', "\n", $normalized);
            $normalized = preg_replace('/<code>(.*?)<\/code>/i', '`$1`', $normalized);

            $lines = preg_split('/[\r\n]+|[•\-\*]\s+/', $normalized);
            foreach ($lines as $line) {
                $line = trim($line);
                if (strlen($line) > 5) {
                    $suggestedFixes[] = $line;
                }
            }
        }

        if (empty($suggestedFixes)) {
            $suggestedFixes[] = "Inspect element semantics and apply recommended WCAG fixes for {$issue['code']}.";
        }

        $references = [];
        if (!empty($rem['references']) && is_array($rem['references'])) {
            foreach ($rem['references'] as $ref) {
                if (!empty($ref['url'])) {
                    $references[] = [
                        'title' => $ref['title'] ?? 'Reference Documentation',
                        'url' => $ref['url']
                    ];
                }
            }
        }

        return [
            'summary' => $summary,
            'suggestedFixes' => array_values(array_unique($suggestedFixes)),
            'impactExplanation' => $rem['impact'] ?? 'Non-compliance creates barriers for assistive technology users.',
            'references' => $references
        ];
    }

    private function normalizeEngine(string $engine): string {
        $e = strtolower(trim($engine));
        if ($e === 'axe' || $e === 'static-accessibility' || $e === 'issues') return 'static';
        if ($e === 'heuristics' || $e === 'heuristic-accessibility') return 'heuristic';
        if ($e === 'lighthouse' || $e === 'lighthouse-insights') return 'insights';
        if ($e === 'social' || $e === 'opengraph') return 'metadata';
        if ($e === 'cognitive' || $e === 'cognitive-accessibility') return 'coga';
        if ($e === 'brand' || $e === 'brand-values') return 'values';
        return $e ?: 'static';
    }

    private function getEngineLabel(string $engine): string {
        return match ($engine) {
            'static' => 'Static Accessibility Engine (Axe)',
            'heuristic' => 'Dynamic Heuristics Engine',
            'journey' => 'User Journey Flow Engine',
            'insights' => 'Lighthouse & Performance Insights',
            'metadata' => 'Metadata & Social Sharing Engine',
            'content' => 'Content & Readability Engine',
            'coga' => 'Cognitive Accessibility Engine',
            'neurodivergence' => 'Neurodivergence Sensory Engine',
            'values' => 'Brand Values Resonance Engine',
            default => ucfirst($engine) . ' Engine'
        };
    }

    private function determineWcagLevel(string $wcagCriteria): string {
        $tags = explode(',', strtolower($wcagCriteria));
        foreach ($tags as $t) {
            $t = trim($t);
            if (str_ends_with($t, 'aaa')) return 'AAA';
            if (str_ends_with($t, 'aa')) return 'AA';
            if (str_ends_with($t, 'a')) return 'A';
        }
        return 'N/A';
    }

    private function determineSeverity(array $issue): string {
        $type = strtolower($issue['type'] ?? '');
        if ($type === 'error') return 'serious';
        if ($type === 'warning') return 'moderate';
        if ($type === 'recommendation') return 'minor';
        return 'moderate';
    }
}
