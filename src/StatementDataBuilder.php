<?php
/**
 * @file StatementDataBuilder.php
 * @description Aggregates and normalizes statutory accessibility statement data according to the GOV.UK model specification.
 * Decouples data retrieval and legal exemption taxonomy from the presentation templates.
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

    public function __construct(Database $db, ?RemediationService $remediationService = null) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
        $this->reportRepo = new ReportRepository($db);
        $this->remediationService = $remediationService ?: new RemediationService();
        $this->violationRepo = new ViolationRepository($db);
    }

    /**
     * Build the complete normalized data array for an EAA / PSBAR conforming Accessibility Statement.
     * 
     * @param int $siteId
     * @return array Associative data array ready for TemplateRenderer and WordRenderer
     */
    public function build(int $siteId): array {
        $site = $this->reportRepo->getSite($siteId);
        if (!$site) {
            throw new \InvalidArgumentException("Site not found for ID: {$siteId}");
        }

        $siteUrl = rtrim((string)($site['base_url'] ?? ''), '/');
        $siteHost = parse_url($siteUrl, PHP_URL_HOST) ?: 'example.com';
        $siteName = (string)($site['name'] ?? $siteHost);
        $orgName = !empty($site['org_name']) ? (string)$site['org_name'] : $siteName;
        $targetVersion = (string)($site['target_version'] ?? '2.2');
        $targetLevel = (string)($site['target_level'] ?? 'AA');

        // Contact & Timelines
        $contactEmail = !empty($site['statement_contact_email']) ? (string)$site['statement_contact_email'] : "accessibility@{$siteHost}";
        $contactPhone = !empty($site['statement_contact_phone']) ? (string)$site['statement_contact_phone'] : '';
        $responseDays = !empty($site['statement_response_days']) ? (string)$site['statement_response_days'] : '14';
        $feedbackContact = !empty($site['statement_feedback_contact']) ? (string)$site['statement_feedback_contact'] : $contactEmail;
        $fixDate = !empty($site['statement_fix_date']) ? (string)$site['statement_fix_date'] : date('j F Y', strtotime('+6 months'));

        // Dates
        $datePrepared = date('j F Y');
        $dateReviewed = date('j F Y');
        $dateTested = !empty($site['last_scan_date']) ? date('j F Y', strtotime((string)$site['last_scan_date'])) : date('j F Y');

        // Total scanned pages count
        $stmtPages = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
        $stmtPages->execute([$siteId]);
        $totalPagesScanned = (int)$stmtPages->fetchColumn();

        // ---------------------------------------------------------------------
        // 1. Fetch Active Accessibility Issues (Strictly Accessibility Engines)
        // ---------------------------------------------------------------------
        // Only include static WCAG, visual/sensory heuristics, user journeys, COGA, neurodivergent.
        // Exclude content NLP, metadata/SEO, and brand values.
        $issuesSql = "
            SELECT 
                i.code, 
                i.message, 
                i.wcag_criteria as criterion, 
                i.source_type,
                COUNT(*) as total_instances, 
                COUNT(DISTINCT p.url) as page_count,
                GROUP_CONCAT(DISTINCT p.url) as url_list
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? 
              AND i.status IN ('active', 'needs_review')
              AND (
                  i.source_type IN ('static', 'heuristic', 'journey', 'coga', 'neurodivergence') 
                  OR p.url LIKE 'JOURNEY:%'
                  OR (i.source_type IS NULL AND i.code NOT LIKE 'nlp-%' AND i.code NOT LIKE 'brand-%' AND i.code NOT LIKE 'og-%')
              )
              AND i.source_type NOT IN ('content', 'values', 'metadata', 'insight', 'lighthouse')
            GROUP BY i.code, i.message 
            ORDER BY total_instances DESC
        ";
        $issuesStmt = $this->pdo->prepare($issuesSql);
        $issuesStmt->execute([$siteId]);
        $activeRows = $issuesStmt->fetchAll(PDO::FETCH_ASSOC);

        $nonComplianceItems = [];
        $activeFailingCriteria = []; // Map of criterion_id => instance count

        foreach ($activeRows as $row) {
            $code = (string)$row['code'];
            $rawMsg = (string)$row['message'];
            $rawCrit = (string)($row['criterion'] ?? '');
            $sourceType = (string)($row['source_type'] ?? 'static');

            $remData = $this->remediationService->getRemediation($sourceType, $code);
            $enrichedTitle = $this->violationRepo->enrichMessage($rawMsg, $rawCrit, $code);

            // Clean, non-technical plain English impact
            $plainImpact = !empty($remData['impact']) 
                ? (string)$remData['impact'] 
                : 'This may cause difficulty for users who rely on assistive technologies or keyboard navigation.';
            
            // Non-technical remediation guidance
            $plainRemediation = !empty($remData['remediation'])
                ? (string)$remData['remediation']
                : 'Update the page code or template to ensure standard compliance.';

            $urls = !empty($row['url_list']) ? explode(',', (string)$row['url_list']) : [];
            $sampleUrls = array_slice($urls, 0, 3);
            $sampleUrlsFormatted = array_map(function($u) use ($siteUrl) {
                return [
                    'url' => $u,
                    'display_path' => $this->formatUrlPath($u, $siteUrl)
                ];
            }, $sampleUrls);

            $formattedCriterion = $this->formatWcagCriterion($rawCrit);

            $nonComplianceItems[] = [
                'code' => $code,
                'title' => $enrichedTitle,
                'criterion' => $formattedCriterion['label'],
                'criterion_id' => $formattedCriterion['id'],
                'level' => $formattedCriterion['level'],
                'user_impact' => $plainImpact,
                'remediation' => $plainRemediation,
                'total_instances' => (int)$row['total_instances'],
                'page_count' => (int)$row['page_count'],
                'sample_urls' => $sampleUrlsFormatted,
                'fix_date' => $fixDate
            ];

            // Record criteria failure
            if (!empty($rawCrit)) {
                $cIds = explode(',', $rawCrit);
                foreach ($cIds as $cId) {
                    $cId = trim($cId);
                    if ($cId !== '') {
                        $activeFailingCriteria[$cId] = ($activeFailingCriteria[$cId] ?? 0) + (int)$row['total_instances'];
                    }
                }
            }
        }

        // ---------------------------------------------------------------------
        // 2. Fetch Remediation Rules & Statutory Exceptions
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

        $disproportionateBurdenItems = [];
        $thirdPartyItems = [];
        $userGeneratedItems = [];

        foreach ($allRules as $rule) {
            $newStatus = (string)($rule['new_status'] ?? '');
            $code = (string)($rule['issue_code'] ?? 'General Barrier');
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

            $item = [
                'code' => $code,
                'title' => $this->reportRepo->getIssueMessage($code),
                'justification' => $justification,
                'scope' => $scopeLabel,
                'url' => $pageUrl,
                'display_url' => $displayUrl,
                'created_at' => !empty($rule['created_at']) ? date('j F Y', strtotime((string)$rule['created_at'])) : $datePrepared
            ];

            if (in_array($newStatus, ['wont_fix', 'disproportionate_burden', 'accepted_risk'], true)) {
                $disproportionateBurdenItems[] = $item;
            } elseif ($newStatus === 'third_party') {
                $thirdPartyItems[] = $item;
            } elseif ($newStatus === 'user_generated') {
                $userGeneratedItems[] = $item;
            }
        }

        // ---------------------------------------------------------------------
        // 3. Determine Statutory Compliance Status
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

        // ---------------------------------------------------------------------
        // 4. Build WCAG Appendix Checklist Table
        // ---------------------------------------------------------------------
        $wcagDefinitions = $this->reportRepo->getWcagDefinitions();
        $appendixRows = [];

        foreach ($wcagDefinitions as $def) {
            $wcagId = (string)($def['id'] ?? '');
            $wcagNum = (string)($def['num'] ?? $wcagId);
            $wcagName = (string)($def['name'] ?? $wcagId);
            $wcagLevel = (string)($def['level'] ?? 'A');
            $wcagDesc = (string)($def['desc'] ?? '');

            $failCount = $activeFailingCriteria[$wcagId] ?? 0;

            if ($failCount > 0) {
                $status = 'Fail';
                $statusClass = 'status-fail';
                $notes = "{$failCount} instance(s) detected across scanned pages.";
            } else {
                $status = 'Pass';
                $statusClass = 'status-pass';
                $notes = 'No automated failures detected during evaluation.';
            }

            $appendixRows[] = [
                'id' => $wcagNum,
                'criterion_id' => $wcagId,
                'name' => $wcagName,
                'level' => $wcagLevel,
                'desc' => $wcagDesc,
                'status' => $status,
                'status_class' => $statusClass,
                'issue_count' => $failCount,
                'notes' => $notes
            ];
        }

        return [
            // Site & Organization
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'org_name' => $orgName,
            'target_version' => $targetVersion,
            'target_level' => $targetLevel,
            'standard_name' => "WCAG {$targetVersion} Level {$targetLevel}",
            'total_pages_scanned' => $totalPagesScanned,

            // Contacts & Timelines
            'contact_email' => $contactEmail,
            'contact_phone' => $contactPhone,
            'response_days' => $responseDays,
            'feedback_details' => $feedbackContact,
            'fix_date' => $fixDate,
            'has_phone' => !empty($contactPhone),

            // Dates
            'date_prepared' => $datePrepared,
            'date_reviewed' => $dateReviewed,
            'date_tested' => $dateTested,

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

            // Appendix
            'has_appendix' => count($appendixRows) > 0,
            'appendix_rows' => $appendixRows
        ];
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
            return ['id' => '', 'label' => 'General Accessibility', 'level' => 'A'];
        }
        $first = trim(explode(',', $criterion)[0]);
        
        $criteriaMap = [
            'wcag111a' => ['label' => 'WCAG 1.1.1 Non-text Content', 'level' => 'A'],
            'wcag131a' => ['label' => 'WCAG 1.3.1 Info and Relationships', 'level' => 'A'],
            'wcag143aa' => ['label' => 'WCAG 1.4.3 Contrast (Minimum)', 'level' => 'AA'],
            'wcag1410aa' => ['label' => 'WCAG 1.4.10 Reflow', 'level' => 'AA'],
            'wcag1411aa' => ['label' => 'WCAG 1.4.11 Non-text Contrast', 'level' => 'AA'],
            'wcag211a' => ['label' => 'WCAG 2.1.1 Keyboard', 'level' => 'A'],
            'wcag212a' => ['label' => 'WCAG 2.1.2 No Keyboard Trap', 'level' => 'A'],
            'wcag243a' => ['label' => 'WCAG 2.4.3 Focus Order', 'level' => 'A'],
            'wcag244a' => ['label' => 'WCAG 2.4.4 Link Purpose (In Context)', 'level' => 'A'],
            'wcag247aa' => ['label' => 'WCAG 2.4.7 Focus Visible', 'level' => 'AA'],
            'wcag258aa' => ['label' => 'WCAG 2.5.8 Target Size (Minimum)', 'level' => 'AA'],
            'wcag311a' => ['label' => 'WCAG 3.1.1 Language of Page', 'level' => 'A'],
            'wcag312aa' => ['label' => 'WCAG 3.1.2 Language of Parts', 'level' => 'AA'],
            'wcag412a' => ['label' => 'WCAG 4.1.2 Name, Role, Value', 'level' => 'A']
        ];

        if (isset($criteriaMap[$first])) {
            return array_merge(['id' => $first], $criteriaMap[$first]);
        }

        return ['id' => $first, 'label' => strtoupper($first), 'level' => 'AA'];
    }
}
