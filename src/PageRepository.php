<?php
/**
 * @file PageRepository.php
 * @description Manages database operations for individual pages and user journeys.
 * Part of the modular 3-layer architecture: Repositories (Data) -> Controllers (Logic) -> Views (UI).
 * @package Site Audit\Repositories
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

use PDO;

/**
 * Page and Journey Repository
 */
class PageRepository {
    /** @var Database The database wrapper. */
    private $db;
    /** @var \PDO The database connection. */
    private $pdo;
    /** @var ScoringService The scoring logic service. */
    private $scoringService;

    /**
     * PageRepository constructor.
     * 
     * @param Database $db
     */
    public function __construct(Database $db) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
        // Ideally dependency injection here, but for simplicity we instantitate or use Facade later.
        // For getJourneyRunStats, we need calculateScore. 
        // We can duplicate the scoring call or inject ScoringService.
        // Let's inject ScoringService in ReportRepository (Facade) but here we might need a lightweight instance or pass it in.
        $this->scoringService = new ScoringService();
    }

    public function getPageSiteId(int $pageId): ?int {
        $stmt = $this->pdo->prepare("SELECT site_id FROM pages WHERE id = ?");
        $stmt->execute([$pageId]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int)$val : null;
    }

    public function getPageWithSite(int $pageId): ?array {
        $stmt = $this->pdo->prepare("SELECT p.*, s.name as site_name FROM pages p JOIN sites s ON p.site_id = s.id WHERE p.id = ?");
        $stmt->execute([$pageId]);
        $val = $stmt->fetch(PDO::FETCH_ASSOC);
        return $val ?: null;
    }

    public function queuePageScan(int $pageId, int $forcePassive = 0, int $priority = 10): void {
        $stmt = $this->pdo->prepare("UPDATE pages SET status = 'queued', force_passive = ?, priority = ? WHERE id = ?");
        $stmt->execute([$forcePassive, $priority, $pageId]);
    }

    /**
     * Batch queue multiple pages for re-scanning.
     *
     * @param array $pageIds Array of page IDs
     * @param int $forcePassive
     * @param int $priority
     * @return int Number of pages updated
     */
    public function queuePages(array $pageIds, int $forcePassive = 0, int $priority = 10): int {
        if (empty($pageIds)) return 0;
        $pageIds = array_values(array_filter(array_map('intval', $pageIds), fn($id) => $id > 0));
        if (empty($pageIds)) return 0;

        $placeholders = str_repeat('?,', count($pageIds) - 1) . '?';
        $stmt = $this->pdo->prepare("UPDATE pages SET status = 'queued', force_passive = ?, priority = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$forcePassive, $priority], $pageIds));
        return $stmt->rowCount();
    }



    public function createJourneyPage(int $siteId, string $pseudoUrl, int $priority = 10): void {
        $stmt = $this->pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, 'queued', ?)");
        $stmt->execute([$siteId, $pseudoUrl, $priority]);
    }

    public function deletePagesByUrls(int $siteId, array $urls): void {
        if (empty($urls)) return;
        $chunks = array_chunk($urls, 100);
        foreach ($chunks as $chunk) {
            $placeholders = str_repeat('?,', count($chunk) - 1) . '?';
            $stmt = $this->pdo->prepare("DELETE FROM pages WHERE site_id = ? AND url IN ($placeholders)");
            $stmt->execute(array_merge([$siteId], $chunk));
        }
    }

    public function insertNewPage(int $siteId, string $url, string $status): void {
        $insertCmd = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $stmt = $this->pdo->prepare("$insertCmd INTO pages (site_id, url, status) VALUES (?, ?, ?)");
        $stmt->execute([$siteId, $url, $status]);
        if ($status === 'excluded') {
            $stmtUpd = $this->pdo->prepare("UPDATE pages SET status = 'excluded' WHERE site_id = ? AND url = ? AND status IN ('new', 'queued')");
            $stmtUpd->execute([$siteId, $url]);
        } elseif ($status === 'new') {
            $stmtUpd = $this->pdo->prepare("UPDATE pages SET status = 'new' WHERE site_id = ? AND url = ? AND status = 'excluded'");
            $stmtUpd->execute([$siteId, $url]);
        }
    }

    /**
     * Manually add one or more pages to a site's catalog and optionally queue them immediately.
     *
     * @param int $siteId
     * @param array $rawUrls Array of URLs or relative paths (e.g. ['/about', 'https://example.com/contact'])
     * @param bool $queueImmediately Whether to set status = 'queued' immediately
     * @param int $priority Queue priority (default 10 for high priority manual scans)
     * @return array Result summary with counts and details.
     */
    public function addManualPages(int $siteId, array $rawUrls, bool $queueImmediately = true, int $priority = 10): array {
        $stmt = $this->pdo->prepare("SELECT id, base_url, excluded_extensions FROM sites WHERE id = ?");
        $stmt->execute([$siteId]);
        $site = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$site) {
            return [
                'success' => false,
                'error' => 'Site not found',
                'added' => 0,
                'updated' => 0,
                'total' => 0,
                'invalid' => [],
                'pages' => []
            ];
        }

        $baseUrl = $site['base_url'];
        $parsedBase = parse_url($baseUrl);
        $baseScheme = $parsedBase['scheme'] ?? 'https';
        $baseHost = strtolower($parsedBase['host'] ?? '');
        $basePort = isset($parsedBase['port']) ? ':' . $parsedBase['port'] : '';
        $siteOrigin = "$baseScheme://$baseHost$basePort";

        $sitemapParser = new SitemapParser($this->db, $site['excluded_extensions'] ?? null);

        $validUrls = [];
        $invalid = [];

        foreach ($rawUrls as $raw) {
            $raw = trim($raw, " \t\n\r\0\x0B\"'");
            if ($raw === '') continue;

            // Remove hash fragment
            $raw = preg_replace('/#.*$/', '', $raw);
            $raw = trim($raw);
            if ($raw === '') continue;

            $normalizedUrl = null;

            if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
                $parsed = parse_url($raw);
                if (!isset($parsed['host'])) {
                    $invalid[] = ['url' => $raw, 'reason' => 'Invalid URL structure'];
                    continue;
                }
                $host = strtolower($parsed['host']);
                $cleanBaseHost = preg_replace('/^www\./', '', $baseHost);
                $cleanHost = preg_replace('/^www\./', '', $host);

                if ($cleanHost !== $cleanBaseHost && !str_ends_with($host, '.' . $cleanBaseHost)) {
                    $invalid[] = ['url' => $raw, 'reason' => "URL domain ($host) does not match site base domain ($baseHost)"];
                    continue;
                }

                $scheme = $parsed['scheme'] ?? $baseScheme;
                $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
                $path = $parsed['path'] ?? '/';
                $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
                $normalizedUrl = "$scheme://{$parsed['host']}$port$path$query";
            } else {
                // Relative path
                $path = str_starts_with($raw, '/') ? $raw : '/' . $raw;
                $normalizedUrl = $siteOrigin . $path;
            }

            if (!filter_var($normalizedUrl, FILTER_VALIDATE_URL)) {
                $invalid[] = ['url' => $raw, 'reason' => 'URL failed validation filter'];
                continue;
            }

            if ($sitemapParser->isExcluded($normalizedUrl)) {
                $invalid[] = ['url' => $raw, 'reason' => 'URL has an excluded file extension'];
                continue;
            }

            $validUrls[$normalizedUrl] = true;
        }

        $addedCount = 0;
        $updatedCount = 0;
        $processedPages = [];

        $statusToSet = $queueImmediately ? 'queued' : 'new';

        foreach (array_keys($validUrls) as $url) {
            // Check if page already exists
            $stmtCheck = $this->pdo->prepare("SELECT id, status, priority FROM pages WHERE site_id = ? AND url = ?");
            $stmtCheck->execute([$siteId, $url]);
            $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $pageId = (int)$existing['id'];
                if ($queueImmediately) {
                    $stmtUpd = $this->pdo->prepare("UPDATE pages SET status = 'queued', priority = ?, last_checked = NULL, worker_id = NULL WHERE id = ?");
                    $stmtUpd->execute([$priority, $pageId]);
                }
                $updatedCount++;
                $processedPages[] = [
                    'id' => $pageId,
                    'url' => $url,
                    'action' => 'updated',
                    'status' => $queueImmediately ? 'queued' : $existing['status']
                ];
            } else {
                $stmtIns = $this->pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, ?, ?)");
                $stmtIns->execute([$siteId, $url, $statusToSet, $priority]);
                $pageId = (int)$this->pdo->lastInsertId();
                $addedCount++;
                $processedPages[] = [
                    'id' => $pageId,
                    'url' => $url,
                    'action' => 'added',
                    'status' => $statusToSet
                ];
            }
        }

        return [
            'success' => true,
            'added' => $addedCount,
            'updated' => $updatedCount,
            'total' => $addedCount + $updatedCount,
            'invalid' => $invalid,
            'pages' => $processedPages
        ];
    }

    public function queueAllSitePages(int $siteId): int {
        $stmt = $this->pdo->prepare("UPDATE pages SET status = 'queued', priority = 0 WHERE site_id = ? AND status != 'excluded'");
        $stmt->execute([$siteId]);
        return $stmt->rowCount();
    }

    public function getPageIdByUrl(int $siteId, string $url): ?int {
        $stmt = $this->pdo->prepare("SELECT id FROM pages WHERE url = ? AND site_id = ?");
        $stmt->execute([$url, $siteId]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int)$val : null;
    }

    public function getExistingNonJourneyUrls(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT url FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getExistingNonJourneyPages(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT url, status FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function restorePagesToNew(int $siteId, array $urls): int {
        if (empty($urls)) return 0;
        $placeholders = implode(',', array_fill(0, count($urls), '?'));
        $sql = "UPDATE pages SET status = 'new' WHERE site_id = ? AND url IN ($placeholders) AND status = 'excluded'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$siteId], $urls));
        return $stmt->rowCount();
    }

    public function excludePagesByUrls(int $siteId, array $urls): int {
        if (empty($urls)) return 0;
        $placeholders = implode(',', array_fill(0, count($urls), '?'));
        $sql = "UPDATE pages SET status = 'excluded' WHERE site_id = ? AND url IN ($placeholders)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$siteId], $urls));
        return $stmt->rowCount();
    }

    public function removePagesFromQueue(array $ids): int {
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE pages SET status = 'excluded' WHERE id IN ($placeholders) AND status IN ('queued', 'new')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public function prioritizePagesInQueue(array $ids): int {
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE pages SET priority = 10 WHERE id IN ($placeholders) AND status IN ('queued', 'new')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public function queuePagesBulk(array $ids): int {
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE pages SET status = 'queued' WHERE id IN ($placeholders)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public function deletePagesBulk(array $ids): int {
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "DELETE FROM pages WHERE id IN ($placeholders)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public function getAllPageMappings(): array {
        $stmt = $this->pdo->query("SELECT id, site_id FROM pages");
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function getPageIdsBySite(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT id FROM pages WHERE site_id = ?");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDiscoveredPageIds(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT id FROM pages WHERE site_id = ? AND status = 'discovered'");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getPageExists(int $pageId): bool {
        $stmt = $this->pdo->prepare("SELECT id FROM pages WHERE id = ?");
        $stmt->execute([$pageId]);
        return (bool)$stmt->fetch();
    }



    public function getStaticPageCount(int $siteId): int {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
        $stmt->execute([$siteId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get a list of pages for a specific site with issue counts and filtering.
     * 
     * @param int $siteId
     * @param string $filter 'scannable', 'discovered', or 'all'.
     * @param int|null $limit
     * @param int|null $offset
     * @param string $sort Field to sort by.
     * @param string $dir Sort direction ('ASC' or 'DESC').
     * @param string|null $search Search term (supports /regex/).
     * @param bool $includeJourneys Whether to include journeys in the list.
     * @return array List of pages with aggregated issue metrics.
     */
    public function getSitePages(int $siteId, string $filter = 'scannable', ?int $limit = null, ?int $offset = null, string $sort = 'url', string $dir = 'ASC', ?string $search = null, bool $includeJourneys = true): array {
        $stmtSite = $this->pdo->prepare("SELECT engines_static, engines_heuristics, engines_metadata, engines_content, engines_lighthouse, engines_journey, values_enabled, engines_neurodivergence, engines_coga, engines_ux FROM sites WHERE id = ?");
        $stmtSite->execute([$siteId]);
        $siteConfig = $stmtSite->fetch(PDO::FETCH_ASSOC) ?: [];

        $eStatic = ($siteConfig['engines_static'] ?? 1) == 1;
        $eHeur = ($siteConfig['engines_heuristics'] ?? 1) == 1;
        $eLighthouse = ($siteConfig['engines_lighthouse'] ?? 1) == 1;
        $eMeta = ($siteConfig['engines_metadata'] ?? 1) == 1;
        $eContent = ($siteConfig['engines_content'] ?? 1) == 1;
        $eJourney = ($siteConfig['engines_journey'] ?? 1) == 1;
        $eValues = ($siteConfig['values_enabled'] ?? 1) == 1;
        $eNeuro = ($siteConfig['engines_neurodivergence'] ?? 1) == 1;
        $eCoga = ($siteConfig['engines_coga'] ?? 1) == 1;
        $eUx = ($siteConfig['engines_ux'] ?? 1) == 1;

        $allowedSources = [];
        if ($eJourney) $allowedSources[] = "(i.source_type = 'journey')";
        if ($eStatic) $allowedSources[] = "(i.source_type IN ('static', 'axe'))";
        if ($eHeur) $allowedSources[] = "(i.source_type = 'heuristic')";
        if ($eLighthouse) $allowedSources[] = "(i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse'))";
        if ($eMeta) $allowedSources[] = "(i.source_type = 'metadata')";
        if ($eContent) $allowedSources[] = "(i.source_type = 'content')";
        if ($eValues) $allowedSources[] = "(i.source_type = 'values')";
        if ($eNeuro) $allowedSources[] = "(i.source_type = 'neurodivergence')";
        if ($eCoga) $allowedSources[] = "(i.source_type = 'coga')";
        if ($eUx) $allowedSources[] = "(i.source_type = 'ux')";

        $globalIssueFilter = empty($allowedSources) ? " AND 1=0" : " AND (" . implode(' OR ', $allowedSources) . ")";

        $staticFilter = $eStatic ? "" : " AND 1=0";
        $heurFilter = $eHeur ? "" : " AND 1=0";
        $lightFilter = $eLighthouse ? "" : " AND 1=0";
        $metaFilter = $eMeta ? "" : " AND 1=0";
        $contentFilter = $eContent ? "" : " AND 1=0";
        $valuesFilter = $eValues ? "" : " AND 1=0";
        $neuroFilter = $eNeuro ? "" : " AND 1=0";
        $cogaFilter = $eCoga ? "" : " AND 1=0";
        $uxFilter = $eUx ? "" : " AND 1=0";

        $displayUrlSelect = $includeJourneys 
            ? "CASE WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url) ELSE p.url END as display_url," 
            : "p.url as display_url,";

        // Issue Engines (Site Audit: Static, Journey, Heuristic, Insights, Metadata, Content, Neurodivergence, COGA, UX)
        $sql = "SELECT p.*, 
                $displayUrlSelect
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.status IN ('active', 'needs_review') $globalIssueFilter) as issue_count,
                (SELECT COUNT(DISTINCT code) FROM issues i WHERE i.page_id = p.id AND i.status IN ('active', 'needs_review') $globalIssueFilter) as distinct_issue_count,
                
                -- ENGINE 1: STATIC
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.source_type IN ('static', 'axe') AND i.status IN ('active', 'needs_review') $staticFilter) as count_static_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND i.source_type IN ('static', 'axe') AND i.status IN ('active', 'needs_review') $staticFilter) as count_static_unique,
                
                -- ENGINE 2: JOURNEY
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND (i.source_type = 'journey' OR (i.source_type = 'heuristic' AND p.url LIKE 'JOURNEY:%')) AND i.status IN ('active', 'needs_review')) as count_journey_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND (i.source_type = 'journey' OR (i.source_type = 'heuristic' AND p.url LIKE 'JOURNEY:%')) AND i.status IN ('active', 'needs_review')) as count_journey_unique,
                
                -- ENGINE 3: HEURISTIC
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'heuristic' AND p.url NOT LIKE 'JOURNEY:%' AND i.code NOT LIKE 'BP.%' AND i.status IN ('active', 'needs_review') $heurFilter) as count_heuristic_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'heuristic' AND p.url NOT LIKE 'JOURNEY:%' AND i.code NOT LIKE 'BP.%' AND i.status IN ('active', 'needs_review') $heurFilter) as count_heuristic_unique,
                
                -- ENGINE 4: INSIGHTS
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND (i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse')) AND i.status IN ('active', 'needs_review') $lightFilter) as count_insights_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND (i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse')) AND i.status IN ('active', 'needs_review') $lightFilter) as count_insights_unique,

                -- ENGINE 5: METADATA
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'metadata' AND i.status IN ('active', 'needs_review') $metaFilter) as count_metadata_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'metadata' AND i.status IN ('active', 'needs_review') $metaFilter) as count_metadata_unique,

                -- ENGINE 6: CONTENT
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'content' AND i.status IN ('active', 'needs_review') $contentFilter) as count_content_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'content' AND i.status IN ('active', 'needs_review') $contentFilter) as count_content_unique,

                -- ENGINE 7: NEURODIVERGENCE
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'neurodivergence' AND i.status IN ('active', 'needs_review') $neuroFilter) as count_neurodivergence_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'neurodivergence' AND i.status IN ('active', 'needs_review') $neuroFilter) as count_neurodivergence_unique,

                -- ENGINE 8: COGA
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'coga' AND i.status IN ('active', 'needs_review') $cogaFilter) as count_coga_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'coga' AND i.status IN ('active', 'needs_review') $cogaFilter) as count_coga_unique,

                -- ENGINE 9: UX HEURISTICS
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'ux' AND i.status IN ('active', 'needs_review') $uxFilter) as count_ux_instances,
                (SELECT COUNT(DISTINCT i.code) FROM issues i WHERE i.page_id = p.id AND i.source_type = 'ux' AND i.status IN ('active', 'needs_review') $uxFilter) as count_ux_unique,

                (SELECT GROUP_CONCAT(wcag_criteria) FROM issues i WHERE i.page_id = p.id AND i.status IN ('active', 'needs_review') $globalIssueFilter) as all_tags
                FROM pages p ";

        if ($includeJourneys) {
            $sql .= " LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(CASE WHEN p.url LIKE 'JOURNEY:%' THEN SUBSTR(p.url, 9) ELSE '0' END AS SIGNED) = uj.id ";
        }

        $sql .= " WHERE p.site_id = ? ";
        
        if (!$includeJourneys) {
            $sql .= " AND p.url NOT LIKE 'JOURNEY:%' ";
        }

        if ($filter === 'scannable') {
            $sql .= " AND p.status != 'excluded' AND p.status != 'discovered'";
        } elseif ($filter === 'discovered') {
            $sql .= " AND p.status = 'discovered'";
        }

        $params = [$siteId];
        if (!empty($search)) {
            if (str_starts_with($search, '/') && str_ends_with($search, '/')) {
                // Regex Search
                $pattern = substr($search, 1, -1);
                if ($includeJourneys) {
                    $sql .= " AND (p.url REGEXP ? OR uj.name REGEXP ?) ";
                    $params[] = $pattern;
                    $params[] = $pattern;
                } else {
                    $sql .= " AND p.url REGEXP ? ";
                    $params[] = $pattern;
                }
            } else {
                // Standard LIKE Search
                if ($includeJourneys) {
                    $sql .= " AND (p.url LIKE ? OR uj.name LIKE ?) ";
                    $params[] = "%$search%";
                    $params[] = "%$search%";
                } else {
                    $sql .= " AND p.url LIKE ? ";
                    $params[] = "%$search%";
                }
            }
        }

        
        // Validate sort and dir
        $allowedSort = ['url', 'issue_count', 'distinct_issue_count', 'last_scan_duration', 'last_checked', 'interactivity_score', 'values_score'];
        if (!in_array($sort, $allowedSort)) $sort = 'url';
        $sortCol = ($sort === 'url') ? 'p.url' : $sort;
        $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';

        $sql .= " ORDER BY $sortCol $dir ";

        if ($limit !== null) {
            $sql .= " LIMIT " . (int)$limit;
            if ($offset !== null) {
                $sql .= " OFFSET " . (int)$offset;
            }
        }
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get details for a single page.
     * 
     * @param int $pageId
     * @return array|null Page data or null if not found.
     */
    public function getPage(int $pageId): ?array {
        $sql = "SELECT p.*, s.name as site_name, s.id as site_id, s.base_url,
                CASE 
                    WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                    ELSE p.url 
                END as display_url
                FROM pages p 
                JOIN sites s ON p.site_id = s.id 
                LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
                WHERE p.id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$pageId]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        return $page ?: null;
    }

    /**
     * Get run statistics for a specific user journey.
     * 
     * @param int $siteId
     * @param int $journeyId
     * @return array|null Journey stats or null if page record missing.
     */
    public function getJourneyRunStats(int $siteId, int $journeyId): ?array {
        $url = "JOURNEY:" . $journeyId;
        
        $stmtPage = $this->pdo->prepare("SELECT id, last_checked, last_scan_duration, status FROM pages WHERE url = ? AND site_id = ?");
        $stmtPage->execute([$url, $siteId]);
        $pageRow = $stmtPage->fetch(PDO::FETCH_ASSOC);

        if (!$pageRow) return null;

        // Base Data
        $data = [
            'id' => $pageRow['id'],
            'status' => $pageRow['status'],
            'last_checked' => $pageRow['last_checked'],
            'last_scan_duration' => $pageRow['last_scan_duration'],
            'score' => 0,
            'counts' => []
        ];

        // If scannable/scanned, fetch issues
        if ($pageRow['status'] !== 'queued') {
            $stmtIssues = $this->pdo->prepare("SELECT code, wcag_criteria FROM issues WHERE page_id = ?");
            $stmtIssues->execute([$pageRow['id']]);
            $issues = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);

            $tagCounts = [];
            foreach ($issues as $issue) {
                $criteria = $issue['wcag_criteria'];
                // Fallback
                if (($issue['code'] === 'focus-occlusion') && empty($criteria)) {
                    $criteria = 'wcag2411,wcag2aa'; // Ensure it counts for AA too
                }
                
                foreach(explode(',', $criteria ?? '') as $t) {
                    $t = trim($t);
                    if($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                }
            }
            
            // Calculate Score (Single Page context)
            $stats = $this->scoringService->calculateScore([
                'total_pages' => 1,
                'issue_breakdown' => json_encode($tagCounts),
                'site_wide_issues' => 0
            ]);
            
            $data['score'] = $stats['score'];
            $data['counts'] = $stats['counts']; // A, AA, etc
        }
        
        return $data;
    }

    /**
     * Queue a user journey for scanning.
     * 
     * @param int $siteId
     * @param int $journeyId
     * @return void
     */
    public function queueJourneyScan(int $siteId, $journeyIdOrUrl, int $priority = 10): void {
        $jUrl = is_numeric($journeyIdOrUrl) ? "JOURNEY:" . $journeyIdOrUrl : $journeyIdOrUrl;
        
        // Upsert page if missing
        if ($this->db->isMysql()) {
            $stmtPage = $this->pdo->prepare("INSERT IGNORE INTO pages (site_id, url, status) VALUES (?, ?, 'queued')");
        } else {
            $stmtPage = $this->pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, 'queued')");
        }
        $stmtPage->execute([$siteId, $jUrl]);
        
        // Reset status
        $stmtUpd = $this->pdo->prepare("UPDATE pages SET status = 'queued', last_checked = NULL, priority = ? WHERE url = ? AND site_id = ?");
        $stmtUpd->execute([$priority, $jUrl, $siteId]);
    }

    /**
     * Get the total count of pages for a site based on filters.
     * 
     * @param int $siteId
     * @param string $filter
     * @param string|null $search
     * @param bool $includeJourneys
     * @return int
     */
    public function getSitePageCount(int $siteId, string $filter = 'all', ?string $search = null, bool $includeJourneys = true): int {
        $sql = "SELECT COUNT(*) FROM pages p ";
        
        if ($includeJourneys) {
            $sql .= " LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(CASE WHEN p.url LIKE 'JOURNEY:%' THEN SUBSTR(p.url, 9) ELSE '0' END AS SIGNED) = uj.id ";
        }

        $sql .= " WHERE p.site_id = ? ";

        if (!$includeJourneys) {
            $sql .= " AND p.url NOT LIKE 'JOURNEY:%' ";
        }
        
        if ($filter === 'scannable') {
            $sql .= " AND p.status != 'excluded' AND p.status != 'discovered'";
        } elseif ($filter === 'discovered') {
            $sql .= " AND p.status = 'discovered'";
        }

        $params = [$siteId];
        if (!empty($search)) {
            if (str_starts_with($search, '/') && str_ends_with($search, '/')) {
                // Regex Search
                $pattern = substr($search, 1, -1);
                if ($includeJourneys) {
                    $sql .= " AND (p.url REGEXP ? OR uj.name REGEXP ?) ";
                    $params[] = $pattern;
                    $params[] = $pattern;
                } else {
                    $sql .= " AND p.url REGEXP ? ";
                    $params[] = $pattern;
                }
            } else {
                // Standard LIKE Search
                if ($includeJourneys) {
                    $sql .= " AND (p.url LIKE ? OR uj.name LIKE ?) ";
                    $params[] = "%$search%";
                    $params[] = "%$search%";
                } else {
                    $sql .= " AND p.url LIKE ? ";
                    $params[] = "%$search%";
                }
            }
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Resolve CMS deep-link edit information from page metadata.
     *
     * @param array $page
     * @return array|null ['admin_url' => string, 'label' => string, 'icon' => string, 'platform' => string, 'type' => string]
     */
    public static function getCmsEditInfo(array $page): ?array {
        if (empty($page['og_details'])) {
            return null;
        }
        $og = is_array($page['og_details']) ? $page['og_details'] : json_decode((string)$page['og_details'], true);
        if (!empty($og['cms']['admin_url'])) {
            return [
                'admin_url' => $og['cms']['admin_url'],
                'label'     => $og['cms']['label'] ?? 'Edit in CMS',
                'icon'      => $og['cms']['icon'] ?? 'bi-pencil-square',
                'platform'  => $og['cms']['platform'] ?? 'generic',
                'type'      => $og['cms']['type'] ?? 'page'
            ];
        }

        // Fallback: If og_details indicates WordPress assets (e.g. /wp-content/ or /wp-json/), resolve WordPress admin URL
        if (!empty($page['url'])) {
            $rawDetails = is_string($page['og_details'] ?? '') ? $page['og_details'] : json_encode($page['og_details'] ?? []);
            if (str_contains($rawDetails, '/wp-content/') || str_contains($rawDetails, '/wp-json/') || str_contains($rawDetails, 'wp-theme-') || str_contains($rawDetails, 'wp-child-theme-')) {
                $parsed = parse_url($page['url']);
                $origin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
                if (!empty($parsed['port'])) {
                    $origin .= ':' . $parsed['port'];
                }
                return [
                    'admin_url' => "{$origin}/wp-admin/",
                    'label'     => 'Open in WordPress Admin',
                    'icon'      => 'bi-wordpress',
                    'platform'  => 'wordpress',
                    'type'      => 'admin'
                ];
            }
        }

        return null;
    }

    /**
     * Fetch active scan progress if a scan is currently running.
     *
     * @param int $siteId
     * @return array|null ['total' => int, 'scanned' => int, 'in_progress' => int, 'processing' => int, 'errors' => int, 'percent' => int]
     */
    public function getActiveScanProgress(int $siteId): ?array {
        $stmt = $this->pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'scanned' THEN 1 ELSE 0 END) as scanned,
                SUM(CASE WHEN status IN ('queued', 'processing') THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
                SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) as errors
            FROM pages
            WHERE site_id = ? AND status != 'excluded'
        ");
        $stmt->execute([$siteId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row && (int)$row['in_progress'] > 0) {
            $total = (int)$row['total'];
            $scanned = (int)$row['scanned'];
            $percent = $total > 0 ? round(($scanned / $total) * 100) : 0;
            return [
                'total' => $total,
                'scanned' => $scanned,
                'in_progress' => (int)$row['in_progress'],
                'processing' => (int)$row['processing'],
                'errors' => (int)$row['errors'],
                'percent' => $percent
            ];
        }
        return null;
    }

    /**
     * Categorize site pages into health tiers based on score / issue densities.
     *
     * @param int $siteId
     * @return array
     */
    public function getSitePageHealthDistribution(int $siteId): array {
        $stmt = $this->pdo->prepare("
            SELECT 
                p.id, 
                p.url, 
                p.status,
                COUNT(i.id) as total_issues,
                COUNT(DISTINCT i.code) as unique_issues,
                SUM(CASE WHEN i.type = 'error' THEN 1 ELSE 0 END) as error_count
            FROM pages p
            LEFT JOIN issues i ON p.id = i.page_id AND (i.status IS NULL OR i.status IN ('active', 'needs_review')) AND i.code NOT LIKE 'METRIC_%'
            WHERE p.site_id = ? AND p.status = 'scanned'
            GROUP BY p.id, p.url, p.status
        ");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $totalScannedPages = count($rows);
        $gradeA = []; // Healthy (score >= 80)
        $gradeB = []; // Moderate (50 <= score < 80)
        $gradeC = []; // Critical (score < 50)

        foreach ($rows as $r) {
            $errors = (int)($r['error_count'] ?? 0);
            $unique = (int)($r['unique_issues'] ?? 0);
            $total = (int)($r['total_issues'] ?? 0);

            $calcScore = max(0, 100 - ($unique * 8) - ($total * 1));
            $r['calculated_score'] = $calcScore;
            $r['estimated_score'] = $calcScore;

            if ($calcScore >= 80) {
                $gradeA[] = $r;
            } elseif ($calcScore >= 50) {
                $gradeB[] = $r;
            } else {
                $gradeC[] = $r;
            }
        }

        usort($gradeC, fn($a, $b) => $a['calculated_score'] <=> $b['calculated_score']);
        usort($gradeB, fn($a, $b) => $a['calculated_score'] <=> $b['calculated_score']);
        $worstPages = array_slice(array_merge($gradeC, $gradeB), 0, 5);

        return [
            'total_pages' => $totalScannedPages,
            'counts' => [
                'healthy' => count($gradeA),
                'moderate' => count($gradeB),
                'critical' => count($gradeC),
                'total' => $totalScannedPages
            ],
            'healthy_count' => count($gradeA),
            'healthy_percent' => $totalScannedPages > 0 ? round((count($gradeA) / $totalScannedPages) * 100, 1) : 0,
            'moderate_count' => count($gradeB),
            'moderate_percent' => $totalScannedPages > 0 ? round((count($gradeB) / $totalScannedPages) * 100, 1) : 0,
            'critical_count' => count($gradeC),
            'critical_percent' => $totalScannedPages > 0 ? round((count($gradeC) / $totalScannedPages) * 100, 1) : 0,
            'top_critical_pages' => $worstPages
        ];
    }
}
