<?php
/**
 * @file StatementDataBuilder.php
 * @description Aggregates and normalizes statutory accessibility statement data according to the GOV.UK / PSBAR model specification.
 * Decouples data retrieval, scoring, and legal exemption taxonomy from presentation templates.
 * 
 * @package Site Audit\Export
 * @author  Site Audit
 */

namespace App;

use PDO;

class StatementDataBuilder {
    private Database $db;
    private PDO $pdo;
    private ReportRepository $reportRepo;
    private RemediationService $remediationService;
    private ViolationRepository $violationRepo;
    private ScoringService $scoringService;

    public function __construct(Database $db, ?RemediationService $remediationService = null, ?ScoringService $scoringService = null) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
        $this->reportRepo = new ReportRepository($db);
        $this->remediationService = $remediationService ?: new RemediationService();
        $this->violationRepo = new ViolationRepository($db);
        $this->scoringService = $scoringService ?: new ScoringService();
    }

    /**
     * Build the complete normalized data array for an EAA / PSBAR / GOV.UK conforming Accessibility Statement.
     * 
     * @param int $siteId
     * @return array Associative data array ready for TemplateRenderer and WordRenderer
     */
    public function build(int $siteId): array {
        $site = $this->reportRepo->getSite($siteId);
        if (!$site) {
            throw new \InvalidArgumentException("Site not found for ID: {$siteId}");
        }

        // Clean base URL (strip any accidental sitemap.xml suffix)
        $rawBaseUrl = rtrim((string)($site['base_url'] ?? ''), '/');
        $parsedUrl = parse_url($rawBaseUrl);
        if (!empty($parsedUrl['scheme']) && !empty($parsedUrl['host'])) {
            $pathLower = strtolower($parsedUrl['path'] ?? '');
            if (str_ends_with($pathLower, '.xml') || str_contains($pathLower, 'sitemap')) {
                $siteUrl = $parsedUrl['scheme'] . '://' . $parsedUrl['host'];
            } else {
                $siteUrl = $rawBaseUrl;
            }
        } else {
            $siteUrl = $rawBaseUrl;
        }

        $siteHost = parse_url($siteUrl, PHP_URL_HOST) ?: 'example.com';
        $siteName = (string)($site['name'] ?? $siteHost);
        $orgName = !empty($site['org_name']) ? (string)$site['org_name'] : $siteName;
        $targetVersion = (string)($site['target_version'] ?? '2.2');
        $targetLevel = (string)($site['target_level'] ?? 'AA');

        // Total scanned pages count
        $stmtPages = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
        $stmtPages->execute([$siteId]);
        $totalPagesScanned = max(1, (int)$stmtPages->fetchColumn());

        // Contact & Feedback PII Details
        $contactName = !empty($site['statement_contact_name']) ? trim((string)$site['statement_contact_name']) : '';
        $contactEmail = !empty($site['statement_contact_email']) ? trim((string)$site['statement_contact_email']) : '';
        $contactPhone = !empty($site['statement_contact_phone']) ? trim((string)$site['statement_contact_phone']) : '';
        $contactAddress = !empty($site['statement_contact_address']) ? trim((string)$site['statement_contact_address']) : '';
        $contactSocial = !empty($site['statement_contact_social']) ? trim((string)$site['statement_contact_social']) : '';
        $responseDays = !empty($site['statement_response_days']) ? (string)$site['statement_response_days'] : '14';
        $feedbackContact = !empty($site['statement_feedback_contact']) ? (string)$site['statement_feedback_contact'] : ($contactEmail ?: "webmaster@{$siteHost}");
        $fixDate = !empty($site['statement_fix_date']) ? (string)$site['statement_fix_date'] : date('j F Y', strtotime('+6 months'));

        // Formal Approval details (Empty if not explicitly configured in settings)
        $approvedBy = !empty($site['statement_approved_by']) ? trim((string)$site['statement_approved_by']) : '';
        $approverRole = !empty($site['statement_approver_role']) ? trim((string)$site['statement_approver_role']) : '';
        $approverOrg = !empty($site['statement_approver_org']) ? trim((string)$site['statement_approver_org']) : $orgName;

        // Testing Methodologies & Assessment Approach
        $assessAutomated = !isset($site['statement_assess_automated']) || (int)$site['statement_assess_automated'] === 1;
        $assessManual = !isset($site['statement_assess_manual']) || (int)$site['statement_assess_manual'] === 1;
        $assessUser = !empty($site['statement_assess_user_testing']);
        $assessExternal = !empty($site['statement_assess_external_audit']);
        $customAssessmentNotes = trim((string)($site['statement_assessment_approach'] ?? ''));

        $assessmentApproaches = [];
        if ($assessAutomated) {
            $assessmentApproaches[] = [
                'name' => 'Automated continuous monitoring',
                'description' => "Regular automated testing across static WCAG 2.2 criteria, user journey interactions, cognitive readability, and sensory heuristics across {$totalPagesScanned} representative scanned pages."
            ];
        }
        if ($assessManual) {
            $assessmentApproaches[] = [
                'name' => 'Manual heuristic evaluation',
                'description' => 'Expert manual testing including keyboard-only navigation testing, visible focus order review, and assistive technology verification (NVDA, JAWS, VoiceOver).'
            ];
        }
        if ($assessUser) {
            $assessmentApproaches[] = [
                'name' => 'Assistive technology user testing',
                'description' => 'Direct usability evaluations conducted with individuals who use assistive technologies and diverse accessibility tools.'
            ];
        }
        if ($assessExternal) {
            $assessmentApproaches[] = [
                'name' => 'External independent audit',
                'description' => 'Formal third-party accessibility compliance assessment conducted by qualified accessibility specialists.'
            ];
        }
        if (!empty($customAssessmentNotes)) {
            $assessmentApproaches[] = [
                'name' => 'Bespoke evaluation notes',
                'description' => $customAssessmentNotes
            ];
        }
        if (empty($assessmentApproaches)) {
            $assessmentApproaches[] = [
                'name' => 'Self-evaluation',
                'description' => "Comprehensive automated and manual evaluations across {$totalPagesScanned} scanned pages."
            ];
        }

        // Relied-upon Tech Specs
        $techSpec = !empty($site['statement_tech_spec']) ? (string)$site['statement_tech_spec'] : 'HTML, WAI-ARIA, CSS, SVG, JavaScript';
        $techSpecList = array_values(array_filter(array_map('trim', explode(',', $techSpec))));
        if (empty($techSpecList)) {
            $techSpecList = ['HTML', 'WAI-ARIA', 'CSS', 'SVG', 'JavaScript'];
        }
        $techSpecItems = array_map(function($t) { return ['name' => $t]; }, $techSpecList);

        // Dates (consistent 'j F Y' format and chronological order)
        $parseFlexibleDate = static function (?string $raw): ?int {
            $raw = trim((string)$raw);
            if ($raw === '') {
                return null;
            }
            foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'Y-m-d H:i:s'] as $fmt) {
                $dt = \DateTimeImmutable::createFromFormat('!' . $fmt, $raw);
                if ($dt !== false) {
                    return $dt->getTimestamp();
                }
            }
            $ts = strtotime($raw);
            return $ts !== false ? $ts : null;
        };

        $nowTs = time();
        $dateUpdated = date('j F Y', $nowTs);
        $testedTs = $parseFlexibleDate($site['last_scan_date'] ?? null) ?? $nowTs;
        $reviewedTs = $parseFlexibleDate($site['statement_review_date'] ?? null) ?? $testedTs;
        // Keep review date chronologically consistent with the latest test date
        $reviewedTs = max($reviewedTs, $testedTs);
        $createdTs = $parseFlexibleDate($site['created_at'] ?? null);
        $preparedTs = $createdTs !== null ? min($createdTs, $testedTs, $reviewedTs) : min($testedTs, $reviewedTs);

        $datePrepared = date('j F Y', $preparedTs);
        $dateReviewed = date('j F Y', $reviewedTs);
        $dateTested = date('j F Y', $testedTs);

        // ---------------------------------------------------------------------
        // 1. Calculate Pure Accessibility Score (Excluding SEO, Content, Brand, Lighthouse)
        // ---------------------------------------------------------------------
        $staticScore = 100;
        $heuristicScore = 100;
        $journeyScore = 100;
        $neuroScore = 100;
        $cogaScore = 100;

        try {
            $staticSnapshot = $this->reportRepo->getLiveSnapshot($siteId, 'static');
            $heuristicSnapshot = $this->reportRepo->getLiveHeuristicSnapshot($siteId);
            $journeySnapshot = $this->reportRepo->getLiveJourneySnapshot($siteId);
            $neuroSnapshot = $this->reportRepo->getLiveNeurodivergenceSnapshot($siteId);
            $cogaSnapshot = $this->reportRepo->getLiveSnapshot($siteId, 'coga');

            $sStats = is_array($staticSnapshot) ? $this->reportRepo->calculateScore($staticSnapshot) : [];
            $hStats = is_array($heuristicSnapshot) ? $this->reportRepo->calculateScore($heuristicSnapshot) : [];
            $jStats = is_array($journeySnapshot) ? $this->reportRepo->calculateScore($journeySnapshot) : [];
            $nStats = is_array($neuroSnapshot) ? $this->reportRepo->calculateScore($neuroSnapshot) : [];
            $cgStats = is_array($cogaSnapshot) ? $this->reportRepo->calculateScore($cogaSnapshot) : [];

            $staticScore = isset($sStats['score']) ? (float)$sStats['score'] : 100;
            $heuristicScore = isset($hStats['score']) ? (float)$hStats['score'] : 100;
            $journeyScore = isset($jStats['score']) ? (float)$jStats['score'] : 100;
            $neuroScore = isset($nStats['score']) ? (float)$nStats['score'] : 100;
            $cogaScore = isset($cgStats['score']) ? (float)$cgStats['score'] : 100;

            $accessibilityScoreData = $this->scoringService->calculateAccessibilityScore(
                is_array($sStats) ? $sStats : [],
                is_array($hStats) ? $hStats : [],
                is_array($jStats) ? $jStats : [],
                is_array($nStats) ? $nStats : [],
                is_array($cgStats) ? $cgStats : []
            );
            $accessibilityScore = $accessibilityScoreData['score'] ?? 100;
        } catch (\Throwable $e) {
            $accessibilityScore = 100;
        }

        // Determine active testing engines and their dynamic normalized weights for Appendix 2
        $siteJourneysEnabled = !isset($site['engines_journey']) || (int)$site['engines_journey'] === 1;
        $hasStatic = ($sStats['total_pages'] ?? 0) > 0;
        $hasHeuristic = ($hStats['total_pages'] ?? 0) > 0;
        $hasJourneys = ($jStats['total_pages'] ?? 0) > 0 && $siteJourneysEnabled;
        $hasNeuro = ($nStats['total_pages'] ?? 0) > 0;
        $hasCoga = ($cgStats['total_pages'] ?? 0) > 0;

        $activeEngines = [];
        $totalWeightSum = 0;
        if ($hasStatic && $staticScore !== null) {
            $activeEngines['static'] = ['base_weight' => 0.35, 'score' => $staticScore];
            $totalWeightSum += 0.35;
        }
        if ($hasHeuristic && $heuristicScore !== null) {
            $activeEngines['heuristic'] = ['base_weight' => 0.20, 'score' => $heuristicScore];
            $totalWeightSum += 0.20;
        }
        if ($hasJourneys && $journeyScore !== null) {
            $activeEngines['journey'] = ['base_weight' => 0.15, 'score' => $journeyScore];
            $totalWeightSum += 0.15;
        }
        if ($hasCoga && $cogaScore !== null) {
            $activeEngines['coga'] = ['base_weight' => 0.15, 'score' => $cogaScore];
            $totalWeightSum += 0.15;
        }
        if ($hasNeuro && $neuroScore !== null) {
            $activeEngines['neuro'] = ['base_weight' => 0.15, 'score' => $neuroScore];
            $totalWeightSum += 0.15;
        }

        if (empty($activeEngines)) {
            $activeEngines = [
                'static' => ['base_weight' => 0.35, 'score' => 100],
                'heuristic' => ['base_weight' => 0.20, 'score' => 100],
                'coga' => ['base_weight' => 0.25, 'score' => 100],
                'neuro' => ['base_weight' => 0.20, 'score' => 100],
            ];
            $totalWeightSum = 1.0;
        }

        $engineBreakdownItems = [];
        $weightAllocated = 0;
        $engineKeys = array_keys($activeEngines);
        $totalActive = count($engineKeys);
        $idx = 0;

        foreach ($activeEngines as $key => $info) {
            $idx++;
            if ($idx === $totalActive) {
                $weightPct = max(1, 100 - $weightAllocated);
            } else {
                $weightPct = (int)round(($info['base_weight'] / $totalWeightSum) * 100);
                $weightAllocated += $weightPct;
            }
            $sVal = $info['score'];
            $status = $sVal >= 90 ? 'Optimal' : ($sVal >= 70 ? 'Minor Barriers' : 'Critical Barriers');

            if ($key === 'static') {
                $engineBreakdownItems[] = [
                    'name' => 'Static Accessibility (axe-core WCAG)',
                    'weight' => $weightPct . '%',
                    'score' => sprintf('%d/100', round($sVal)),
                    'status' => $status,
                    'description' => 'Automated programmatic audit against WCAG 2.2 Level A/AA technical success criteria.'
                ];
            } elseif ($key === 'heuristic') {
                $engineBreakdownItems[] = [
                    'name' => 'Interaction Heuristics',
                    'weight' => $weightPct . '%',
                    'score' => sprintf('%d/100', round($sVal)),
                    'status' => $status,
                    'description' => 'Touch target sizing (24x24px), focus outline visibility, and interactive element spacing.'
                ];
            } elseif ($key === 'journey') {
                $engineBreakdownItems[] = [
                    'name' => 'User Journeys (Interactive Flows)',
                    'weight' => $weightPct . '%',
                    'score' => sprintf('%d/100', round($sVal)),
                    'status' => $status,
                    'description' => 'Multi-step transactional workflows, keyboard focus containment, and modal interaction states.'
                ];
            } elseif ($key === 'coga') {
                $engineBreakdownItems[] = [
                    'name' => 'Cognitive & COGA Clarity',
                    'weight' => $weightPct . '%',
                    'score' => sprintf('%d/100', round($sVal)),
                    'status' => $status,
                    'description' => 'Content chunking, heading hierarchy, navigation landmark density, and clear language.'
                ];
            } elseif ($key === 'neuro') {
                $engineBreakdownItems[] = [
                    'name' => 'Neurodivergent & Sensory Layout',
                    'weight' => $weightPct . '%',
                    'score' => sprintf('%d/100', round($sVal)),
                    'status' => $status,
                    'description' => 'Visual presentation, autoplaying media controls, distracting animations, and sensory consistency.'
                ];
            }
        }

        // ---------------------------------------------------------------------
        // 2. Fetch Active Accessibility Issues (Strictly Accessibility Engines)
        // ---------------------------------------------------------------------
        // Group by canonical code to avoid splitting click targets / sentence lengths into duplicate rows
        $issuesSql = "
            SELECT 
                i.code, 
                MIN(i.message) as message, 
                MIN(i.wcag_criteria) as criterion, 
                MIN(i.source_type) as source_type,
                COUNT(*) as total_instances, 
                COUNT(DISTINCT p.url) as page_count,
                GROUP_CONCAT(DISTINCT p.url) as url_list
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? 
              AND i.status IN ('active', 'needs_review')
              AND i.type != 'info'
              AND i.code NOT LIKE 'METRIC_%'
              AND (
                  i.source_type IN ('static', 'axe', 'heuristic', 'journey', 'coga', 'neurodivergence') 
                  OR p.url LIKE 'JOURNEY:%'
                  OR (i.source_type IS NULL AND i.code NOT LIKE 'nlp-%' AND i.code NOT LIKE 'brand-%' AND i.code NOT LIKE 'og-%' AND i.code NOT LIKE 'meta-%' AND i.code NOT LIKE 'seo-%')
              )
              AND i.source_type NOT IN ('content', 'values', 'metadata', 'insight', 'lighthouse')
            GROUP BY i.code 
            ORDER BY total_instances DESC
        ";
        $issuesStmt = $this->pdo->prepare($issuesSql);
        $issuesStmt->execute([$siteId]);
        $activeRows = $issuesStmt->fetchAll(PDO::FETCH_ASSOC);

        $nonComplianceItems = [];
        $activeFailingCriteria = []; // Map of criterion_id => instance count
        $activeFailingCodes = [];    // Map of code => page_count

        foreach ($activeRows as $row) {
            $code = (string)$row['code'];
            $rawMsg = (string)$row['message'];
            $rawCrit = (string)($row['criterion'] ?? '');
            $sourceType = (string)($row['source_type'] ?? 'static');
            $totalInstances = (int)$row['total_instances'];
            $pageCount = (int)$row['page_count'];

            $activeFailingCodes[strtolower(trim($code))] = [
                'instances' => $totalInstances,
                'page_count' => $pageCount
            ];

            $mapping = $this->resolveIssueMetadata($code, $rawCrit, $sourceType, $rawMsg);

            $remData = $this->remediationService->getRemediation($sourceType, $code);

            // Clean, non-technical plain English impact
            $plainImpact = !empty($remData['impact']) 
                ? (string)$remData['impact'] 
                : $mapping['default_impact'];
            
            // Non-technical remediation guidance
            $plainRemediation = !empty($remData['remediation'])
                ? (string)$remData['remediation']
                : $mapping['default_remediation'];

            $urls = !empty($row['url_list']) ? explode(',', (string)$row['url_list']) : [];
            $sampleUrls = array_slice($urls, 0, 3);
            $sampleUrlsFormatted = array_map(function($u) use ($siteUrl) {
                return [
                    'url' => $u,
                    'display_path' => $this->formatUrlPath($u, $siteUrl)
                ];
            }, $sampleUrls);

            // Build statutory sentence following GOV.UK style
            $statutoryPhrase = $mapping['statutory_phrase'];

            $nonComplianceItems[] = [
                'code' => $code,
                'title' => $mapping['clean_title'],
                'conformance' => $mapping['conformance'],
                'success_criteria' => $mapping['success_criteria'],
                'abilities_affected' => $mapping['abilities_affected'],
                'user_impact' => $plainImpact,
                'remediation' => $plainRemediation,
                'statutory_phrase' => $statutoryPhrase,
                'total_instances' => $totalInstances,
                'page_count' => $pageCount,
                'sample_urls' => $sampleUrlsFormatted,
                'fix_date' => $fixDate
            ];

            // Record criteria failures
            if (!empty($rawCrit)) {
                $cIds = explode(',', $rawCrit);
                foreach ($cIds as $cId) {
                    $cId = trim($cId);
                    if ($cId !== '') {
                        $activeFailingCriteria[$cId] = ($activeFailingCriteria[$cId] ?? 0) + $totalInstances;
                    }
                }
            }
        }

        // Sort non-compliance items by severity: Level A -> Level AA -> Level AAA -> Best Practices, then by frequency
        usort($nonComplianceItems, function($a, $b) {
            $rankMap = [
                'a' => 1,
                'aa' => 2,
                'aaa' => 3,
            ];
            $rankA = $rankMap[strtolower(trim($a['conformance']))] ?? 4;
            $rankB = $rankMap[strtolower(trim($b['conformance']))] ?? 4;
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }
            if ($a['total_instances'] !== $b['total_instances']) {
                return $b['total_instances'] <=> $a['total_instances'];
            }
            return strcmp($a['title'], $b['title']);
        });

        // If no active non-compliance issues are found, ensure accessibility score is 100%
        if (empty($nonComplianceItems)) {
            $accessibilityScore = 100;
        }

        // ---------------------------------------------------------------------
        // 3. Fetch Remediation Rules & Statutory Exceptions
        // ---------------------------------------------------------------------
        $rulesSql = "
            SELECT r.*, p.url as page_url 
            FROM remediation_rules r
            LEFT JOIN pages p ON r.page_url = p.url AND p.site_id = r.site_id
            WHERE r.site_id = ?
            ORDER BY r.id DESC
        ";
        $rulesStmt = $this->pdo->prepare($rulesSql);
        $rulesStmt->execute([$siteId]);
        $allRules = $rulesStmt->fetchAll(PDO::FETCH_ASSOC);

        $groupedDisproportionate = [];
        $groupedThirdParty = [];
        $groupedUserGenerated = [];

        foreach ($allRules as $rule) {
            $code = (string)($rule['issue_code'] ?? 'General Barrier');
            $cleanCode = strtolower(trim($code));

            // Strictly filter out non-accessibility rules (brand values, SEO, metadata, insights, NLP, profanity)
            if (preg_match('/^(brand-|brand-value-|seo-|meta-|og-|nlp-|content-|render-blocking|lighthouse-|insights?-|coga-profane)/i', $cleanCode)) {
                continue;
            }

            $newStatus = (string)($rule['new_status'] ?? '');
            $justification = !empty($rule['justification']) 
                ? (string)$rule['justification'] 
                : 'Documented technical exemption approved during compliance review.';
            $scope = (string)($rule['scope'] ?? 'instance');
            $pageUrl = !empty($rule['page_url']) ? (string)$rule['page_url'] : 'Site-wide';
            $displayUrl = ($pageUrl !== 'Site-wide') ? $this->formatUrlPath($pageUrl, $siteUrl) : 'Site-wide';

            $scopeLabels = [
                'site' => 'Site-wide',
                'page' => 'Page-wide',
                'instance' => 'Single Instance'
            ];
            $scopeLabel = $scopeLabels[$scope] ?? ucfirst($scope);

            $mapping = $this->resolveIssueMetadata($code, '', 'static', '');
            $cleanTitle = !empty($mapping['clean_title']) ? $mapping['clean_title'] : $this->reportRepo->getIssueMessage($code);
            $cleanTitle = $this->sanitizeIssueText($cleanTitle);

            $groupKey = $cleanCode . '|' . $scope . '|' . md5($justification);

            $vendor = '';
            $displayJustification = $justification;
            if ($newStatus === 'third_party') {
                if (preg_match('/^\[(.*?)\]\s*(.*)$/s', $justification, $vMatches)) {
                    $vendor = trim($vMatches[1]);
                    $displayJustification = trim($vMatches[2]);
                } else {
                    $knownVendors = [
                        'JudgeMe' => 'JudgeMe Product Reviews',
                        'Shopify' => 'Shopify Core / Platform',
                        'Faire' => 'Faire Wholesale Widget',
                        'Google' => 'Google Services / Embed',
                        'OpenStreetMap' => 'OpenStreetMap',
                        'Trustpilot' => 'Trustpilot Reviews',
                        'Klaviyo' => 'Klaviyo Signup Form'
                    ];
                    foreach ($knownVendors as $needle => $vName) {
                        if (stripos($justification, $needle) !== false) {
                            $vendor = $vName;
                            break;
                        }
                    }
                    if ($vendor === '' && !empty($site['statement_third_party_systems'])) {
                        $customList = json_decode((string)$site['statement_third_party_systems'], true);
                        if (is_array($customList)) {
                            foreach ($customList as $cVendor) {
                                if ($cVendor !== '' && stripos($justification, (string)$cVendor) !== false) {
                                    $vendor = (string)$cVendor;
                                    break;
                                }
                            }
                        }
                    }
                }
                if ($displayJustification === '') {
                    $displayJustification = 'Third-party component outside direct technical and editorial control.';
                }
            }

            $targetArray = null;
            if (in_array($newStatus, ['wont_fix', 'disproportionate_burden'], true)) {
                $targetArray = &$groupedDisproportionate;
            } elseif ($newStatus === 'third_party') {
                $targetArray = &$groupedThirdParty;
            } elseif ($newStatus === 'user_generated') {
                $targetArray = &$groupedUserGenerated;
            }

            if ($targetArray !== null) {
                if (!isset($targetArray[$groupKey])) {
                    $itemData = [
                        'code' => $code,
                        'title' => $cleanTitle,
                        'conformance' => $mapping['conformance'],
                        'success_criteria' => $mapping['success_criteria'],
                        'abilities_affected' => $mapping['abilities_affected'],
                        'justification' => ($newStatus === 'third_party') ? $displayJustification : $justification,
                        'scope' => $scopeLabel,
                        'url' => $pageUrl,
                        'display_url' => $displayUrl,
                        'instance_count' => 1,
                        'created_at' => !empty($rule['created_at']) ? date('j F Y', strtotime((string)$rule['created_at'])) : $datePrepared
                    ];
                    if ($newStatus === 'third_party') {
                        $itemData['vendor'] = $vendor;
                    }
                    $targetArray[$groupKey] = $itemData;
                } else {
                    $targetArray[$groupKey]['instance_count']++;
                }
            }
            unset($targetArray);
        }

        $formatGroupedItems = function(array $grouped) {
            $result = [];
            foreach ($grouped as $item) {
                $count = $item['instance_count'];
                if ($item['scope'] === 'Site-wide') {
                    $scopeFormatted = 'Site-wide';
                } elseif ($count > 1) {
                    $scopeFormatted = "{$item['scope']} ({$count} instances across pages, e.g. {$item['display_url']})";
                } else {
                    $scopeFormatted = "{$item['scope']} ({$item['display_url']})";
                }
                $item['scope_formatted'] = $scopeFormatted;
                $result[] = $item;
            }
            return $result;
        };

        $disproportionateBurdenItems = $formatGroupedItems($groupedDisproportionate);
        $thirdPartyItems = $formatGroupedItems($groupedThirdParty);
        $userGeneratedItems = $formatGroupedItems($groupedUserGenerated);

        // If the site setting has been flagged to ignore UGC, include a statutory exemption entry
        if (!empty($site['content_ignore_ugc'])) {
            $userGeneratedItems[] = [
                'code' => 'UGC-EXEMPTION',
                'title' => 'User-Generated Content (UGC)',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices',
                'abilities_affected' => 'Cognition, Reading',
                'justification' => 'User-generated content (including user-authored contributions, discussion posts, interactive canvas/journey elements, and comments marked with data-ugc or class ugc) is created by third-party end users and is exempt from editorial cognitive and readability auditing under applicable regulations.',
                'scope' => 'Site-wide',
                'scope_formatted' => 'Site-wide',
                'url' => 'Site-wide',
                'display_url' => 'Site-wide',
                'instance_count' => 1,
                'created_at' => $datePrepared
            ];
        }

        if (!empty($site['content_exclude_selectors'])) {
            $selectors = trim((string)$site['content_exclude_selectors']);
            $userGeneratedItems[] = [
                'code' => 'CUSTOM-EXCLUSIONS',
                'title' => "Excluded Content Selectors ({$selectors})",
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices',
                'abilities_affected' => 'Cognition, Reading',
                'justification' => "Specific dynamic, third-party, or user-submitted content containers matching the selector(s) '{$selectors}' are exempt from the scope of automated cognitive and readability monitoring.",
                'scope' => 'Site-wide',
                'scope_formatted' => 'Site-wide',
                'url' => 'Site-wide',
                'display_url' => 'Site-wide',
                'instance_count' => 1,
                'created_at' => $datePrepared
            ];
        }

        // ---------------------------------------------------------------------
        // 4. Determine Statutory Compliance Status
        // ---------------------------------------------------------------------
        $hasNonCompliance = count($nonComplianceItems) > 0;
        $hasDisproportionateBurden = count($disproportionateBurdenItems) > 0;
        $hasThirdParty = count($thirdPartyItems) > 0;
        $hasUserGenerated = count($userGeneratedItems) > 0;
        $hasOutOfScope = ($hasThirdParty || $hasUserGenerated);

        if (!$hasNonCompliance && !$hasDisproportionateBurden && !$hasOutOfScope) {
            $complianceStatus = 'fully compliant';
            $isFullyCompliant = true;
            $isPartiallyCompliant = false;
            $isNotCompliant = false;
        } elseif ($hasNonCompliance || $hasDisproportionateBurden || $hasOutOfScope) {
            $complianceStatus = 'partially compliant';
            $isFullyCompliant = false;
            $isPartiallyCompliant = true;
            $isNotCompliant = false;
        } else {
            $complianceStatus = 'not compliant';
            $isFullyCompliant = false;
            $isPartiallyCompliant = false;
            $isNotCompliant = true;
        }

        $orgType = (string)($site['statement_org_type'] ?? 'public_sector');
        $isPrivateSector = ($orgType === 'private');
        $isPublicSector = !$isPrivateSector;
        $includeAppendix = !isset($site['statement_include_appendix']) || !empty($site['statement_include_appendix']);
        $showRuleCodes = !empty($site['statement_show_rule_codes']);
        $assessManualDone = !isset($site['statement_assess_manual']) || (int)$site['statement_assess_manual'] === 1;

        $summaryParts = [];
        if ($isFullyCompliant) {
            $summaryParts[] = "This website meets WCAG {$targetVersion} Level {$targetLevel} across {$totalPagesScanned} scanned pages.";
        } else {
            $summaryParts[] = "This website is {$complianceStatus} with WCAG {$targetVersion} Level {$targetLevel} across {$totalPagesScanned} scanned pages.";
        }
        if ($hasNonCompliance) {
            $summaryParts[] = count($nonComplianceItems) . " area(s) are currently being improved" . (!empty($fixDate) ? " (target date: {$fixDate})" : "") . ".";
        }
        if ($hasThirdParty) {
            $summaryParts[] = count($thirdPartyItems) . " limitation(s) stem from third-party plugins or embedded tools outside our direct control.";
        }
        if (!empty($contactEmail)) {
            $summaryParts[] = "If you need help using the site or require an alternative format, email {$contactEmail} (we aim to reply within {$responseDays} days).";
        }
        $atAGlanceSummary = implode(' ', $summaryParts);

        // ---------------------------------------------------------------------
        // 5. Build Appendix 1: Detailed Breakdown of Compliance Score Table
        // ---------------------------------------------------------------------
        $appendixScoreRows = $this->buildAppendixScoreTable($activeFailingCodes, $totalPagesScanned, $allRules, $assessManualDone, $isPrivateSector);

        return [
            // Site & Organization
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'org_name' => $orgName,
            'target_version' => $targetVersion,
            'target_level' => $targetLevel,
            'standard_name' => "WCAG {$targetVersion} Level {$targetLevel}",
            'total_pages_scanned' => $totalPagesScanned,
            'accessibility_score' => $accessibilityScore,
            'is_public_sector' => $isPublicSector,
            'is_private_sector' => $isPrivateSector,
            'include_appendix' => $includeAppendix,
            'show_rule_codes' => $showRuleCodes,
            'at_a_glance_summary' => $atAGlanceSummary,

            // Contacts, Approver & Timelines
            'contact_name' => $contactName,
            'contact_email' => $contactEmail,
            'contact_phone' => $contactPhone,
            'contact_address' => $contactAddress,
            'contact_social' => $contactSocial,
            'response_days' => $responseDays,
            'feedback_details' => $feedbackContact,
            'fix_date' => $fixDate,
            'has_contact_name' => !empty($contactName),
            'has_email' => !empty($contactEmail),
            'has_phone' => !empty($contactPhone),
            'has_address' => !empty($contactAddress),
            'has_social' => !empty($contactSocial),
            'has_contact_details' => (!empty($contactEmail) || !empty($contactPhone) || !empty($contactAddress) || !empty($contactSocial) || !empty($contactName)),

            'approved_by' => $approvedBy,
            'approver_role' => $approverRole,
            'approver_org' => $approverOrg,
            'approved_by_with_role' => !empty($approverRole) ? "{$approvedBy} – {$approverRole}" : $approvedBy,
            'approver_title_md' => !empty($approverRole) ? "**{$approvedBy}** – *{$approverRole}*" : "**{$approvedBy}**",
            'approver_title_html' => !empty($approverRole) ? "<strong>" . htmlspecialchars($approvedBy) . "</strong> – <em>" . htmlspecialchars($approverRole) . "</em>" : "<strong>" . htmlspecialchars($approvedBy) . "</strong>",
            'has_approval' => !empty($approvedBy),
            'has_approver_role' => !empty($approverRole),

            // Assessment & Tech Specs
            'assessment_approach' => $customAssessmentNotes ?: ($assessmentApproaches[0]['description'] ?? ''),
            'assessment_approaches' => $assessmentApproaches,
            'tech_spec' => $techSpec,
            'tech_spec_items' => $techSpecItems,

            // Dates
            'date_prepared' => $datePrepared,
            'date_reviewed' => $dateReviewed,
            'date_tested' => $dateTested,
            'date_updated' => $dateUpdated,

            // Compliance Status
            'compliance_status' => $complianceStatus,
            'is_fully_compliant' => $isFullyCompliant,
            'is_partially_compliant' => $isPartiallyCompliant,
            'is_not_compliant' => $isNotCompliant,

            // Statutory Sections
            'has_non_compliance' => $hasNonCompliance,
            'non_compliance_count' => count($nonComplianceItems),
            'non_compliance_items' => $nonComplianceItems,

            'has_disproportionate_burden' => $hasDisproportionateBurden,
            'disproportionate_burden_count' => count($disproportionateBurdenItems),
            'disproportionate_burden_items' => $disproportionateBurdenItems,

            'has_out_of_scope' => $hasOutOfScope,
            'has_third_party' => $hasThirdParty,
            'third_party_count' => count($thirdPartyItems),
            'third_party_items' => $thirdPartyItems,

            'has_user_generated' => $hasUserGenerated,
            'user_generated_count' => count($userGeneratedItems),
            'user_generated_items' => $userGeneratedItems,
            'content_ignore_ugc' => !empty($site['content_ignore_ugc']),
            'content_exclude_selectors' => !empty($site['content_exclude_selectors']) ? (string)$site['content_exclude_selectors'] : '',

            // Appendix 1: Detailed Compliance Scores
            'has_appendix' => $includeAppendix && count($appendixScoreRows) > 0,
            'appendix_score_rows' => $appendixScoreRows,

            // Appendix 2: Omni-Score Component Breakdown
            'engine_breakdown_items' => $engineBreakdownItems
        ];
    }

    /**
     * Sanitize issue text, stripping/replacing HTML tags to prevent broken markdown/HTML tables.
     */
    private function sanitizeIssueText(string $text): string {
        $text = preg_replace('/<h([1-6])>/i', 'H$1 heading ', $text);
        $text = preg_replace('/<\/h[1-6]>/i', '', $text);
        $text = preg_replace('/<([a-z0-9_-]+)>/i', '$1 element ', $text);
        $text = preg_replace('/<\/([a-z0-9_-]+)>/i', '', $text);
        $text = strip_tags($text);
        $text = htmlspecialchars_decode($text, ENT_QUOTES);
        // Strip redundant criteria prefixes like "WCAG 1.4.3: " or "WCAG 3.1.5: " or "COG: "
        $text = preg_replace('/^(WCAG\s+[0-9]\.[0-9](\.[0-9]+)?|COG|BP)\s*:\s*/i', '', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    /**
     * Get clean canonical title for an issue code if defined in dictionary.
     */
    public static function getCanonicalTitle(string $code): ?string {
        $c = strtolower(trim($code));
        $map = self::getCanonicalMap();
        return $map[$c]['clean_title'] ?? null;
    }

    /**
     * Get the canonical metadata map for all known rules.
     */
    public static function getCanonicalMap(): array {
        static $map = null;
        if ($map !== null) {
            return $map;
        }

        // 1. Comprehensive canonical metadata dictionary
        $map = [
            // --- Static & AXE ---
            'color-contrast' => [
                'clean_title' => 'Colour contrast does not meet minimum requirement',
                'conformance' => 'AA',
                'success_criteria' => '1.4.3: Contrast (Minimum)',
                'abilities_affected' => 'Colour perception, Vision',
                'statutory_phrase' => 'Some text elements do not have sufficient contrast against their background. This fails WCAG 2.2 success criterion 1.4.3 (Contrast Minimum).',
                'default_impact' => 'Low contrast makes text difficult or impossible to read for users with low vision or colour blindness.',
                'default_remediation' => 'Adjust foreground and background colours to meet the minimum contrast ratio of 4.5:1 (or 3:1 for large text).'
            ],
            'image-alt' => [
                'clean_title' => 'Image missing a text alternative',
                'conformance' => 'A',
                'success_criteria' => '1.1.1: Non-text Content',
                'abilities_affected' => 'Vision',
                'statutory_phrase' => 'Some informative images do not have a text alternative. This fails WCAG 2.2 success criterion 1.1.1 (Non-text Content).',
                'default_impact' => 'Screen reader users will miss the information or context conveyed by these images.',
                'default_remediation' => 'Add meaningful alt attribute text to informative images or alt="" to decorative images.'
            ],
            'button-name' => [
                'clean_title' => 'Button missing a text alternative or accessible name',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Vision, Mobility',
                'statutory_phrase' => 'Some interactive buttons lack accessible names. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Screen reader users hear "button" without knowing its function or purpose.',
                'default_remediation' => 'Provide clear button text or an aria-label attribute.'
            ],
            'link-name' => [
                'clean_title' => 'Link missing a text alternative or accessible name',
                'conformance' => 'A',
                'success_criteria' => '2.4.4: Link Purpose (In Context), 4.1.2: Name, Role, Value',
                'abilities_affected' => 'Cognition, Mobility, Vision',
                'statutory_phrase' => 'Some links lack text or have non-descriptive names. This fails WCAG 2.2 success criteria 2.4.4 (Link Purpose in Context) and 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Users relying on screen readers or link lists cannot determine the destination of the link.',
                'default_remediation' => 'Ensure all links contain descriptive text or an aria-label describing their target.'
            ],
            'document-title' => [
                'clean_title' => 'Page missing a title',
                'conformance' => 'A',
                'success_criteria' => '2.4.2: Page Titled',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Some pages lack descriptive title elements. This fails WCAG 2.2 success criterion 2.4.2 (Page Titled).',
                'default_impact' => 'Users cannot quickly identify the topic or purpose of the page when switching tabs or using screen readers.',
                'default_remediation' => 'Add a unique, descriptive <title> tag within the <head> of every page.'
            ],
            'html-has-lang' => [
                'clean_title' => 'Page language has not been identified',
                'conformance' => 'A',
                'success_criteria' => '3.1.1: Language of Page',
                'abilities_affected' => 'Vision, Cognition',
                'statutory_phrase' => 'The default human language of the page is not declared. This fails WCAG 2.2 success criterion 3.1.1 (Language of Page).',
                'default_impact' => 'Screen readers may use incorrect accent, phonetics, or pronunciation rules when reading the page.',
                'default_remediation' => 'Add a valid lang attribute to the <html> opening tag (e.g. lang="en").'
            ],
            'empty-heading' => [
                'clean_title' => 'Empty headings detected',
                'conformance' => 'A',
                'success_criteria' => '1.3.1: Info and Relationships',
                'abilities_affected' => 'Vision, Cognition',
                'statutory_phrase' => 'Heading elements are present in the DOM without text content. This fails WCAG 2.2 success criterion 1.3.1 (Info and Relationships).',
                'default_impact' => 'Screen reader users navigating by heading structures encounter blank stops and confusing structure.',
                'default_remediation' => 'Remove empty heading tags or provide meaningful descriptive text.'
            ],
            'frame-title' => [
                'clean_title' => 'Inline frame missing a text alternative',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Vision',
                'statutory_phrase' => 'Embedded iframe elements lack title attributes. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Screen reader users are unable to identify the content or purpose of the embedded frame.',
                'default_remediation' => 'Add a descriptive title attribute to all <iframe> elements.'
            ],
            'hidden-focusable' => [
                'clean_title' => 'Hidden element has focusable content',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Vision, Mobility',
                'statutory_phrase' => 'Hidden components contain focusable interactive elements. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Keyboard users can navigate into invisible elements, losing their visual tracking point.',
                'default_remediation' => 'Ensure hidden elements have tabindex="-1" or inert applied.'
            ],
            'bypass' => [
                'clean_title' => 'Skip to main content link is missing',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => '2.4.1: Bypass Blocks',
                'abilities_affected' => 'Mobility, Vision',
                'statutory_phrase' => 'No skip mechanism is provided to bypass repeated navigation menus. This fails WCAG 2.2 success criterion 2.4.1 (Bypass Blocks).',
                'default_impact' => 'Keyboard users must tab through extensive repetitive navigation menus on every page load.',
                'default_remediation' => 'Add a skip-to-content link as the first focusable element on the page.'
            ],

            // --- Heuristics & Sensory ---
            'focus-invisible' => [
                'clean_title' => 'Keyboard focus indicator is missing or invisible',
                'conformance' => 'AA',
                'success_criteria' => '2.4.7: Focus Visible',
                'abilities_affected' => 'Cognition, Mobility',
                'statutory_phrase' => 'Some interactive elements have no visible focus outline when navigated via keyboard. This fails WCAG 2.2 success criterion 2.4.7 (Focus Visible).',
                'default_impact' => 'Sighted keyboard users cannot track which element is currently active or focused.',
                'default_remediation' => 'Ensure all interactive controls have a prominent :focus-visible outline.'
            ],
            'focus-order-visual' => [
                'clean_title' => 'Visual focus order contains unexpected upward or non-linear jumps',
                'conformance' => 'A',
                'success_criteria' => '1.3.2: Meaningful Sequence',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Keyboard focus moves in an illogical or disorienting visual sequence. This fails WCAG 2.2 success criterion 1.3.2 (Meaningful Sequence).',
                'default_impact' => 'Sighted keyboard users can lose their place or become disoriented when tab navigation jumps unexpectedly across the layout.',
                'default_remediation' => 'Reorder DOM elements to match the intended visual flow or adjust CSS positioning/flex order.'
            ],
            'focus-order-tabindex' => [
                'clean_title' => 'Positive tabindex disrupts natural document tab order',
                'conformance' => 'A',
                'success_criteria' => '2.4.3: Focus Order',
                'abilities_affected' => 'Mobility, Cognition',
                'statutory_phrase' => 'Elements use positive tabindex attributes (> 0), disrupting standard tab order. This fails WCAG 2.2 success criterion 2.4.3 (Focus Order).',
                'default_impact' => 'Keyboard users experience jumping focus before reaching primary navigation and page landmarks.',
                'default_remediation' => 'Remove positive tabindex values and structure DOM in logical reading order with tabindex="0" where necessary.'
            ],
            'focus-occlusion' => [
                'clean_title' => 'Keyboard focus indicator obscured by sticky headers or fixed overlays',
                'conformance' => 'AA',
                'success_criteria' => '2.4.11: Focus Not Obscured (Minimum)',
                'abilities_affected' => 'Cognition, Mobility, Vision',
                'statutory_phrase' => 'The currently focused interactive element is hidden behind a fixed banner or modal overlay. This fails WCAG 2.2 success criterion 2.4.11 (Focus Not Obscured Minimum).',
                'default_impact' => 'Keyboard users cannot see what element they are interacting with when scrolling beneath fixed elements.',
                'default_remediation' => 'Add scroll-margin-top or adjust z-index and modal backdrop handling so focused items stay visible.'
            ],
            'focus-contrast' => [
                'clean_title' => 'Keyboard focus indicator outline has insufficient contrast (< 3:1)',
                'conformance' => 'AA',
                'success_criteria' => '1.4.11: Non-text Contrast',
                'abilities_affected' => 'Colour perception, Vision',
                'statutory_phrase' => 'Keyboard focus indicator outlines do not meet the 3:1 non-text contrast ratio against adjacent colors. This fails WCAG 2.2 success criterion 1.4.11 (Non-text Contrast).',
                'default_impact' => 'Low vision and keyboard users cannot clearly identify the active element.',
                'default_remediation' => 'Use high-contrast focus rings with at least a 3:1 contrast ratio against both background and component colors.'
            ],
            'focus-reset' => [
                'clean_title' => 'Keyboard focus reset to document body during dynamic interaction',
                'conformance' => 'A',
                'success_criteria' => '2.4.3: Focus Order',
                'abilities_affected' => 'Cognition, Mobility',
                'statutory_phrase' => 'Interacting with dynamic controls unexpectedly resets focus to the top of the document. This fails WCAG 2.2 success criterion 2.4.3 (Focus Order).',
                'default_impact' => 'Keyboard users are sent back to the top of the page, forcing them to re-navigate the entire interface.',
                'default_remediation' => 'Maintain focus context or programmatically move focus to the updated container/trigger element.'
            ],
            'keyboard-trap' => [
                'clean_title' => 'Keyboard trap detected',
                'conformance' => 'A',
                'success_criteria' => '2.1.2: No Keyboard Trap',
                'abilities_affected' => 'Mobility',
                'statutory_phrase' => 'Focus becomes trapped inside an element with no keyboard exit. This fails WCAG 2.2 success criterion 2.1.2 (No Keyboard Trap).',
                'default_impact' => 'Keyboard-only users cannot exit the component and must restart their browser session.',
                'default_remediation' => 'Ensure standard Escape or Tab cycling releases focus cleanly.'
            ],
            'aria-integrity' => [
                'clean_title' => 'ARIA state mismatch between programmatic attributes and visual representation',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Vision, Cognition',
                'statutory_phrase' => 'Component ARIA attributes (e.g. aria-expanded) do not reflect the visual open/closed state. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Screen reader users receive false status feedback about widget states.',
                'default_remediation' => 'Keep ARIA states synchronized via JavaScript when components expand, collapse, or change status.'
            ],
            'validation-focus-fail' => [
                'clean_title' => 'Form submission error occurred without focus moving to the invalid input',
                'conformance' => 'A',
                'success_criteria' => '3.3.1: Error Identification',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Form validation errors are displayed visually but keyboard focus is not moved to the offending field or error summary. This fails WCAG 2.2 success criterion 3.3.1 (Error Identification).',
                'default_impact' => 'Sighted and screen reader keyboard users are not directed to problem fields, leading to repeated submission failures.',
                'default_remediation' => 'Programmatically shift focus to an error summary banner or the first invalid form input upon failed submission.'
            ],
            'validation-association-fail' => [
                'clean_title' => 'Error message is not programmatically linked to form input via ARIA',
                'conformance' => 'AA',
                'success_criteria' => '3.3.1: Error Identification, 3.3.3: Error Suggestion',
                'abilities_affected' => 'Vision, Cognition',
                'statutory_phrase' => 'Form validation error text is displayed visually but not linked to the input via aria-describedby or aria-errormessage. This fails WCAG 2.2 success criteria 3.3.1 (Error Identification) and 3.3.3 (Error Suggestion).',
                'default_impact' => 'Screen reader users cannot hear the specific validation message when focusing on the invalid field.',
                'default_remediation' => 'Link error message elements to input fields using aria-describedby or aria-errormessage with aria-invalid="true".'
            ],
            'silent-update' => [
                'clean_title' => 'Dynamic content update occurs without screen reader notification (ARIA Live)',
                'conformance' => 'AA',
                'success_criteria' => '4.1.3: Status Messages',
                'abilities_affected' => 'Vision, Cognition',
                'statutory_phrase' => 'Dynamic page changes or asynchronous notifications occur without an ARIA live region announcement. This fails WCAG 2.2 success criterion 4.1.3 (Status Messages).',
                'default_impact' => 'Blind and low vision users are unaware that content or filter results have updated dynamically.',
                'default_remediation' => 'Wrap status updates in container elements with role="status" or aria-live="polite".'
            ],
            'state-mismatch-ghost' => [
                'clean_title' => 'Ghost state change detected without corresponding content update',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Control state changed programmatically but no visible content or action occurred. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Screen reader users are announced a state change that does not correspond to real content.',
                'default_remediation' => 'Ensure interactive controls only trigger state changes when functional content is updated.'
            ],
            'state-mismatch-broken' => [
                'clean_title' => 'Interactive ARIA control triggered no state or visual response',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Mobility, Cognition, Vision',
                'statutory_phrase' => 'An interactive control with ARIA markup failed to respond when activated. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Users cannot activate the expected functionality with assistive technologies.',
                'default_remediation' => 'Attach valid event handlers and update ARIA attributes upon user interaction.'
            ],
            'vanishing-content' => [
                'clean_title' => 'Temporary alert or message vanishes before users can read it',
                'conformance' => 'A',
                'success_criteria' => '2.2.1: Timing Adjustable',
                'abilities_affected' => 'Cognition, Mobility, Vision',
                'statutory_phrase' => 'Ephemeral toast alerts or status messages disappear automatically without allowing users sufficient time to read or pause. This fails WCAG 2.2 success criterion 2.2.1 (Timing Adjustable).',
                'default_impact' => 'Users with reading impairments, cognitive disabilities, or motor limitations miss important messages before finishing them.',
                'default_remediation' => 'Keep alerts persistent until dismissed by the user, or provide an adjustable timeout setting.'
            ],
            'layout-shift' => [
                'clean_title' => 'Unexpected layout shift detected',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices',
                'abilities_affected' => 'Cognition, Mobility',
                'statutory_phrase' => 'Elements shift position abruptly during page rendering, causing accidental clicks.',
                'default_impact' => 'Users with motor challenges or cognitive disabilities may mis-click or lose their reading position.',
                'default_remediation' => 'Set explicit aspect-ratio, width, and height on dynamic elements.'
            ],
            'ghost-modal' => [
                'clean_title' => 'Ghost modal overlay detected without dialog semantics',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Vision, Mobility, Cognition',
                'statutory_phrase' => 'Visual modal dialogs lack ARIA modal attributes. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Screen reader users do not receive notification that a modal opened and background content remains readable.',
                'default_remediation' => 'Use role="dialog", aria-modal="true", and manage focus trapping.'
            ],
            'color-dependency' => [
                'clean_title' => 'Information or status conveyed through colour alone',
                'conformance' => 'A',
                'success_criteria' => '1.4.1: Use of Color',
                'abilities_affected' => 'Colour perception, Vision',
                'statutory_phrase' => 'Elements (such as status indicators or links in body text) rely solely on color to convey information without icons, text, or underlines. This fails WCAG 2.2 success criterion 1.4.1 (Use of Color).',
                'default_impact' => 'Color blind users and those using high-contrast modes cannot distinguish status states or interactive links.',
                'default_remediation' => 'Supplement color with text labels, icons, patterns, or standard underlines.'
            ],
            'visual-only-captcha' => [
                'clean_title' => 'Visual CAPTCHA provided without non-visual alternative',
                'conformance' => 'A',
                'success_criteria' => '1.1.1: Non-text Content',
                'abilities_affected' => 'Vision, Cognition',
                'statutory_phrase' => 'A visual CAPTCHA verification is required without an accessible audio or non-visual alternative. This fails WCAG 2.2 success criterion 1.1.1 (Non-text Content).',
                'default_impact' => 'Blind, low vision, and dyslexic users cannot complete form submissions protected by visual CAPTCHA.',
                'default_remediation' => 'Provide audio CAPTCHA alternatives, biometric verification, or honeypot / rate-limit protection.'
            ],
            'motion-unstoppable' => [
                'clean_title' => 'Animated content or carousel moves automatically without pause control',
                'conformance' => 'A',
                'success_criteria' => '2.2.2: Pause, Stop, Hide',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Moving, scrolling, or auto-updating content starts automatically and lasts more than 5 seconds without a pause, stop, or hide control. This fails WCAG 2.2 success criterion 2.2.2 (Pause, Stop, Hide).',
                'default_impact' => 'Continuous movement distracts users with ADHD or cognitive disabilities and causes visual fatigue.',
                'default_remediation' => 'Provide a prominent pause/play toggle button and respect prefers-reduced-motion media query.'
            ],
            'motion-actuation' => [
                'clean_title' => 'Functions triggered by device motion lack button/touch alternatives',
                'conformance' => 'A',
                'success_criteria' => '2.5.4: Motion Actuation',
                'abilities_affected' => 'Mobility',
                'statutory_phrase' => 'Functionality triggered by shaking or tilting the device cannot be operated via standard user interface controls. This fails WCAG 2.2 success criterion 2.5.4 (Motion Actuation).',
                'default_impact' => 'Users with physical disabilities whose devices are mounted to wheelchairs or stands cannot shake or tilt their device.',
                'default_remediation' => 'Provide conventional buttons or switches for all motion-activated features and allow motion input to be disabled.'
            ],
            'pointer-gestures' => [
                'clean_title' => 'Complex path-based or multi-touch gestures lack single-pointer alternatives',
                'conformance' => 'A',
                'success_criteria' => '2.5.1: Pointer Gestures, 2.5.7: Dragging Movements',
                'abilities_affected' => 'Mobility',
                'statutory_phrase' => 'Interactive components require multi-point gestures (pinch-zoom) or path-based dragging without single-point tap or button alternatives. This fails WCAG 2.2 success criteria 2.5.1 (Pointer Gestures) and 2.5.7 (Dragging Movements).',
                'default_impact' => 'Users with motor impairments or those using head wands, eye-tracking, or specialized trackballs cannot perform dragging or pinching gestures.',
                'default_remediation' => 'Provide buttons (e.g. +/- zoom or up/down reorder buttons) as single-pointer alternatives to complex drag/pinch gestures.'
            ],
            'meta-refresh' => [
                'clean_title' => 'Automatic timed page refresh or redirect without user control',
                'conformance' => 'A',
                'success_criteria' => '2.2.1: Timing Adjustable',
                'abilities_affected' => 'Cognition, Mobility, Vision',
                'statutory_phrase' => 'The page automatically refreshes or redirects via meta-refresh tags without giving users control to extend or cancel the timer. This fails WCAG 2.2 success criterion 2.2.1 (Timing Adjustable).',
                'default_impact' => 'Users are abruptly interrupted while reading or filling out forms when the page refreshes unexpectedly.',
                'default_remediation' => 'Avoid using <meta http-equiv="refresh"> and handle session lifecycle transparently or with user-prompted extensions.'
            ],
            'session-timeout' => [
                'clean_title' => 'Session timeout without advance warning or extension option',
                'conformance' => 'A',
                'success_criteria' => '2.2.1: Timing Adjustable',
                'abilities_affected' => 'Cognition, Mobility, Vision',
                'statutory_phrase' => 'User sessions expire without an accessible 20-second advance warning and simple extension mechanism. This fails WCAG 2.2 success criterion 2.2.1 (Timing Adjustable).',
                'default_impact' => 'Users with disabilities who require extra time to enter information lose their unsaved form data.',
                'default_remediation' => 'Warn users before timing out and allow them to extend the session with a simple key press or button tap.'
            ],
            'hover-focus-dismiss' => [
                'clean_title' => 'Hover or focus content cannot be dismissed without moving pointer or is not hoverable',
                'conformance' => 'AA',
                'success_criteria' => '1.4.13: Content on Hover or Focus',
                'abilities_affected' => 'Vision, Mobility',
                'statutory_phrase' => 'Tooltips or popovers appearing on hover/focus lack an escape/dismiss key, disappear when the pointer moves over them, or are not persistent. This fails WCAG 2.2 success criterion 1.4.13 (Content on Hover or Focus).',
                'default_impact' => 'Users with screen magnifiers or tremors cannot view additional content or dismiss obscuring overlays.',
                'default_remediation' => 'Ensure hover popovers can be dismissed with the Escape key without moving the pointer, and can be hovered directly.'
            ],
            'text-spacing' => [
                'clean_title' => 'Text spacing override causes clipping or content truncation',
                'conformance' => 'AA',
                'success_criteria' => '1.4.12: Text Spacing',
                'abilities_affected' => 'Vision, Reading',
                'statutory_phrase' => 'Content or containers truncate, overlap, or clip when user text spacing overrides (line height, letter spacing, word spacing) are applied. This fails WCAG 2.2 success criterion 1.4.12 (Text Spacing).',
                'default_impact' => 'Users with dyslexia and low vision who increase text spacing cannot read clipped or obscured content.',
                'default_remediation' => 'Avoid fixed container heights on text elements and ensure layouts accommodate expanded text spacing.'
            ],
            'orientation-lock' => [
                'clean_title' => 'Content orientation is locked to a single portrait or landscape view',
                'conformance' => 'AA',
                'success_criteria' => '1.3.4: Orientation',
                'abilities_affected' => 'Mobility, Vision',
                'statutory_phrase' => 'The display is restricted to a single orientation (portrait or landscape). This fails WCAG 2.2 success criterion 1.3.4 (Orientation).',
                'default_impact' => 'Users who have their devices mounted in a fixed position (e.g. wheelchair armrests) cannot view the site properly.',
                'default_remediation' => 'Remove orientation locks in CSS/JS and ensure responsive styles adapt to both orientations.'
            ],

            // --- COGA & Neurodivergent Engine Codes ---
            'coga_g2_multiple_h1' => [
                'clean_title' => 'Multiple main headings (H1) on a single page',
                'conformance' => 'AA',
                'success_criteria' => '1.3.1: Info and Relationships',
                'abilities_affected' => 'Cognition, Reading, Vision',
                'statutory_phrase' => 'Multiple top-level headings were detected on a single page. This fails WCAG 2.2 success criterion 1.3.1 (Info and Relationships).',
                'default_impact' => 'Having multiple main H1 headings confuses screen reader users and those with cognitive disabilities trying to understand the primary topic of the page.',
                'default_remediation' => 'Ensure each page has exactly one main H1 heading representing the page title, and use H2–H6 for subsequent sections.'
            ],
            'coga_g1_semantics' => [
                'clean_title' => 'Interactive control missing appropriate semantic role',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Cognition, Mobility, Vision',
                'statutory_phrase' => 'Interactive controls lack appropriate semantic roles (e.g. role="button"). This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Screen reader and keyboard users cannot understand how to interact with the element.',
                'default_remediation' => 'Use native HTML elements (<button>, <a>) or declare explicit ARIA roles.'
            ],
            'coga_g1_focus' => [
                'clean_title' => 'Interactive element not accessible via keyboard focus',
                'conformance' => 'A',
                'success_criteria' => '2.1.1: Keyboard',
                'abilities_affected' => 'Mobility, Vision',
                'statutory_phrase' => 'Interactive elements cannot receive keyboard focus. This fails WCAG 2.2 success criterion 2.1.1 (Keyboard).',
                'default_impact' => 'Keyboard users cannot navigate to or activate the control.',
                'default_remediation' => 'Add tabindex="0" or use native interactive elements.'
            ],
            'coga_g1_empty_link' => [
                'clean_title' => 'Link without valid destination used as interactive button',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Cognition, Mobility, Vision',
                'statutory_phrase' => 'Anchor tags acting as buttons lack href attributes. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Assistive technologies treat empty links as unclickable text.',
                'default_remediation' => 'Use native <button> elements for in-page script triggers.'
            ],
            'coga_g1_icon_label' => [
                'clean_title' => 'Interactive icon-only element missing accessible name',
                'conformance' => 'A',
                'success_criteria' => '4.1.2: Name, Role, Value',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Icon-only buttons lack accompanying visible or accessible text. This fails WCAG 2.2 success criterion 4.1.2 (Name, Role, Value).',
                'default_impact' => 'Users cannot understand what abstract icons do without visible labels or audio names.',
                'default_remediation' => 'Add visible labels or aria-label attributes to all icon buttons.'
            ],
            'coga_g2_heading_skip' => [
                'clean_title' => 'Heading levels skipped in page structure',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => '1.3.1: Info and Relationships',
                'abilities_affected' => 'Cognition, Reading, Vision',
                'statutory_phrase' => 'Heading hierarchy skips levels (e.g. H2 followed directly by H4). This fails WCAG 2.2 success criterion 1.3.1 (Info and Relationships).',
                'default_impact' => 'Non-sequential headings create a disorienting mental outline for screen reader users.',
                'default_remediation' => 'Structure headings in logical consecutive order (H1 -> H2 -> H3).'
            ],
            'coga_g2_no_nav' => [
                'clean_title' => 'Page lacks navigation landmark element',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => '1.3.1: Info and Relationships, 2.4.1: Bypass Blocks',
                'abilities_affected' => 'Vision, Mobility',
                'statutory_phrase' => 'No <nav> landmark found on the page.',
                'default_impact' => 'Assistive technology users cannot quickly jump to site navigation menus.',
                'default_remediation' => 'Wrap site navigation menus inside semantic <nav> elements.'
            ],
            'coga_heuristic_excessive_nav' => [
                'clean_title' => 'Excessive navigation landmarks on a single page',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices (COGA 4.3)',
                'abilities_affected' => 'Cognition, Attention',
                'statutory_phrase' => 'Too many navigation landmarks were detected on the page, scattering cognitive focus.',
                'default_impact' => 'Excessive landmarks overwhelm users trying to locate key primary links.',
                'default_remediation' => 'Consolidate navigation landmarks and label distinct menus with aria-label.'
            ],
            'coga_heuristic_overloaded_menu' => [
                'clean_title' => 'Navigation menu contains excessive links causing cognitive overload',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices (COGA 4.3)',
                'abilities_affected' => 'Cognition, Memory',
                'statutory_phrase' => 'Navigation menu contains more than 9 links without sub-grouping.',
                'default_impact' => 'Overcrowded menus exceed working memory capacity for users with cognitive disabilities.',
                'default_remediation' => 'Group navigation into categorized sub-sections with clear headings.'
            ],
            'coga_heuristic_menu_depth' => [
                'clean_title' => 'Deeply nested navigation hierarchy impairs working memory',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices (COGA 4.3)',
                'abilities_affected' => 'Cognition, Memory',
                'statutory_phrase' => 'Navigation hierarchy has deep nesting levels requiring high working memory.',
                'default_impact' => 'Users easily lose their orientation when navigating through multiple flyout sub-menus.',
                'default_remediation' => 'Flatten navigation menus to no more than 2–3 levels of depth.'
            ],
            'coga_g3_wall_of_text' => [
                'clean_title' => 'Unbroken paragraph exceeds 150 words',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => '3.1.5: Reading Level',
                'abilities_affected' => 'Cognition, Reading',
                'statutory_phrase' => 'Paragraph exceeds recommended reading chunk length (150 words).',
                'default_impact' => 'Dense blocks of text cause cognitive fatigue for readers with dyslexia or attention difficulties.',
                'default_remediation' => 'Break large paragraphs into smaller chunks, bullet points, and subheadings.'
            ],
            'coga_g4_strict_pattern' => [
                'clean_title' => 'Form input has strict format requirements without helper instructions',
                'conformance' => 'A',
                'success_criteria' => '3.3.2: Labels or Instructions',
                'abilities_affected' => 'Cognition, Reading',
                'statutory_phrase' => 'Form field enforces strict pattern validation without visible instructions. This fails WCAG 2.2 success criterion 3.3.2 (Labels or Instructions).',
                'default_impact' => 'Users cannot determine the expected input format (e.g. phone number or postcode spacing).',
                'default_remediation' => 'Add clear helper text and format examples near the input field.'
            ],
            'coga_g4_missing_error_desc' => [
                'clean_title' => 'Form validation error not programmatically linked to field',
                'conformance' => 'A',
                'success_criteria' => '3.3.1: Error Identification',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Invalid field is missing aria-describedby linking to its error message. This fails WCAG 2.2 success criterion 3.3.1 (Error Identification).',
                'default_impact' => 'Screen reader users are not told why their input was rejected upon form submission.',
                'default_remediation' => 'Link error text elements to inputs using aria-describedby="error-id".'
            ],
            'coga_g5_autoplay' => [
                'clean_title' => 'Distracting media element plays automatically',
                'conformance' => 'A',
                'success_criteria' => '1.4.2: Audio Control, 2.2.2: Pause, Stop, Hide',
                'abilities_affected' => 'Cognition, Hearing, Attention',
                'statutory_phrase' => 'Media element has autoplay enabled. This fails WCAG 2.2 success criteria 1.4.2 (Audio Control) and 2.2.2 (Pause, Stop, Hide).',
                'default_impact' => 'Unexpected audio or motion overwhelms users and interferes with screen readers.',
                'default_remediation' => 'Do not autoplay media, or provide an immediate pause control.'
            ],
            'coga_g6_paste_blocked' => [
                'clean_title' => 'Pasting is blocked on form input',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices (COGA 4.5)',
                'abilities_affected' => 'Cognition, Mobility, Memory',
                'statutory_phrase' => 'Pasting is disabled on form input, forcing users to manually re-type data.',
                'default_impact' => 'Users relying on password managers or memory aids cannot paste their credentials.',
                'default_remediation' => 'Allow standard clipboard paste functionality across all form fields.'
            ],
            'coga_g6_missing_autocomplete' => [
                'clean_title' => 'Personal data input missing standard autocomplete attribute',
                'conformance' => 'AA',
                'success_criteria' => '1.3.5: Identify Input Purpose',
                'abilities_affected' => 'Cognition, Mobility, Memory',
                'statutory_phrase' => 'Personal data field is missing autocomplete attribute. This fails WCAG 2.2 success criterion 1.3.5 (Identify Input Purpose).',
                'default_impact' => 'Users must manually type repetitive personal data instead of using browser autofill.',
                'default_remediation' => 'Add valid autocomplete attributes (e.g. name, email, street-address, postal-code).'
            ],
            'coga_g7_no_support' => [
                'clean_title' => 'Form page lacks visible help or support contact options',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => 'Accessibility best practices (COGA 4.8)',
                'abilities_affected' => 'Cognition',
                'statutory_phrase' => 'Page containing multi-step forms lacks accessible help or support links.',
                'default_impact' => 'Users who encounter difficulties completing a task have no path to seek assistance.',
                'default_remediation' => 'Provide visible contact, help, or chat support mechanisms.'
            ],
            'coga_g8_no_scale' => [
                'clean_title' => 'Page viewport restricts user zoom and scaling',
                'conformance' => 'AA',
                'success_criteria' => '1.4.4: Resize Text, 1.4.10: Reflow',
                'abilities_affected' => 'Vision, Mobility',
                'statutory_phrase' => 'Viewport prevents zooming (user-scalable=no). This fails WCAG 2.2 success criteria 1.4.4 (Resize Text) and 1.4.10 (Reflow).',
                'default_impact' => 'Low vision users cannot magnify content on mobile devices.',
                'default_remediation' => 'Remove user-scalable=no from the meta viewport tag.'
            ],
            'coga_heuristic_ambiguous_link' => [
                'clean_title' => 'Ambiguous link text used multiple times for different destinations',
                'conformance' => 'A',
                'success_criteria' => '2.4.4: Link Purpose (In Context)',
                'abilities_affected' => 'Cognition, Reading, Vision',
                'statutory_phrase' => 'Repeated non-distinct link names point to different URLs without context. This fails WCAG 2.2 success criterion 2.4.4 (Link Purpose in Context).',
                'default_impact' => 'Users navigating link lists or those with executive function challenges cannot determine link destinations.',
                'default_remediation' => 'Provide unique descriptive link text or add disambiguating aria-label attributes.'
            ],
            'coga_heuristic_complex_form' => [
                'clean_title' => 'Long form lacks fieldset grouping for cognitive clarity',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => '1.3.1: Info and Relationships',
                'abilities_affected' => 'Cognition',
                'statutory_phrase' => 'Form has more than 7 inputs without fieldset grouping, increasing cognitive load.',
                'default_impact' => 'Unstructured forms feel intimidating and difficult to navigate for users with cognitive challenges.',
                'default_remediation' => 'Group related inputs into <fieldset> sections with descriptive <legend> titles.'
            ],
            'cog.complex_wording' => [
                'clean_title' => 'Complex sentence structure detected (exceeding recommended length)',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => '3.1.5: Reading Level',
                'abilities_affected' => 'Cognition, Reading',
                'statutory_phrase' => 'Sentences exceed recommended reading length and complexity. This fails WCAG 2.2 success criterion 3.1.5 (Reading Level).',
                'default_impact' => 'Users with cognitive impairments or English as a second language experience difficulty understanding content.',
                'default_remediation' => 'Break long compound sentences into concise, plain-English statements.'
            ],
            'cog.target_size' => [
                'clean_title' => 'Small interactive click target detected (minimum 24x24px required)',
                'conformance' => 'AA',
                'success_criteria' => '2.5.8: Target Size (Minimum)',
                'abilities_affected' => 'Mobility, Cognition',
                'statutory_phrase' => 'Interactive controls are smaller than 24x24px without adequate spacing. This fails WCAG 2.2 success criterion 2.5.8 (Target Size Minimum).',
                'default_impact' => 'Users with motor impairments or those on touchscreen devices may accidentally trigger adjacent buttons.',
                'default_remediation' => 'Increase the padding or bounding box of touch targets to at least 24x24 pixels.'
            ],
            'cog.jargon' => [
                'clean_title' => 'Unexplained technical jargon or acronyms',
                'conformance' => 'Accessibility best practices',
                'success_criteria' => '3.1.3: Unusual Words',
                'abilities_affected' => 'Cognition, Reading',
                'statutory_phrase' => 'Technical acronyms or uncommon terms are used without definitions.',
                'default_impact' => 'Users with reading difficulties or cognitive disabilities cannot comprehend specialized terminology.',
                'default_remediation' => 'Explain acronyms on first use and provide plain-language explanations.'
            ],
            'flashing-content' => [
                'clean_title' => 'Rapid flashing or blinking content detected',
                'conformance' => 'A',
                'success_criteria' => '2.3.1: Three Flashes or Below Threshold',
                'abilities_affected' => 'Cognition, Vision',
                'statutory_phrase' => 'Content flashes more than three times per second. This fails WCAG 2.2 success criterion 2.3.1 (Three Flashes or Below Threshold).',
                'default_impact' => 'Flashing content can trigger photosensitive epileptic seizures or severe vestibular disorientation.',
                'default_remediation' => 'Remove rapid flashing animations or ensure frequency is strictly below 3 flashes per second.'
            ],
            'autoplay-media' => [
                'clean_title' => 'Audio or video autoplays without user control',
                'conformance' => 'A',
                'success_criteria' => '1.4.2: Audio Control',
                'abilities_affected' => 'Cognition, Hearing, Vision',
                'statutory_phrase' => 'Media plays automatically without a pause or mute mechanism. This fails WCAG 2.2 success criterion 1.4.2 (Audio Control).',
                'default_impact' => 'Autoplaying sound interferes with screen reader speech and overwhelms users with sensory sensitivities.',
                'default_remediation' => 'Do not autoplay audio, or provide an immediate pause control.'
            ],
            'target-size' => [
                'clean_title' => 'Touch target size does not meet minimum requirement',
                'conformance' => 'AA',
                'success_criteria' => '2.5.8: Target Size (Minimum)',
                'abilities_affected' => 'Mobility',
                'statutory_phrase' => 'Interactive targets are smaller than 24x24 pixels without adequate clearance. This fails WCAG 2.2 success criterion 2.5.8 (Target Size Minimum).',
                'default_impact' => 'Small touch targets make it difficult for users with motor impairments or those on mobile devices to tap buttons accurately.',
                'default_remediation' => 'Increase the bounding box or padding of touch targets to at least 24x24 CSS pixels.'
            ],
            'ux-target-touch-size' => [
                'clean_title' => 'Sub-standard touch target size (< 24x24px)',
                'conformance' => 'Best Practice',
                'success_criteria' => '2.5.8: Target Size (Minimum)',
                'abilities_affected' => 'Mobility',
                'statutory_phrase' => 'Interactive controls are smaller than recommended touch target dimensions (< 24x24px).',
                'default_impact' => 'Small touch controls cause accidental mis-taps and user frustration on mobile devices and touchscreens.',
                'default_remediation' => 'Enlarge interactive targets to at least 24x24px (minimum) and preferably 44x44px with adequate spacing.'
            ]
        ];

        return $map;
    }

    /**
     * Resolve comprehensive metadata (conformance level, success criteria citation, abilities affected, clean title, statutory phrase).
     */
    private function resolveIssueMetadata(string $code, string $rawCrit, string $sourceType, string $rawMsg): array {
        $c = strtolower(trim($code));

        $map = self::getCanonicalMap();

        if (isset($map[$c])) {
            return $map[$c];
        }

        // 2. Fallback heuristic resolution based on raw message and criteria
        $cleanRawMsg = $this->sanitizeIssueText($rawMsg);
        $cleanTitle = $this->violationRepo->enrichMessage($cleanRawMsg, $rawCrit, $code);
        $cleanTitle = $this->sanitizeIssueText($cleanTitle);
        $wcag = $this->formatWcagCriterion($rawCrit);

        $abilities = 'Cognition, Vision';
        if (str_contains($c, 'contrast') || str_contains($c, 'color')) $abilities = 'Colour perception, Vision';
        elseif (str_contains($c, 'focus') || str_contains($c, 'keyboard') || str_contains($c, 'target')) $abilities = 'Mobility, Cognition';
        elseif (str_contains($c, 'audio') || str_contains($c, 'video') || str_contains($c, 'caption')) $abilities = 'Hearing';
        elseif (str_contains($c, 'coga') || str_contains($c, 'word') || str_contains($c, 'read')) $abilities = 'Cognition, Reading';

        $conformance = $wcag['level'];
        $critLabel = $wcag['label'];

        return [
            'clean_title' => $cleanTitle,
            'conformance' => $conformance,
            'success_criteria' => $critLabel,
            'abilities_affected' => $abilities,
            'statutory_phrase' => "Some elements do not meet standard requirements. This fails {$critLabel}.",
            'default_impact' => 'This may cause difficulty for users who rely on assistive technologies or keyboard navigation.',
            'default_remediation' => 'Update the page code or template to ensure standard compliance.'
        ];
    }

    /**
     * Build Appendix 1: Detailed Breakdown of Compliance Score Table
     * Matches the standard multi-check scoring table with fractional scores,
     * evaluation engine attribution, exemptions, and manual testing labels.
     */
    private function buildAppendixScoreTable(array $activeFailingCodes, int $totalPagesScanned, array $allRules = [], bool $manualTestingDone = false, bool $isPrivateSector = false): array {
        // Index exemptions by code (accessibility rules only)
        $exemptions = [];
        foreach ($allRules as $rule) {
            $code = strtolower(trim((string)($rule['issue_code'] ?? '')));
            if ($code === '') continue;
            // Exclude non-accessibility rules
            if (preg_match('/^(brand-|brand-value-|seo-|meta-|og-|nlp-|content-|render-blocking|lighthouse-|insights?-|coga-profane)/i', $code)) {
                continue;
            }
            $newStatus = (string)($rule['new_status'] ?? '');
            $scope = (string)($rule['scope'] ?? 'instance');
            $scopeNote = ($scope === 'site') ? '' : ' (' . ucfirst($scope) . ')';

            if ($newStatus === 'third_party') {
                $exemptions[$code] = 'Exempted (Third Party)' . $scopeNote;
            } elseif ($newStatus === 'disproportionate_burden') {
                $exemptions[$code] = ($isPrivateSector ? 'Known Limitation (Planned Fix)' : 'Exempted (Disproportionate Burden)') . $scopeNote;
            } elseif (in_array($newStatus, ['accepted_risk', 'wont_fix'], true)) {
                $exemptions[$code] = 'Exempted (Accepted Risk)' . $scopeNote;
            } elseif ($newStatus === 'user_generated') {
                $exemptions[$code] = 'Exempted (User Generated)' . $scopeNote;
            }
        }

        $methodLabelMap = [
            'Static Engine (axe-core)' => 'Automated Code Audit',
            'Static & Dynamic Engine' => 'Automated Code Audit',
            'Static & Cognitive Scanner' => 'Automated Code & Structure Audit',
            'Static & Heuristic Engine' => 'Automated Structure Audit',
            'Dynamic Heuristics (Puppeteer)' => 'Dynamic Browser Interaction',
            'Dynamic Interaction Heuristics' => 'Dynamic Browser Interaction',
            'Dynamic Heuristics' => 'Dynamic Browser Interaction',
            'Dynamic & Sensory Scanner' => 'Sensory & Contrast Analysis',
            'Dynamic & Sensory Heuristics' => 'Sensory & Contrast Analysis',
            'Dynamic Sensory Heuristics' => 'Sensory & Contrast Analysis',
            'Dynamic Sensory Engine' => 'Sensory & Visual Contrast Analysis',
            'Dynamic Visual Reflow Engine' => 'Responsive Reflow & Layout Analysis',
            'Static & Dynamic Heuristics' => 'Automated & Dynamic Interaction Audit',
            'Cognitive & Sitemap Engine' => 'Site Architecture & Navigation Audit',
            'Cognitive Scanner' => 'Cognitive & Content Structure',
            'Cognitive & Sensory Scanner' => 'Cognitive & Visual Structure',
            'Content & Readability Engine' => 'Readability & Language Analysis',
            'Cognitive & Journey Engine' => 'Dynamic Journey & Cognitive Test',
            'Journey Engine' => 'Interactive User Journey Flow',
            'Will require manual testing' => 'Manual Expert Evaluation'
        ];

        $allChecks = [
            // =================================================================
            // Level A Success Criteria (Automated, Dynamic Heuristic, Sensory, Manual)
            // =================================================================
            [
                'conformance' => 'A',
                'method' => 'Static & Dynamic Engine',
                'code' => 'image-alt',
                'name' => 'Image missing a text alternative (or visual-only CAPTCHA)',
                'crit' => '1.1.1: Non-text Content',
                'abilities' => 'Vision, Cognition'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static Engine (axe-core)',
                'code' => 'video-caption',
                'name' => 'Pre-recorded video missing synchronized captions',
                'crit' => '1.2.2: Captions (Prerecorded)',
                'abilities' => 'Hearing'
            ],
            [
                'conformance' => 'A',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Audio description or media alternative for prerecorded video',
                'crit' => '1.2.3: Audio Description (Prerecorded)',
                'abilities' => 'Vision',
                'is_manual' => true
            ],
            [
                'conformance' => 'A',
                'method' => 'Static & Cognitive Scanner',
                'code' => 'empty-heading',
                'name' => 'Empty headings, broken hierarchies, or unlinked form labels',
                'crit' => '1.3.1: Info and Relationships',
                'abilities' => 'Vision, Cognition'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Heuristics (Puppeteer)',
                'code' => 'focus-order-visual',
                'name' => 'Visual reading order and focus discontinuity',
                'crit' => '1.3.2: Meaningful Sequence',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Instructions do not rely solely on shape, color, or sound',
                'crit' => '1.3.3: Sensory Characteristics',
                'abilities' => 'Vision, Colour perception, Hearing',
                'is_manual' => true
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic & Sensory Scanner',
                'code' => 'color-dependency',
                'name' => 'Status indicators or links rely on colour alone without text/underline',
                'crit' => '1.4.1: Use of Color',
                'abilities' => 'Colour perception, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Heuristics (Puppeteer)',
                'code' => 'autoplay-media',
                'name' => 'Audio or video plays automatically without pause/mute control',
                'crit' => '1.4.2: Audio Control',
                'abilities' => 'Hearing, Cognition'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static & Dynamic Engine',
                'code' => 'coga_g1_semantics',
                'name' => 'Interactive controls are fully keyboard navigable',
                'crit' => '2.1.1: Keyboard',
                'abilities' => 'Mobility, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'keyboard-trap',
                'name' => 'Keyboard focus trap in modal, widget, or scroll container',
                'crit' => '2.1.2: No Keyboard Trap',
                'abilities' => 'Mobility'
            ],
            [
                'conformance' => 'A',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Character key shortcuts can be turned off or remapped',
                'crit' => '2.1.4: Character Key Shortcuts',
                'abilities' => 'Mobility, Speech',
                'is_manual' => true
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'vanishing-content',
                'name' => 'Session timeouts, meta-refresh, or vanishing toast alerts',
                'crit' => '2.2.1: Timing Adjustable',
                'abilities' => 'Cognition, Mobility, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'motion-unstoppable',
                'name' => 'Continuous animation or carousel movement lacks pause control',
                'crit' => '2.2.2: Pause, Stop, Hide',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Sensory Heuristics',
                'code' => 'flashing-content',
                'name' => 'Rapid flashing or blinking content (> 3Hz threshold)',
                'crit' => '2.3.1: Three Flashes or Below Threshold',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static & Heuristic Engine',
                'code' => 'bypass',
                'name' => 'Skip to main content mechanism to bypass repetitive navigation',
                'crit' => '2.4.1: Bypass Blocks',
                'abilities' => 'Mobility, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static Engine (axe-core)',
                'code' => 'document-title',
                'name' => 'Page title is present, unique, and describes the topic',
                'crit' => '2.4.2: Page Titled',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'focus-reset',
                'name' => 'Logical sequential focus navigation without losing context',
                'crit' => '2.4.3: Focus Order',
                'abilities' => 'Cognition, Mobility'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static & Cognitive Scanner',
                'code' => 'coga_heuristic_ambiguous_link',
                'name' => 'Link purpose is clear from context without ambiguous repeated names',
                'crit' => '2.4.4: Link Purpose (In Context)',
                'abilities' => 'Cognition, Reading, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'pointer-gestures',
                'name' => 'Multi-point or path-based pointer gestures have single-pointer alternatives',
                'crit' => '2.5.1: Pointer Gestures',
                'abilities' => 'Mobility'
            ],
            [
                'conformance' => 'A',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Pointer actions can be cancelled or aborted before execution',
                'crit' => '2.5.2: Pointer Cancellation',
                'abilities' => 'Mobility',
                'is_manual' => true
            ],
            [
                'conformance' => 'A',
                'method' => 'Static Engine (axe-core)',
                'code' => 'link-name',
                'name' => 'Visible text matches accessible programmatic name',
                'crit' => '2.5.3: Label in Name',
                'abilities' => 'Speech, Vision, Mobility'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'motion-actuation',
                'name' => 'Functions triggered by device motion provide UI button alternatives',
                'crit' => '2.5.4: Motion Actuation',
                'abilities' => 'Mobility'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static Engine (axe-core)',
                'code' => 'html-has-lang',
                'name' => 'Default human language of the page is declared',
                'crit' => '3.1.1: Language of Page',
                'abilities' => 'Vision, Cognition'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Heuristics',
                'code' => 'on-focus-context-change',
                'name' => 'Receiving keyboard focus does not trigger an unexpected change of context',
                'crit' => '3.2.1: On Focus',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Heuristics',
                'code' => 'on-input-context-change',
                'name' => 'Changing form input values does not trigger unexpected context shifts',
                'crit' => '3.2.2: On Input',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Cognitive Scanner',
                'code' => 'coga_g7_no_support',
                'name' => 'Consistent help channels provided across interactive forms',
                'crit' => '3.2.6: Consistent Help',
                'abilities' => 'Cognition'
            ],
            [
                'conformance' => 'A',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'validation-focus-fail, validation-association-fail',
                'name' => 'Input errors are automatically detected, focused, and described in text',
                'crit' => '3.3.1: Error Identification',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static & Cognitive Scanner',
                'code' => 'label',
                'name' => 'Form inputs provide visible labels or clear instructions',
                'crit' => '3.3.2: Labels or Instructions',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'A',
                'method' => 'Journey Engine',
                'code' => 'journey-redundant-entry',
                'name' => 'Previously entered information in multi-step flows is not re-requested',
                'crit' => '3.3.7: Redundant Entry',
                'abilities' => 'Cognition, Mobility, Memory'
            ],
            [
                'conformance' => 'A',
                'method' => 'Static & Dynamic Heuristics',
                'code' => 'button-name, aria-integrity, ghost-modal, state-mismatch-ghost, state-mismatch-broken',
                'name' => 'Name, role, value, and ARIA state correctly exposed (no Ghost Modals)',
                'crit' => '4.1.2: Name, Role, Value',
                'abilities' => 'Vision, Mobility'
            ],

            // =================================================================
            // Level AA Success Criteria (Automated, Dynamic Heuristic, Sensory, Manual)
            // =================================================================
            [
                'conformance' => 'AA',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Synchronized captions provided for live audio/video streams',
                'crit' => '1.2.4: Captions (Live)',
                'abilities' => 'Hearing',
                'is_manual' => true
            ],
            [
                'conformance' => 'AA',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Audio descriptions provided for all prerecorded video content',
                'crit' => '1.2.5: Audio Description (Prerecorded)',
                'abilities' => 'Vision',
                'is_manual' => true
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Sensory Engine',
                'code' => 'orientation-lock',
                'name' => 'Content view does not restrict display to a single portrait/landscape orientation',
                'crit' => '1.3.4: Orientation',
                'abilities' => 'Mobility, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive Scanner',
                'code' => 'coga_g6_missing_autocomplete',
                'name' => 'Personal data input fields include standard autocomplete attributes',
                'crit' => '1.3.5: Identify Input Purpose',
                'abilities' => 'Cognition, Mobility, Memory'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Static Engine (axe-core)',
                'code' => 'color-contrast',
                'name' => 'Text meets minimum colour contrast ratio of 4.5:1 (3:1 for large text)',
                'crit' => '1.4.3: Contrast (Minimum)',
                'abilities' => 'Colour perception, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive & Sensory Scanner',
                'code' => 'coga_g8_no_scale',
                'name' => 'Text can be resized up to 200% without loss of content or functionality',
                'crit' => '1.4.4: Resize Text',
                'abilities' => 'Vision, Mobility'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Images of text are avoided when technology allows actual web typography',
                'crit' => '1.4.5: Images of Text',
                'abilities' => 'Vision, Reading',
                'is_manual' => true
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive Scanner',
                'code' => 'coga_g8_max_scale',
                'name' => 'Content reflows vertically without two-dimensional horizontal scrolling',
                'crit' => '1.4.10: Reflow',
                'abilities' => 'Vision, Mobility'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Heuristics (Puppeteer)',
                'code' => 'focus-contrast',
                'name' => 'Visual UI components and active focus borders meet 3:1 contrast ratio',
                'crit' => '1.4.11: Non-text Contrast',
                'abilities' => 'Colour perception, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Visual Reflow Engine',
                'code' => 'text-spacing',
                'name' => 'Content reflows without clipping when custom text spacing is applied',
                'crit' => '1.4.12: Text Spacing',
                'abilities' => 'Vision, Reading'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Heuristics (Puppeteer)',
                'code' => 'hover-focus-dismiss',
                'name' => 'Hover/focus popups are dismissible, hoverable, and persistent',
                'crit' => '1.4.13: Content on Hover or Focus',
                'abilities' => 'Vision, Mobility'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive & Sitemap Engine',
                'code' => 'sitemap-search-check',
                'name' => 'More than one way is available to locate pages (search, sitemap, menus)',
                'crit' => '2.4.5: Multiple Ways',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive Scanner',
                'code' => 'coga_g2_heading_skip',
                'name' => 'Headings and form labels clearly describe topic and purpose',
                'crit' => '2.4.6: Headings and Labels',
                'abilities' => 'Cognition, Reading, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Heuristics (Puppeteer)',
                'code' => 'focus-invisible',
                'name' => 'Keyboard focus indicator is clearly visible on active interactive elements',
                'crit' => '2.4.7: Focus Visible',
                'abilities' => 'Cognition, Mobility'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Heuristics (Puppeteer)',
                'code' => 'focus-occlusion',
                'name' => 'Focused element is not obscured by sticky banners or fixed overlays',
                'crit' => '2.4.11: Focus Not Obscured (Minimum)',
                'abilities' => 'Cognition, Mobility, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'pointer-gestures',
                'name' => 'Dragging movements have single-pointer click/tap alternatives',
                'crit' => '2.5.7: Dragging Movements',
                'abilities' => 'Mobility'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic & Sensory Heuristics',
                'code' => 'cog.target_size, target-size, ux-touch-target, pointer-target',
                'name' => 'Interactive click/touch targets meet minimum 24x24px dimensions',
                'crit' => '2.5.8: Target Size (Minimum)',
                'abilities' => 'Mobility, Cognition'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Static Engine (axe-core)',
                'code' => 'html-xml-lang-mismatch',
                'name' => 'Human language of specific passages or phrases is declared',
                'crit' => '3.1.2: Language of Parts',
                'abilities' => 'Vision, Cognition'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive Scanner',
                'code' => 'coga_heuristic_excessive_nav, coga_heuristic_overloaded_menu, coga-overloaded-menu',
                'name' => 'Navigational mechanisms appear in the same relative order across pages',
                'crit' => '3.2.3: Consistent Navigation',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive Scanner',
                'code' => 'coga_heuristic_ambiguous_link',
                'name' => 'Components with the same functionality are identified consistently',
                'crit' => '3.2.4: Consistent Identification',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'validation-association-fail',
                'name' => 'Suggestions are provided when form input validation errors are detected',
                'crit' => '3.3.3: Error Suggestion',
                'abilities' => 'Cognition, Vision'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Will require manual testing',
                'code' => '',
                'name' => 'Legal, financial, or data submissions can be reviewed, confirmed, or reversed',
                'crit' => '3.3.4: Error Prevention (Legal/Financial)',
                'abilities' => 'Cognition, Vision',
                'is_manual' => true
            ],
            [
                'conformance' => 'AA',
                'method' => 'Cognitive & Journey Engine',
                'code' => 'cog.blocked_paste',
                'name' => 'Authentication does not rely on cognitive tests without paste/password manager support',
                'crit' => '3.3.8: Accessible Authentication',
                'abilities' => 'Cognition, Memory, Mobility'
            ],
            [
                'conformance' => 'AA',
                'method' => 'Dynamic Interaction Heuristics',
                'code' => 'silent-update',
                'name' => 'Dynamic status updates are announced to screen readers via ARIA live regions',
                'crit' => '4.1.3: Status Messages',
                'abilities' => 'Vision, Cognition'
            ],

            // =================================================================
            // Level AAA & Cognitive Best Practices
            // =================================================================
            [
                'conformance' => 'Accessibility best practices',
                'method' => 'Cognitive & Sensory Scanner',
                'code' => 'cog.justified_text',
                'name' => 'Visual presentation avoids justified text alignment and walls of text',
                'crit' => '1.4.8: Visual Presentation',
                'abilities' => 'Cognition, Reading'
            ],
            [
                'conformance' => 'Accessibility best practices',
                'method' => 'Content & Readability Engine',
                'code' => 'cog.complex_wording',
                'name' => 'Plain English readability and sentence structure complexity',
                'crit' => '3.1.5: Reading Level',
                'abilities' => 'Cognition, Reading'
            ],
            [
                'conformance' => 'Accessibility best practices',
                'method' => 'Dynamic Heuristics',
                'code' => 'layout-shift',
                'name' => 'Cumulative layout stability during dynamic page rendering',
                'crit' => 'Best Practice',
                'abilities' => 'Cognition, Mobility'
            ],
            [
                'conformance' => 'Accessibility best practices',
                'method' => 'Cognitive Scanner',
                'code' => 'heading-order',
                'name' => 'Logical sequential heading hierarchy without skipped levels',
                'crit' => '1.3.1: Info and Relationships',
                'abilities' => 'Cognition, Vision'
            ]
        ];

        $rows = [];
        foreach ($allChecks as $check) {
            $isManual = !empty($check['is_manual']);
            $codesToCheck = [];
            if (!empty($check['codes']) && is_array($check['codes'])) {
                $codesToCheck = $check['codes'];
            } elseif (!empty($check['code'])) {
                $codesToCheck = array_map('trim', explode(',', (string)$check['code']));
            }

            $maxFailInfo = null;
            $matchedExemption = null;

            foreach ($codesToCheck as $c) {
                $c = strtolower(trim($c));
                if ($c === '') continue;

                if (isset($activeFailingCodes[$c]) && $activeFailingCodes[$c]['instances'] > 0) {
                    if ($maxFailInfo === null || $activeFailingCodes[$c]['instances'] > $maxFailInfo['instances']) {
                        $maxFailInfo = $activeFailingCodes[$c];
                    }
                }

                if (isset($exemptions[$c])) {
                    $matchedExemption = $exemptions[$c];
                }
            }

            if ($isManual && !($maxFailInfo && $maxFailInfo['instances'] > 0) && !$matchedExemption) {
                if ($manualTestingDone) {
                    $status = 'Evaluated';
                    $statusClass = 'status-pass';
                    $scoreFormatted = 'Evaluated (Manual Expert Review)';
                } else {
                    $status = 'Manual';
                    $statusClass = 'status-manual';
                    $scoreFormatted = 'Will require manual testing';
                }
            } elseif ($maxFailInfo && $maxFailInfo['instances'] > 0) {
                $pagesFailed = min($totalPagesScanned, $maxFailInfo['page_count']);
                $passedPages = max(0, $totalPagesScanned - $pagesFailed);
                $scoreVal = round(($passedPages / $totalPagesScanned) * 100, 2);
                $status = 'Fail';
                $statusClass = 'status-fail';
                $scoreFormatted = sprintf("%.2f/100", $scoreVal);
                if ($matchedExemption) {
                    $scoreFormatted .= ' (Partial Exemption)';
                }
            } elseif ($matchedExemption) {
                $status = 'Exempted';
                $statusClass = 'status-exempt';
                $scoreFormatted = $matchedExemption;
            } else {
                $status = 'Pass';
                $statusClass = 'status-pass';
                $scoreFormatted = '100/100';
            }

            $rawMethod = $check['method'] ?? 'Automated';
            $displayMethod = $methodLabelMap[$rawMethod] ?? $rawMethod;

            $rows[] = [
                'conformance' => $check['conformance'],
                'evaluation_method' => $displayMethod,
                'name' => $check['name'],
                'success_criteria' => $check['crit'],
                'abilities_affected' => $check['abilities'],
                'status' => $status,
                'status_class' => $statusClass,
                'score' => $scoreFormatted
            ];
        }

        return $rows;
    }

    /**
     * Helper to format root-relative display paths.
     */
    private function formatUrlPath(string $url, string $baseUrl): string {
        if (empty($url)) return '/';
        if (str_starts_with($url, 'JOURNEY:')) return $url;
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);
        return $path . ($query ? '?' . $query : '');
    }

    /**
     * Map criterion string to human readable label.
     */
    private function formatWcagCriterion(string $criterion): array {
        if (empty($criterion)) {
            return ['id' => '', 'label' => 'Accessibility best practices', 'level' => 'Accessibility best practices'];
        }
        $c = strtolower(trim($criterion));
        
        if (str_contains($c, 'coga-simplify') || str_contains($c, 'coga-readability') || str_contains($c, 'reading')) {
            return ['id' => 'wcag315aaa', 'label' => '3.1.5: Reading Level', 'level' => 'AAA'];
        }
        if (str_contains($c, 'cat.color') || str_contains($c, 'cat.contrast') || str_contains($c, 'contrast')) {
            return ['id' => 'wcag143aa', 'label' => '1.4.3: Contrast (Minimum)', 'level' => 'AA'];
        }
        if (str_contains($c, 'cat.sensory')) {
            return ['id' => 'wcag141a', 'label' => '1.4.1: Use of Color', 'level' => 'A'];
        }
        if (str_contains($c, 'coga')) {
            return ['id' => 'coga', 'label' => 'Accessibility best practices (COGA)', 'level' => 'Accessibility best practices'];
        }

        $first = trim(explode(',', $criterion)[0]);
        $firstLower = strtolower($first);

        $criteriaMap = [
            'wcag111a' => ['label' => '1.1.1: Non-text Content', 'level' => 'A'],
            'wcag121a' => ['label' => '1.2.1: Audio-only and Video-only', 'level' => 'A'],
            'wcag122a' => ['label' => '1.2.2: Captions (Prerecorded)', 'level' => 'A'],
            'wcag131a' => ['label' => '1.3.1: Info and Relationships', 'level' => 'A'],
            'wcag135aa' => ['label' => '1.3.5: Identify Input Purpose', 'level' => 'AA'],
            'wcag141a' => ['label' => '1.4.1: Use of Color', 'level' => 'A'],
            'wcag142a' => ['label' => '1.4.2: Audio Control', 'level' => 'A'],
            'wcag143aa' => ['label' => '1.4.3: Contrast (Minimum)', 'level' => 'AA'],
            'wcag144aa' => ['label' => '1.4.4: Resize Text', 'level' => 'AA'],
            'wcag1410aa' => ['label' => '1.4.10: Reflow', 'level' => 'AA'],
            'wcag1411aa' => ['label' => '1.4.11: Non-text Contrast', 'level' => 'AA'],
            'wcag1412aa' => ['label' => '1.4.12: Text Spacing', 'level' => 'AA'],
            'wcag211a' => ['label' => '2.1.1: Keyboard', 'level' => 'A'],
            'wcag212a' => ['label' => '2.1.2: No Keyboard Trap', 'level' => 'A'],
            'wcag222a' => ['label' => '2.2.2: Pause, Stop, Hide', 'level' => 'A'],
            'wcag231a' => ['label' => '2.3.1: Three Flashes or Below Threshold', 'level' => 'A'],
            'wcag241a' => ['label' => '2.4.1: Bypass Blocks', 'level' => 'A'],
            'wcag242a' => ['label' => '2.4.2: Page Titled', 'level' => 'A'],
            'wcag243a' => ['label' => '2.4.3: Focus Order', 'level' => 'A'],
            'wcag244a' => ['label' => '2.4.4: Link Purpose (In Context)', 'level' => 'A'],
            'wcag247aa' => ['label' => '2.4.7: Focus Visible', 'level' => 'AA'],
            'wcag2411aa' => ['label' => '2.4.11: Focus Not Obscured (Minimum)', 'level' => 'AA'],
            'wcag258aa' => ['label' => '2.5.8: Target Size (Minimum)', 'level' => 'AA'],
            'wcag311a' => ['label' => '3.1.1: Language of Page', 'level' => 'A'],
            'wcag312aa' => ['label' => '3.1.2: Language of Parts', 'level' => 'AA'],
            'wcag313aaa' => ['label' => '3.1.3: Unusual Words', 'level' => 'AAA'],
            'wcag315aaa' => ['label' => '3.1.5: Reading Level', 'level' => 'AAA'],
            'wcag331a' => ['label' => '3.3.1: Error Identification', 'level' => 'A'],
            'wcag332a' => ['label' => '3.3.2: Labels or Instructions', 'level' => 'A'],
            'wcag333aa' => ['label' => '3.3.3: Error Suggestion', 'level' => 'AA'],
            'wcag337a' => ['label' => '3.3.7: Redundant Entry', 'level' => 'A'],
            'wcag338aa' => ['label' => '3.3.8: Accessible Authentication (Minimum)', 'level' => 'AA'],
            'wcag412a' => ['label' => '4.1.2: Name, Role, Value', 'level' => 'A']
        ];

        if (isset($criteriaMap[$firstLower])) {
            return array_merge(['id' => $firstLower], $criteriaMap[$firstLower]);
        }

        // If it's already a formatted string like '1.4.3: Contrast', keep it clean
        if (preg_match('/^[0-9]\.[0-9]\.[0-9]/', $first)) {
            return ['id' => $firstLower, 'label' => $first, 'level' => 'AA'];
        }

        return ['id' => $firstLower, 'label' => 'Accessibility best practices', 'level' => 'Accessibility best practices'];
    }
}
