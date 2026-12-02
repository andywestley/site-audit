<?php
/**
 * @file DeveloperBacklogDataBuilder.php
 * @description Generates structured, developer-focused remediation backlog data for CSV, JSON, and issue trackers (Jira/Linear).
 * 
 * @package Site Audit\Export
 * @author  Site Audit
 */

namespace App;

use PDO;

class DeveloperBacklogDataBuilder {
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
     * Build the developer backlog dataset for a given site.
     * 
     * @param int $siteId
     * @param array $filters Optional filters (e.g. ['status' => 'active', 'engine' => 'static'])
     * @return array Array of normalized issue records
     */
    public function build(int $siteId, array $filters = []): array {
        $site = $this->reportRepo->getSite($siteId);
        if (!$site) {
            throw new \InvalidArgumentException("Site not found for ID: {$siteId}");
        }

        $siteUrl = rtrim((string)($site['base_url'] ?? ''), '/');
        $siteName = (string)($site['name'] ?? parse_url($siteUrl, PHP_URL_HOST));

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
                p.url as page_url,
                p.og_details as page_og_details
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ?
        ";

        $params = [$siteId];

        if (!empty($filters['status'])) {
            $sql .= " AND i.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['engine'])) {
            $sql .= " AND i.source_type = ?";
            $params[] = $filters['engine'];
        }

        $sql .= " ORDER BY i.type ASC, p.url ASC, i.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $code = (string)($row['code'] ?? '');
            $sourceType = (string)($row['source_type'] ?? 'static');
            $rawCrit = (string)($row['wcag_criteria'] ?? '');
            $rawMsg = (string)($row['message'] ?? '');
            $pageUrl = (string)($row['page_url'] ?? '');
            $selector = (string)($row['selector'] ?? '');
            $context = (string)($row['context'] ?? '');

            $remData = $this->remediationService->getRemediation($sourceType, $code);
            $enrichedTitle = $this->violationRepo->enrichMessage($rawMsg, $rawCrit, $code);

            $impact = !empty($remData['impact']) 
                ? (string)$remData['impact'] 
                : 'May degrade user experience or violate compliance standards.';
            
            $solution = !empty($remData['remediation'])
                ? (string)$remData['remediation']
                : 'Inspect element structure and adjust markup/styling to meet standard.';

            $pagePath = parse_url($pageUrl, PHP_URL_PATH) ?: '/';
            $query = parse_url($pageUrl, PHP_URL_QUERY);
            if ($query) {
                $pagePath .= '?' . $query;
            }

            // Generate ready-to-paste AI Prompt for IDE / Cursor / Copilot
            $aiPrompt = sprintf(
                "Fix accessibility issue in %s: %s (Criterion: %s, Code: %s). Selector: `%s`. Context snippet: `%s`. Solution: %s",
                $pagePath,
                $enrichedTitle,
                $rawCrit ?: 'N/A',
                $code,
                $selector,
                mb_substr($context, 0, 120),
                $solution
            );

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
                $rawPath = parse_url($pageUrl, PHP_URL_PATH) ?: '/';
                $cleanPath = trim($rawPath, '/');
                if (empty($cleanPath) || $cleanPath === 'index.php' || $cleanPath === 'index.html') {
                    $pageTitle = 'Home Page';
                } else {
                    $pageTitle = ucwords(str_replace(['-', '_', '/', '.php', '.html'], ' ', $cleanPath));
                }
            }

            $items[] = [
                'id' => (int)$row['id'],
                'site_name' => $siteName,
                'page_url' => $pageUrl,
                'page_path' => $pagePath,
                'page_title' => $pageTitle,
                'engine' => $sourceType,
                'code' => $code,
                'severity' => ucfirst((string)$row['severity']),
                'wcag_criteria' => $rawCrit,
                'title' => $enrichedTitle,
                'message' => $rawMsg,
                'selector' => $selector,
                'context' => $context,
                'match_hash' => (string)($row['match_hash'] ?? ''),
                'status' => (string)($row['status'] ?? 'active'),
                'impact' => $impact,
                'remediation' => $solution,
                'ai_prompt' => $aiPrompt
            ];
        }

        return [
            'site_id' => $siteId,
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'generated_at' => date('Y-m-d H:i:s'),
            'total_items' => count($items),
            'items' => $items
        ];
    }

    /**
     * Convert backlog items to RFC 4180 CSV with UTF-8 BOM for Excel compatibility.
     * 
     * @param array $backlogResult Output from build()
     * @return string CSV text
     */
    public function toCsv(array $backlogResult): string {
        $fp = fopen('php://temp', 'r+');
        
        // Write UTF-8 BOM for Microsoft Excel
        fputs($fp, "\xEF\xBB\xBF");

        // Header row
        fputcsv($fp, [
            'ID',
            'Severity',
            'Engine',
            'WCAG Criteria',
            'Issue Code',
            'Title',
            'Page Path',
            'Page URL',
            'CSS Selector',
            'DOM Context',
            'Status',
            'User Impact',
            'Remediation Guidance',
            'Match Hash',
            'AI Fix Prompt'
        ]);

        foreach ($backlogResult['items'] as $item) {
            fputcsv($fp, [
                $item['id'],
                $item['severity'],
                $item['engine'],
                $item['wcag_criteria'],
                $item['code'],
                $item['title'],
                $item['page_path'],
                $item['page_url'],
                $item['selector'],
                $item['context'],
                $item['status'],
                $item['impact'],
                $item['remediation'],
                $item['match_hash'],
                $item['ai_prompt']
            ]);
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv;
    }

    /**
     * Convert backlog items to JSON.
     * 
     * @param array $backlogResult Output from build()
     * @return string JSON string
     */
    public function toJson(array $backlogResult): string {
        return json_encode($backlogResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
