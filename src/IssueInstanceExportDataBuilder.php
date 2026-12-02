<?php
/**
 * Issue Instance Export Data Builder.
 *
 * Generates an issue-centric dataset containing consolidated common issue guidance
 * paired with a lightweight, non-redundant manifest of every occurrence across a site.
 * Supports CSV, Markdown (developer handoff), and JSON formats.
 *
 * @package Site Audit\Export
 * @author  Site Audit
 */

namespace App;

use PDO;
use Exception;

class IssueInstanceExportDataBuilder {
    private Database $db;
    private PDO $pdo;
    private ReportRepository $reportRepo;
    private ViolationRepository $violationRepo;
    private RemediationService $remediationService;

    public function __construct(Database $db, ?RemediationService $remediationService = null) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
        $this->reportRepo = new ReportRepository($db);
        $this->violationRepo = new ViolationRepository($db);
        $this->remediationService = $remediationService ?: new RemediationService();
    }

    /**
     * Build the consolidated issue and instance dataset.
     *
     * @param int $siteId
     * @param string $code
     * @param string|null $engine
     * @return array
     * @throws Exception
     */
    public function build(int $siteId, string $code, ?string $engine = null): array {
        $site = $this->reportRepo->getSite($siteId);
        if (!$site) {
            throw new Exception("Site not found for ID: {$siteId}");
        }

        $code = trim($code);
        if ($code === '') {
            throw new Exception("Issue code is required");
        }

        $siteUrl = rtrim((string)($site['base_url'] ?? ''), '/');
        $siteName = (string)($site['name'] ?? parse_url($siteUrl, PHP_URL_HOST));
        $targetVersion = (string)($site['target_version'] ?? '2.2');
        $targetLevel = (string)($site['target_level'] ?? 'AA');

        // Determine or fallback engine
        $engine = $engine ?: 'issues';
        $engineLabels = [
            'issues'          => 'Issues',
            'static'          => 'Static accessibility',
            'heuristics'      => 'Heuristic accessibility',
            'insights'        => 'Lighthouse insights',
            'metadata'        => 'Metadata and social insights',
            'content'         => 'Content insights',
            'values'          => 'Brand Values',
            'neurodivergence' => 'Neurodivergent accessibility',
            'coga'            => 'Cognitive accessibility (COGA)',
            'ux'              => 'UX & Usability'
        ];
        $engineLabel = $engineLabels[$engine] ?? ucfirst($engine);

        // Fetch Issue Metadata & Remediation Guidance
        $issueTitle = $this->reportRepo->getIssueTitle($code, $engine);
        $issueDesc = '';
        $issueImpact = '';
        $issueHelp = '';
        $references = [];

        $remData = $this->remediationService->getRemediation($engine, $code);
        if ($remData) {
            if (!empty($remData['title']) && empty($issueTitle)) {
                $issueTitle = $remData['title'];
            }
            if (!empty($remData['description'])) {
                $issueDesc = $remData['description'];
            }
            if (!empty($remData['impact'])) {
                $issueImpact = $remData['impact'];
            }
            if (!empty($remData['remediation'])) {
                $issueHelp = $remData['remediation'];
            }
            if (!empty($remData['references']) && is_array($remData['references'])) {
                $references = $remData['references'];
            }
        }

        $meta = $this->violationRepo->getIssueMeta($code, $siteId);
        $auditScope = ViolationRepository::getAuditScope($code, '', $engine);
        $wcagCriteria = (string)($meta['wcag_criteria'] ?? '');
        $wcagRefs = !empty($wcagCriteria) ? $this->violationRepo->mapIssueToCriteria($wcagCriteria) : [];

        $severity = ucfirst((string)($meta['type'] ?? 'warning'));

        // Query all active instances of this issue for the site
        $sql = "
            SELECT 
                i.id,
                i.page_id,
                i.code,
                i.type as severity,
                i.message,
                i.context,
                i.selector,
                i.wcag_criteria,
                i.source_type,
                i.status,
                i.match_hash,
                i.line_number,
                p.url as page_url,
                p.og_details as page_og_details
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ? AND i.code = ? AND i.status IN ('active', 'needs_review')
            ORDER BY p.url ASC, i.id ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId, $code]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Pre-compute template signature across all instances
        $sigPages = [];
        $instanceSignatures = [];
        foreach ($rows as $row) {
            $parts = explode('|||', (string)($row['context'] ?? ''));
            $snippet = trim($parts[0] ?? '');
            $msg = trim($parts[1] ?? '');
            $metaHtml = '';
            if (!empty($parts[2])) {
                $decoded = json_decode($parts[2], true);
                if (!empty($decoded['html'])) {
                    $metaHtml = trim($decoded['html']);
                }
            }
            $contentSig = $metaHtml ?: $snippet;
            $selector = trim((string)($row['selector'] ?? ''));
            $rowCode = trim((string)($row['code'] ?? $code));
            $rawSig = "{$rowCode}|{$selector}|{$contentSig}|{$msg}";
            $signature = md5(strtolower(preg_replace('/\s+/', ' ', $rawSig)));

            $instanceSignatures[$row['id']] = $signature;
            if (!isset($sigPages[$signature])) {
                $sigPages[$signature] = [];
            }
            $sigPages[$signature][$row['page_id']] = true;
        }

        $templateCount = 0;
        $uniqueCount = 0;
        $pagesMap = [];
        $instances = [];

        foreach ($rows as $row) {
            $pageUrl = (string)($row['page_url'] ?? '');
            $pagesMap[$row['page_id']] = true;

            $parts = explode('|||', (string)($row['context'] ?? ''));
            $cleanSnippet = trim($parts[0] ?? '');

            // Scope classification
            $sig = $instanceSignatures[$row['id']] ?? '';
            $isTemplate = isset($sigPages[$sig]) && count($sigPages[$sig]) >= 2;
            if ($isTemplate) {
                $templateCount++;
                $instanceScope = 'Template';
            } else {
                $uniqueCount++;
                $instanceScope = 'Unique';
            }

            if ($auditScope === 'infrastructure') {
                $instanceScope = 'Site-Wide Infrastructure';
            } elseif ($auditScope === 'asset_pipeline') {
                $instanceScope = 'Global Asset Pipeline';
            }

            // Clean page path and title
            $pagePath = parse_url($pageUrl, PHP_URL_PATH) ?: '/';
            $query = parse_url($pageUrl, PHP_URL_QUERY);
            if ($query) {
                $pagePath .= '?' . $query;
            }

            $pageTitle = '';
            if (!empty($row['page_og_details'])) {
                $og = json_decode((string)$row['page_og_details'], true);
                if (is_array($og)) {
                    if (!empty($og['data']['ogTitle'])) {
                        $pageTitle = trim((string)$og['data']['ogTitle']);
                    } elseif (!empty($og['title'])) {
                        $pageTitle = trim((string)$og['title']);
                    } elseif (!empty($og['og_title'])) {
                        $pageTitle = trim((string)$og['og_title']);
                    }
                }
            }
            if (empty($pageTitle)) {
                $cleanPath = trim($pagePath, '/');
                if (empty($cleanPath) || $cleanPath === 'index.php' || $cleanPath === 'index.html') {
                    $pageTitle = 'Home Page';
                } else {
                    $pageTitle = ucwords(str_replace(['-', '_', '/', '.php', '.html'], ' ', $cleanPath));
                }
            }

            // Direct link to the occurrence page in Site Audit
            $occurrenceUrl = "/site/{$siteId}/{$engine}/" . urlencode($code) . "/{$row['page_id']}/#instance-" . count($instances);

            $instances[] = [
                'id' => (int)$row['id'],
                'page_id' => (int)$row['page_id'],
                'scope' => $instanceScope,
                'page_path' => $pagePath,
                'page_url' => $pageUrl,
                'page_title' => $pageTitle,
                'selector' => (string)($row['selector'] ?? ''),
                'context' => $cleanSnippet,
                'status' => (string)($row['status'] ?? 'active'),
                'line_number' => !empty($row['line_number']) ? (int)$row['line_number'] : null,
                'match_hash' => (string)($row['match_hash'] ?? ''),
                'occurrence_url' => $occurrenceUrl
            ];
        }

        $siteTotalLift = $this->violationRepo->calculateSiteIssueImpact($siteId, $code, $targetVersion, $targetLevel, $engine);

        return [
            'site' => [
                'id' => $siteId,
                'name' => $siteName,
                'base_url' => $siteUrl,
                'target_version' => $targetVersion,
                'target_level' => $targetLevel
            ],
            'issue' => [
                'code' => $code,
                'title' => $issueTitle ?: ($issueDesc ?: $code),
                'engine' => $engine,
                'engine_label' => $engineLabel,
                'severity' => $severity,
                'audit_scope' => $auditScope,
                'wcag_criteria' => $wcagCriteria,
                'wcag_references' => $wcagRefs,
                'impact' => $issueImpact ?: ($issueDesc ?: 'May affect accessibility compliance and user experience.'),
                'solution' => $issueHelp ?: 'Inspect the element and update HTML structure or styling to comply with standards.',
                'references' => $references,
                'estimated_site_score_lift' => $siteTotalLift
            ],
            'summary' => [
                'total_instances' => count($instances),
                'pages_affected' => count($pagesMap),
                'template_instances' => $templateCount,
                'unique_instances' => $uniqueCount,
                'generated_at' => date('Y-m-d H:i:s')
            ],
            'instances' => $instances
        ];
    }

    /**
     * Export as RFC 4180 CSV with UTF-8 BOM.
     * Features a consolidated Issue Summary header block followed by the instance table.
     *
     * @param array $data
     * @return string
     */
    public function toCsv(array $data): string {
        $fp = fopen('php://temp', 'r+');
        fputs($fp, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

        $issue = $data['issue'];
        $summary = $data['summary'];
        $site = $data['site'];

        // SECTION 1: Common Issue Context (Recorded once)
        fputcsv($fp, ['# ISSUE AUDIT SPECIFICATION']);
        fputcsv($fp, ['Site Name', $site['name']]);
        fputcsv($fp, ['Site URL', $site['base_url']]);
        fputcsv($fp, ['Issue Title', $issue['title']]);
        fputcsv($fp, ['Rule Code', $issue['code']]);
        fputcsv($fp, ['Engine', $issue['engine_label']]);
        fputcsv($fp, ['Severity', $issue['severity']]);
        fputcsv($fp, ['WCAG Standard', !empty($issue['wcag_references']) ? 'WCAG ' . implode(', ', $issue['wcag_references']) : ($issue['wcag_criteria'] ?: 'N/A')]);
        fputcsv($fp, ['Audit Scope', ucfirst(str_replace('_', ' ', $issue['audit_scope']))]);
        fputcsv($fp, ['Estimated Site Score Lift', '+' . $issue['estimated_site_score_lift'] . ' pts']);
        fputcsv($fp, ['Total Instances', $summary['total_instances']]);
        fputcsv($fp, ['Pages Affected', $summary['pages_affected']]);
        fputcsv($fp, ['Template Instances', $summary['template_instances']]);
        fputcsv($fp, ['Unique Instances', $summary['unique_instances']]);
        fputcsv($fp, ['Why This Matters (User Impact)', preg_replace('/\s+/', ' ', $issue['impact'])]);
        fputcsv($fp, ['Recommended Solution', preg_replace('/\s+/', ' ', $issue['solution'])]);

        if (!empty($issue['references'])) {
            $refUrls = array_map(fn($r) => ($r['title'] ?? '') . ': ' . ($r['url'] ?? ''), $issue['references']);
            fputcsv($fp, ['Helpful References', implode(' | ', $refUrls)]);
        }

        // Blank separator row
        fputcsv($fp, []);

        // SECTION 2: Instance Manifest Table
        fputcsv($fp, [
            'Instance ID',
            'Scope',
            'Page Path',
            'Page Title',
            'CSS Selector',
            'HTML / Context Snippet',
            'Status',
            'Full Page URL',
            'Direct Occurrence Link'
        ]);

        foreach ($data['instances'] as $item) {
            fputcsv($fp, [
                $item['id'],
                $item['scope'],
                $item['page_path'],
                $item['page_title'],
                $item['selector'],
                $item['context'],
                ucfirst($item['status']),
                $item['page_url'],
                $item['occurrence_url']
            ]);
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv;
    }

    /**
     * Export as Markdown Developer Handoff Document.
     * Perfect for GitHub issues, Jira tickets, and developer task checklists.
     *
     * @param array $data
     * @return string
     */
    public function toMarkdown(array $data): string {
        $issue = $data['issue'];
        $summary = $data['summary'];
        $site = $data['site'];

        $wcagStr = !empty($issue['wcag_references']) 
            ? 'WCAG ' . implode(', ', $issue['wcag_references']) 
            : ($issue['wcag_criteria'] ?: 'N/A');

        $md = [];
        $md[] = "# Issue Remediation: " . $issue['title'];
        $md[] = "";
        $md[] = "> **Site:** {$site['name']} ({$site['base_url']})  ";
        $md[] = "> **Rule Code:** `{$issue['code']}` | **Engine:** {$issue['engine_label']} | **Severity:** {$issue['severity']} | **Criteria:** {$wcagStr}  ";
        $md[] = "> **Instances:** {$summary['total_instances']} across {$summary['pages_affected']} page(s) ({$summary['template_instances']} Template, {$summary['unique_instances']} Unique) | **Potential Site Lift:** +{$issue['estimated_site_score_lift']} pts";
        $md[] = "";
        $md[] = "## Why This Matters (User Impact)";
        $md[] = $issue['impact'];
        $md[] = "";
        $md[] = "## Recommended Solution";
        $md[] = $issue['solution'];
        $md[] = "";

        if (!empty($issue['references'])) {
            $md[] = "## Helpful Resources";
            foreach ($issue['references'] as $ref) {
                $refTitle = $ref['title'] ?? $ref['url'];
                $md[] = "- [{$refTitle}]({$ref['url']})";
            }
            $md[] = "";
        }

        $md[] = "## Occurrence Manifest ({$summary['total_instances']} instances)";
        $md[] = "";
        $md[] = "| Status | Scope | Page Path | CSS Selector | HTML Snippet |";
        $md[] = "| :---: | :---: | :--- | :--- | :--- |";

        foreach ($data['instances'] as $item) {
            $scopeBadge = $item['scope'] === 'Template' ? '**Template**' : 'Unique';
            $safeSnippet = htmlspecialchars(mb_strimwidth($item['context'], 0, 90, '...'), ENT_QUOTES, 'UTF-8');
            $safeSelector = htmlspecialchars($item['selector'] ?: 'N/A', ENT_QUOTES, 'UTF-8');
            $md[] = sprintf(
                "| [ ] | %s | [%s](%s) | `%s` | `%s` |",
                $scopeBadge,
                $item['page_path'],
                $item['page_url'],
                $safeSelector,
                $safeSnippet
            );
        }

        $md[] = "";
        $md[] = "---";
        $md[] = "*Export generated by Site Audit on " . $summary['generated_at'] . "*";

        return implode("\n", $md);
    }

    /**
     * Export as structured JSON.
     *
     * @param array $data
     * @return string
     */
    public function toJson(array $data): string {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

