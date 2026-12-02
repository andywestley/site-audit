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
            'html' => $this->resolveTargetHtml($htmlSnippet, $code, $metaDecoded)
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
     * Build an aggregated prompt for all occurrences of a specific issue rule on a page.
     * 
     * @param array  $page     Page record
     * @param array  $issues   Array of issue occurrences on this page
     * @param string $code     Issue rule code
     * @param string $engine   Analysis engine
     * @param array|null $site Site configuration
     * @return array
     */
    public function buildIssueOccurrencesPrompt(array $page, array $issues, string $code = '', string $engine = 'static', ?array $site = null): array {
        if (empty($issues)) {
            $dummyIssue = ['code' => $code, 'message' => $code, 'source_type' => $engine];
            return $this->buildPrompt($page, $dummyIssue, $engine, $site);
        }

        $firstIssue = $issues[0];
        $code = $code ?: (string)($firstIssue['code'] ?? '');
        $normalizedEngine = $this->normalizeEngine($engine ?: ($firstIssue['source_type'] ?? 'static'));
        $engineLabel = $this->getEngineLabel($normalizedEngine);

        // Audit block
        $scannedAt = !empty($page['last_checked']) ? date('c', strtotime($page['last_checked'])) : date('c');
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

        // Page block
        $pageData = [
            'url' => (string)($page['url'] ?? ''),
            'title' => (string)($page['title'] ?? ''),
            'pageId' => (int)($page['id'] ?? 0),
            'siteId' => (int)($page['site_id'] ?? ($site['id'] ?? 0))
        ];

        // Overall scope classification
        $scope = $this->classifyScope($firstIssue, $page);

        // Issue metadata
        $wcagRaw = (string)($firstIssue['wcag_criteria'] ?? '');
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
        $severity = $this->determineSeverity($firstIssue);

        $issueData = [
            'ruleId' => $code,
            'type' => (string)($firstIssue['type'] ?? 'error'),
            'severity' => $severity,
            'wcagCriteria' => !empty($wcagCriteria) ? $wcagCriteria : ['N/A'],
            'wcagLevel' => $wcagLevel,
            'title' => (string)($firstIssue['message'] ?? $code),
            'totalInstancesOnPage' => count($issues)
        ];

        // Build instances array
        $instances = [];
        foreach ($issues as $idx => $iss) {
            $selector = (string)($iss['selector'] ?? '');
            $context = (string)($iss['context'] ?? '');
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
                'html' => $this->resolveTargetHtml($htmlSnippet, $code, $metaDecoded)
            ];
            if ($boundingBox) {
                $target['boundingBox'] = $boundingBox;
            }

            $evidence = $this->extractEvidence($iss, $normalizedEngine, $ctxParts, $metaDecoded);

            $instScope = $this->classifyScope($iss, $page);

            $instances[] = [
                'instanceIndex' => $idx + 1,
                'target' => $target,
                'evidence' => $evidence,
                'lineNumber' => !empty($iss['line_number']) ? (int)$iss['line_number'] : null,
                'scope' => [
                    'type' => $instScope['type'],
                    'confidence' => $instScope['confidence'],
                    'probableFileTarget' => $instScope['probableFileTarget']
                ]
            ];
        }

        // Remediation
        $rem = $this->remediationService->getRemediation($normalizedEngine, $code);
        $remediation = $this->buildRemediation($firstIssue, $rem, $normalizedEngine);
        if (!empty($rem['references'][0]['url'])) {
            $issueData['helpUrl'] = $rem['references'][0]['url'];
        }

        return [
            'audit' => $audit,
            'page' => $pageData,
            'scope' => $scope,
            'issue' => $issueData,
            'instances' => $instances,
            'remediation' => $remediation
        ];
    }

    /**
     * Build a consolidated issue prompt aggregating ALL instances of an issue across ALL scanned pages on a site.
     * Consolidates common issue metadata, criteria, and remediation guidance into a single block while providing
     * clean, per-page occurrence locations for each instance across the site.
     *
     * @param array  $site   Site configuration
     * @param array  $issues All active instance records across all pages
     * @param string $code   Issue rule code
     * @param string $engine Engine identifier
     * @param array  $pages  Array of affected pages
     * @return array
     */
    public function buildSiteIssuePrompt(array $site, array $issues, string $code = '', string $engine = 'static', array $pages = []): array {
        if (empty($issues)) {
            $dummyIssue = ['code' => $code, 'message' => $code, 'source_type' => $engine];
            return $this->buildPrompt(['url' => $site['base_url'] ?? '', 'title' => $site['name'] ?? ''], $dummyIssue, $engine, $site);
        }

        $firstIssue = $issues[0];
        $code = $code ?: (string)($firstIssue['code'] ?? '');
        $normalizedEngine = $this->normalizeEngine($engine ?: ($firstIssue['source_type'] ?? 'static'));
        $engineLabel = $this->getEngineLabel($normalizedEngine);

        // Audit block
        $audit = [
            'tool' => 'Site Audit',
            'toolVersion' => '2.4.0',
            'engine' => $normalizedEngine,
            'engineLabel' => $engineLabel,
            'scannedAt' => date('c'),
            'exportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'viewport' => [
                'width' => 1280,
                'height' => 800,
                'devicePixelRatio' => 1,
                'isMobile' => false
            ]
        ];

        // Site block
        $siteData = [
            'siteId' => (int)($site['id'] ?? 0),
            'name' => (string)($site['name'] ?? ''),
            'url' => (string)($site['base_url'] ?? ''),
            'pagesAffectedCount' => count($pages)
        ];

        // Overall scope classification
        $scope = [
            'type' => count($pages) > 1 ? 'template' : 'page-specific',
            'classification' => count($pages) > 1 ? 'SHARED_TEMPLATE' : 'PAGE_SPECIFIC',
            'sharedPageCount' => count($pages),
            'sharedInstanceCount' => count($issues)
        ];

        // Issue metadata
        $wcagRaw = (string)($firstIssue['wcag_criteria'] ?? '');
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
        $severity = $this->determineSeverity($firstIssue);

        $issueData = [
            'ruleId' => $code,
            'type' => (string)($firstIssue['type'] ?? 'error'),
            'severity' => $severity,
            'wcagCriteria' => !empty($wcagCriteria) ? $wcagCriteria : ['N/A'],
            'wcagLevel' => $wcagLevel,
            'title' => (string)($firstIssue['message'] ?? $code),
            'totalInstancesAcrossSite' => count($issues),
            'pagesAffectedCount' => count($pages)
        ];

        // Build instances array with page information
        $instances = [];
        foreach ($issues as $idx => $iss) {
            $selector = (string)($iss['selector'] ?? '');
            $context = (string)($iss['context'] ?? '');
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

            $resolvedHtml = $this->resolveTargetHtml($htmlSnippet, $code, $metaDecoded);
            $target = [
                'selector' => $selector ?: 'N/A',
                'domBreadcrumbs' => $domBreadcrumbs,
                'html' => $resolvedHtml
            ];
            if ($boundingBox) {
                $target['boundingBox'] = $boundingBox;
            }

            $evidence = $this->extractEvidence($iss, $normalizedEngine, $ctxParts, $metaDecoded);

            $pageItem = [
                'id' => (int)($iss['page_id'] ?? 0),
                'url' => (string)($iss['page_url'] ?? ''),
                'title' => (string)($iss['page_title'] ?? '')
            ];

            $instances[] = [
                'instanceIndex' => $idx + 1,
                'page' => $pageItem,
                'target' => $target,
                'selector' => $selector ?: 'N/A',
                'html' => $resolvedHtml,
                'evidence' => $evidence,
                'lineNumber' => !empty($iss['line_number']) ? (int)$iss['line_number'] : null
            ];
        }

        // Remediation
        $rem = $this->remediationService->getRemediation($normalizedEngine, $code);
        $remediation = $this->buildRemediation($firstIssue, $rem, $normalizedEngine);
        if (!empty($rem['references'][0]['url'])) {
            $issueData['helpUrl'] = $rem['references'][0]['url'];
        }

        return [
            'audit' => $audit,
            'site' => $siteData,
            'page' => [
                'url' => (string)($site['base_url'] ?? ''),
                'title' => (string)($site['name'] ?? ''),
                'pagesCount' => count($pages)
            ],
            'scope' => $scope,
            'issue' => $issueData,
            'instances' => $instances,
            'remediation' => $remediation
        ];
    }

    /**
     * Build a full page prompt aggregating ALL issues and rules on a given page.
     * 
     * @param array      $page          Page record
     * @param array      $groupedIssues Array of grouped issues from getPageIssuesSummary()
     * @param array|null $site          Site configuration
     * @param array|null $rawIssues     Optional flat array of all raw issue instances on this page
     * @return array
     */
    public function buildPagePrompt(array $page, array $groupedIssues, ?array $site = null, ?array $rawIssues = null): array {
        $scannedAt = !empty($page['last_checked']) ? date('c', strtotime($page['last_checked'])) : date('c');

        // Audit block
        $audit = [
            'tool' => 'Site Audit',
            'toolVersion' => '2.4.0',
            'scope' => 'full_page',
            'scannedAt' => $scannedAt,
            'exportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'viewport' => [
                'width' => 1280,
                'height' => 800,
                'devicePixelRatio' => 1,
                'isMobile' => false
            ]
        ];

        // Page metrics
        $metrics = [];
        if (isset($page['last_scan_duration'])) $metrics['scanDurationSeconds'] = round(((int)$page['last_scan_duration']) / 1000, 1);
        if (isset($page['content_word_count'])) $metrics['wordCount'] = (int)$page['content_word_count'];
        if (isset($page['content_reading_time'])) $metrics['readingTimeMinutes'] = (int)$page['content_reading_time'];
        if (isset($page['content_flesch_kincaid'])) $metrics['readingGrade'] = (float)$page['content_flesch_kincaid'];
        if (isset($page['interactivity_score'])) $metrics['interactivityScore'] = (int)$page['interactivity_score'];
        if (isset($page['og_score'])) $metrics['socialScore'] = (int)$page['og_score'];
        if (isset($page['values_score'])) $metrics['valuesScore'] = (int)$page['values_score'];
        if (isset($page['lighthouse_perf'])) $metrics['lighthousePerformance'] = (int)$page['lighthouse_perf'];
        if (isset($page['lighthouse_bp'])) $metrics['lighthouseBestPractices'] = (int)$page['lighthouse_bp'];
        if (isset($page['lighthouse_seo'])) $metrics['lighthouseSeo'] = (int)$page['lighthouse_seo'];

        $pageData = [
            'url' => (string)($page['url'] ?? ''),
            'title' => (string)($page['title'] ?? ''),
            'pageId' => (int)($page['id'] ?? 0),
            'siteId' => (int)($page['site_id'] ?? ($site['id'] ?? 0)),
            'metrics' => $metrics
        ];

        // Group raw issues by code if supplied
        $rawByCode = [];
        if (!empty($rawIssues)) {
            foreach ($rawIssues as $ri) {
                $c = (string)($ri['code'] ?? '');
                if (!isset($rawByCode[$c])) $rawByCode[$c] = [];
                $rawByCode[$c][] = $ri;
            }
        }

        $totalIssuesCount = 0;
        $engineBreakdown = [];
        $severityBreakdown = ['error' => 0, 'warning' => 0, 'recommendation' => 0];
        $templateRulesCount = 0;
        $pageSpecificRulesCount = 0;

        $issuesList = [];
        foreach ($groupedIssues as $group) {
            $code = (string)($group['code'] ?? '');
            $rawInstances = $rawByCode[$code] ?? [];
            $count = (int)($group['count'] ?? (!empty($rawInstances) ? count($rawInstances) : 1));
            $totalIssuesCount += $count;

            $st = (string)($group['source_type'] ?? 'static');
            $normEngine = $this->normalizeEngine($st);
            $engineBreakdown[$normEngine] = ($engineBreakdown[$normEngine] ?? 0) + $count;

            $type = strtolower((string)($group['type'] ?? 'error'));
            if (!isset($severityBreakdown[$type])) $severityBreakdown[$type] = 0;
            $severityBreakdown[$type] += $count;

            $firstInstance = !empty($rawInstances) ? $rawInstances[0] : $group;
            $scope = $this->classifyScope($firstInstance, $page);
            if ($scope['type'] === 'template') {
                $templateRulesCount++;
            } else {
                $pageSpecificRulesCount++;
            }

            $wcagRaw = (string)($group['wcag'] ?? ($group['wcag_criteria'] ?? ''));
            $wcagCriteria = [];
            if (!empty($wcagRaw)) {
                foreach (explode(',', $wcagRaw) as $t) {
                    $t = trim($t);
                    if ($t !== '') $wcagCriteria[] = str_starts_with(strtoupper($t), 'WCAG') ? $t : 'WCAG ' . $t;
                }
            }

            $rem = $this->remediationService->getRemediation($normEngine, $code);
            $remediation = $this->buildRemediation($group, $rem, $normEngine);

            // Instances list for this rule
            $instances = [];
            if (!empty($rawInstances)) {
                foreach ($rawInstances as $idx => $iss) {
                    $selector = (string)($iss['selector'] ?? '');
                    $context = (string)($iss['context'] ?? '');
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
                        'html' => $this->resolveTargetHtml($htmlSnippet, $code, $metaDecoded)
                    ];
                    if ($boundingBox) $target['boundingBox'] = $boundingBox;

                    $evidence = $this->extractEvidence($iss, $normEngine, $ctxParts, $metaDecoded);
                    $instances[] = [
                        'instanceIndex' => $idx + 1,
                        'target' => $target,
                        'evidence' => $evidence,
                        'lineNumber' => !empty($iss['line_number']) ? (int)$iss['line_number'] : null
                    ];
                }
            }

            $item = [
                'ruleId' => $code,
                'engine' => $normEngine,
                'type' => $type,
                'severity' => $this->determineSeverity($group),
                'wcagCriteria' => !empty($wcagCriteria) ? $wcagCriteria : ['N/A'],
                'wcagLevel' => $this->determineWcagLevel($wcagRaw),
                'title' => (string)($group['message'] ?? $code),
                'instanceCount' => $count,
                'scope' => $scope,
                'remediation' => $remediation
            ];
            if (!empty($instances)) {
                $item['instances'] = $instances;
            }
            if (!empty($rem['references'][0]['url'])) {
                $item['helpUrl'] = $rem['references'][0]['url'];
            }

            $issuesList[] = $item;
        }

        $pageSummary = [
            'totalIssuesCount' => $totalIssuesCount,
            'distinctRulesCount' => count($groupedIssues),
            'breakdownByEngine' => $engineBreakdown,
            'breakdownBySeverity' => $severityBreakdown,
            'templateVsPageSpecific' => [
                'templateRulesCount' => $templateRulesCount,
                'pageSpecificRulesCount' => $pageSpecificRulesCount
            ],
            'agentGuidance' => "This prompt aggregates all {$totalIssuesCount} issue instance(s) across " . count($groupedIssues) . " rule(s) on this page. Review the issues organized by rule and apply fixes. Check the scope of each issue to edit shared theme components vs page-specific content."
        ];

        return [
            'audit' => $audit,
            'page' => $pageData,
            'pageSummary' => $pageSummary,
            'issues' => $issuesList
        ];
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

        $code = (string)($issue['code'] ?? '');
        $sourceType = (string)($issue['source_type'] ?? '');
        $scope = \App\ViolationRepository::getAuditScope($code, $selector, $sourceType);

        if ($scope === 'infrastructure') {
            $type = 'site_infrastructure';
            $confidence = 'high';
            $reason = "Site-wide infrastructure issue detected across {$sharedPageCount} scanned pages. Configured at the web server, CDN, or hosting layer.";
            $fileTarget = 'server_config_or_cdn';
            $guidance = "This issue is a web server or hosting infrastructure configuration (e.g. .htaccess, Nginx, or Plesk VPS settings). Resolving it at the server or CDN level fixes all pages simultaneously without editing page HTML.";
        } elseif ($scope === 'asset_pipeline') {
            $type = 'asset_pipeline';
            $confidence = 'high';
            $reason = "Global asset bundle or build pipeline issue detected across {$sharedPageCount} scanned pages.";
            $fileTarget = 'build_pipeline_or_asset_bundle';
            $guidance = "This issue stems from a global stylesheet, script bundle, font dependency, or asset optimization pipeline. Updating the asset build process or bundler configuration fixes all affected pages.";
        } elseif ($isShared) {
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
        $lowerSelector = strtolower($selector);
        
        if (preg_match('/\b(announcement[_-]?bar|slider--everywhere)\b/i', $lowerSelector)) {
            return 'announcement_bar';
        }
        if (preg_match('/\b(header|site-header|header-wrapper|masthead)\b/i', $lowerSelector)) {
            return 'header';
        }
        if (preg_match('/\b(footer|site-footer|footer-wrapper|colophon)\b/i', $lowerSelector)) {
            return 'footer';
        }
        if (preg_match('/\b(navbar|nav|navigation|menu-drawer|site-nav)\b/i', $lowerSelector)) {
            return 'nav';
        }
        if (preg_match('/\b(cookie[_-]?banner|consent|modal|dialog|popup)\b/i', $lowerSelector)) {
            return 'modal_or_overlay';
        }
        if (preg_match('/\b(sidebar|aside)\b/i', $lowerSelector)) {
            return 'aside';
        }
        if (preg_match('/\b(main|article|page-content|entry-content)\b/i', $lowerSelector)) {
            return 'main';
        }

        // Secondary check on context, strictly matching HTML element tags or class definitions
        // to avoid false positives on arbitrary conversational prose (e.g. "it is buried in the footer")
        if (preg_match('/<(footer|header|nav|aside|main)\b|class=["\'][^"\']*\b(footer|header|nav|aside|navbar|announcement[_-]?bar)\b/i', $context, $matches)) {
            $tag = strtolower($matches[1] ?: $matches[2]);
            if (in_array($tag, ['nav', 'navbar'])) return 'nav';
            if ($tag === 'aside') return 'aside';
            if ($tag === 'main') return 'main';
            if ($tag === 'header') return 'header';
            if ($tag === 'footer') return 'footer';
            if (str_contains($tag, 'announcement')) return 'announcement_bar';
        }

        return null;
    }

    /**
     * Resolve a clean target HTML snippet, handling empty or placeholder markup.
     */
    private function resolveTargetHtml(string $htmlSnippet, string $code, array $meta): string {
        $htmlSnippet = trim($htmlSnippet);
        $copy = $meta['paragraphCopy'] ?? ($meta['sampleText'] ?? ($meta['excerpt'] ?? ''));
        if (($htmlSnippet === '<p></p>' || $htmlSnippet === '<p>' || empty($htmlSnippet)) && !empty($copy)) {
            return '<p>' . htmlspecialchars($copy) . '</p>';
        }
        if ($htmlSnippet === '<p></p>' && str_contains($code, 'WALL_OF_TEXT')) {
            $words = $meta['wordCount'] ?? '150+';
            return "<p><!-- Paragraph exceeds {$words} words --></p>";
        }
        return $htmlSnippet ?: 'N/A';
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
        if (str_contains($code, 'color-contrast') || $code === 'apca-contrast' || isset($meta['contrastRatio']) || isset($meta['ratio'])) {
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
        if (in_array($engine, ['coga', 'content', 'values']) || str_contains($code, 'WALL_OF_TEXT')) {
            $nlp = [];
            if (!empty($meta['actual'])) $nlp['flaggedWord'] = $meta['actual'];
            if (!empty($meta['grade'])) $nlp['readingGrade'] = $meta['grade'];
            if (!empty($meta['declared'])) $nlp['declaredLanguage'] = $meta['declared'];
            if (!empty($meta['detected'])) $nlp['detectedLanguage'] = $meta['detected'];
            if (!empty($meta['replacements'])) $nlp['suggestedReplacements'] = $meta['replacements'];
            if (!empty($nlp)) {
                $evidence['nlp'] = $nlp;
            }

            if (str_contains($code, 'WALL_OF_TEXT')) {
                $wordCount = isset($meta['wordCount']) ? (int)$meta['wordCount'] : null;
                if ($wordCount === null && preg_match('/\((\d+)\s*words?\)/i', $explanation, $wm)) {
                    $wordCount = (int)$wm[1];
                }

                $copy = $meta['paragraphCopy'] ?? ($meta['sampleText'] ?? ($meta['excerpt'] ?? ''));
                if (empty($copy) && !empty($snippet) && $snippet !== '<p></p>' && $snippet !== '<p>') {
                    $cleaned = trim(strip_tags($snippet));
                    if (!empty($cleaned)) {
                        $copy = $cleaned;
                    }
                }

                $evidence['wallOfText'] = [
                    'wordCount' => $wordCount ?? 150,
                    'threshold' => 150,
                    'excessWords' => max(0, ($wordCount ?? 150) - 150),
                    'paragraphCopy' => !empty($copy) ? $copy : '[Paragraph copy not recorded in legacy scan - run re-scan to capture full text]'
                ];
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

    /**
     * Converts a structured prompt payload to a developer-friendly Markdown Ticket.
     *
     * @param array $payload
     * @return string
     */
    public function toMarkdown(array $payload): string {
        $issue = $payload['issue'] ?? [];
        $audit = $payload['audit'] ?? [];
        $page = $payload['page'] ?? [];
        $scope = $payload['scope'] ?? [];
        $remediation = $payload['remediation'] ?? [];
        
        $title = $issue['title'] ?? ($issue['ruleId'] ?? 'Accessibility Issue');
        $ruleId = $issue['ruleId'] ?? 'N/A';
        $severity = strtoupper($issue['severity'] ?? 'SERIOUS');
        $wcag = implode(', ', $issue['wcagCriteria'] ?? ['N/A']);
        $wcagLevel = $issue['wcagLevel'] ?? 'N/A';
        $engineLabel = $audit['engineLabel'] ?? 'Accessibility Engine';
        $pageUrl = $page['url'] ?? 'N/A';
        $pageTitle = $page['title'] ?? '';
        
        $md = [];
        $md[] = "# [{$severity}] {$title}";
        $md[] = "";
        $md[] = "**Rule ID**: `{$ruleId}` | **Severity**: {$severity} | **WCAG**: {$wcag} ({$wcagLevel})";
        $md[] = "**Engine**: {$engineLabel} | **URL**: {$pageUrl}" . ($pageTitle ? " (*{$pageTitle}*)" : "");
        
        if (!empty($scope['classification'])) {
            $scopeLabel = $scope['classification'] === 'SHARED_TEMPLATE' ? 'Shared Template' : 'Page Specific';
            $sharedCount = $scope['sharedPageCount'] ?? 1;
            $md[] = "**Scope**: {$scopeLabel}" . ($sharedCount > 1 ? " (Affects ~{$sharedCount} pages site-wide)" : "");
        }
        
        $md[] = "";
        $md[] = "---";
        $md[] = "";
        
        // Problem / User Impact
        if (!empty($remediation['impactExplanation'])) {
            $md[] = "### 🔍 User Impact & Context";
            $md[] = $remediation['impactExplanation'];
            $md[] = "";
        }
        
        // Single Target or Multiple Instances
        if (!empty($payload['instances']) && is_array($payload['instances'])) {
            $count = count($payload['instances']);
            $md[] = "### 📍 Affected Occurrences ({$count})";
            foreach ($payload['instances'] as $idx => $inst) {
                $num = $idx + 1;
                $sel = $inst['selector'] ?? ($inst['target']['selector'] ?? 'N/A');
                $line = !empty($inst['lineNumber']) ? " (Line {$inst['lineNumber']})" : "";
                $html = $inst['html'] ?? ($inst['target']['html'] ?? '');
                $md[] = "#### Instance #{$num}{$line}";
                if (!empty($inst['page']['url'])) {
                    $md[] = "- **Page**: `{$inst['page']['url']}`";
                }
                $md[] = "- **Selector**: `{$sel}`";
                if ($html && $html !== 'N/A') {
                    $md[] = "```html\n{$html}\n```";
                }
                $md[] = "";
            }
        } elseif (!empty($payload['target'])) {
            $target = $payload['target'];
            $sel = $target['selector'] ?? 'N/A';
            $line = !empty($issue['lineNumber']) ? " (Line {$issue['lineNumber']})" : "";
            $html = $target['html'] ?? '';
            $md[] = "### 📍 Element Location";
            $md[] = "- **CSS Selector**: `{$sel}`{$line}";
            if ($html && $html !== 'N/A') {
                $md[] = "```html\n{$html}\n```";
            }
            $md[] = "";
        }
        
        // Remediation / How to Fix
        if (!empty($remediation['suggestedFixes'])) {
            $md[] = "### 🛠️ Remediation Steps";
            foreach ($remediation['suggestedFixes'] as $fix) {
                $md[] = "- " . $fix;
            }
            $md[] = "";
        }
        
        if (!empty($remediation['codeExamples'])) {
            $md[] = "### 💻 Code Example";
            foreach ($remediation['codeExamples'] as $ex) {
                if (!empty($ex['description'])) $md[] = "**" . $ex['description'] . "**";
                if (!empty($ex['bad'])) {
                    $md[] = "```html\n<!-- Non-compliant -->\n" . $ex['bad'] . "\n```";
                }
                if (!empty($ex['good'])) {
                    $md[] = "```html\n<!-- Compliant -->\n" . $ex['good'] . "\n```";
                }
            }
            $md[] = "";
        }
        
        // Acceptance Criteria
        if (!empty($remediation['acceptanceCriteria'])) {
            $md[] = "### ✅ Acceptance Criteria";
            foreach ($remediation['acceptanceCriteria'] as $ac) {
                $md[] = "- [ ] " . $ac;
            }
            $md[] = "";
        }
        
        // References
        if (!empty($remediation['references'])) {
            $md[] = "### 📚 References & Guidelines";
            foreach ($remediation['references'] as $ref) {
                $md[] = "- [" . ($ref['title'] ?? 'Documentation') . "](" . $ref['url'] . ")";
            }
            $md[] = "";
        }
        
        return implode("\n", $md);
    }

    /**
     * Converts a structured prompt payload to Plain Text for Email, Slack, or Notes.
     *
     * @param array $payload
     * @return string
     */
    public function toPlainText(array $payload): string {
        $issue = $payload['issue'] ?? [];
        $audit = $payload['audit'] ?? [];
        $page = $payload['page'] ?? [];
        $scope = $payload['scope'] ?? [];
        $remediation = $payload['remediation'] ?? [];
        
        $title = $issue['title'] ?? ($issue['ruleId'] ?? 'Accessibility Issue');
        $ruleId = $issue['ruleId'] ?? 'N/A';
        $severity = strtoupper($issue['severity'] ?? 'SERIOUS');
        $wcag = implode(', ', $issue['wcagCriteria'] ?? ['N/A']);
        $wcagLevel = $issue['wcagLevel'] ?? 'N/A';
        $engineLabel = $audit['engineLabel'] ?? 'Accessibility Engine';
        $pageUrl = $page['url'] ?? 'N/A';
        
        $lines = [];
        $lines[] = "ACCESSIBILITY ISSUE REPORT";
        $lines[] = str_repeat("=", 78);
        $lines[] = "Rule ID:     " . $ruleId . " (" . $title . ")";
        $lines[] = "Severity:    " . $severity . " | Conformance: " . $wcag . " (" . $wcagLevel . ")";
        $lines[] = "Engine:      " . $engineLabel;
        $lines[] = "Page URL:    " . $pageUrl;
        
        if (!empty($scope['classification'])) {
            $scopeLabel = $scope['classification'] === 'SHARED_TEMPLATE' ? 'Shared Template' : 'Page Specific';
            $sharedCount = $scope['sharedPageCount'] ?? 1;
            $lines[] = "Scope:       " . $scopeLabel . ($sharedCount > 1 ? " (Affects ~{$sharedCount} pages)" : "");
        }
        $lines[] = str_repeat("=", 78);
        $lines[] = "";
        
        if (!empty($remediation['impactExplanation'])) {
            $lines[] = "USER IMPACT & CONTEXT:";
            $lines[] = wordwrap($remediation['impactExplanation'], 78);
            $lines[] = "";
        }
        
        if (!empty($payload['instances']) && is_array($payload['instances'])) {
            $count = count($payload['instances']);
            $lines[] = "AFFECTED INSTANCES ({$count}):";
            foreach ($payload['instances'] as $idx => $inst) {
                $num = $idx + 1;
                $sel = $inst['selector'] ?? ($inst['target']['selector'] ?? 'N/A');
                $line = !empty($inst['lineNumber']) ? " | Line {$inst['lineNumber']}" : "";
                $pageStr = !empty($inst['page']['url']) ? " [{$inst['page']['url']}]" : "";
                $lines[] = "  Instance #{$num}{$line}{$pageStr}: {$sel}";
                $html = $inst['html'] ?? ($inst['target']['html'] ?? '');
                if (!empty($html) && $html !== 'N/A') {
                    $lines[] = "  Code: " . $html;
                }
            }
            $lines[] = "";
        } elseif (!empty($payload['target'])) {
            $target = $payload['target'];
            $lines[] = "LOCATION & CODE:";
            $lines[] = "  Selector: " . ($target['selector'] ?? 'N/A');
            if (!empty($issue['lineNumber'])) {
                $lines[] = "  Line:     " . $issue['lineNumber'];
            }
            if (!empty($target['html']) && $target['html'] !== 'N/A') {
                $lines[] = "  Snippet:  " . $target['html'];
            }
            $lines[] = "";
        }
        
        if (!empty($remediation['suggestedFixes'])) {
            $lines[] = "RECOMMENDED ACTION:";
            foreach ($remediation['suggestedFixes'] as $idx => $fix) {
                $lines[] = "  " . ($idx + 1) . ". " . $fix;
            }
            $lines[] = "";
        }
        
        if (!empty($remediation['references'])) {
            $lines[] = "DOCUMENTATION:";
            foreach ($remediation['references'] as $ref) {
                $lines[] = "  - " . ($ref['title'] ?? 'Ref') . ": " . $ref['url'];
            }
            $lines[] = "";
        }
        
        return implode("\n", $lines);
    }
}
