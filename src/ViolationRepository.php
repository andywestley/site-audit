<?php
/**
 * @file ViolationRepository.php
 * @description Manages checking, filtering, mapping, and remediation of accessibility violations.
 * Handles contextual fingerprinting using SHA-256 for stable issue identification and deduplication.
 * @package Site Audit\Repositories
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

use PDO;

/**
 * Accessibility Violation Repository
 */
class ViolationRepository {
    /** @var Database The database wrapper. */
    private $db;
    /** @var \PDO The database connection. */
    private $pdo;
    /** @var array|null Cached WCAG success criteria definitions. */
    private $wcagDefinitions = null;
    /** @var ScoringService The scoring service engine. */
    private $scoringService;

    /**
     * ViolationRepository constructor.
     * 
     * @param Database $db
     * @param ScoringService|null $scoringService
     */
    public function __construct(Database $db, ?ScoringService $scoringService = null) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
        $this->scoringService = $scoringService ?? new ScoringService();
    }

    /**
     * Categorize an audit into infrastructure, asset pipeline, or DOM element scope.
     */
    public static function getAuditScope(string $code, string $selector = '', string $sourceType = ''): string {
        $c = strtolower($code);
        $st = strtolower($sourceType);
        $hasNoSelector = empty(trim($selector));

        $infraKeywords = [
            'uses-text-compression', 'text-compression', 'uses-long-cache-ttl', 'long-cache-ttl',
            'server-response-time', 'server-response', 'uses-http2', 'http2', 'is-on-https', 'https',
            'redirects', 'redirect', 'robots-txt', 'robots', 'crawlable-anchors', 'canonical',
            'http-status-code', 'network-server-latency', 'network-rtt'
        ];
        foreach ($infraKeywords as $kw) {
            if (str_contains($c, $kw)) return 'infrastructure';
        }

        $assetKeywords = [
            'critical-request', 'dependency-tree', 'render-blocking', 'unminified', 'unused-javascript',
            'unused-js', 'unused-css', 'modern-image', 'webp', 'optimized-image', 'animated-content',
            'duplicated-javascript', 'legacy-javascript', 'lcp-request', 'reflow', 'console-error',
            'browser-error', 'font-display', 'network-request', 'network-tree', 'bootup-time', 'mainthread',
            'third-party', 'layout-shift', 'cls', 'lcp', 'tbt', 'speed-index', 'long-tasks', 'responsive-image',
            'offscreen-image', 'efficient-animated', 'charset'
        ];
        foreach ($assetKeywords as $kw) {
            if (str_contains($c, $kw)) return 'asset_pipeline';
        }

        if (in_array($st, ['lighthouse', 'insights', 'insight']) || str_ends_with($c, '-insight') || str_starts_with($c, 'bp.')) {
            if ($hasNoSelector) {
                return 'asset_pipeline';
            }
        }

        return 'dom_element';
    }

    public function getIssuesForPageAdmin(int $pageId): array {
        $stmt = $this->pdo->prepare("SELECT id, code, type, wcag_criteria, message FROM issues WHERE page_id = ?");
        $stmt->execute([$pageId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getIssuesSchemaInfo(): array {
        $stmt = $this->pdo->query("PRAGMA table_info(issues)");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getIssuesForPage(int $pageId): array {
        $stmt = $this->pdo->prepare("SELECT * FROM issues WHERE page_id = ?");
        $stmt->execute([$pageId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getLighthouseIssuesForPage(int $pageId): array {
        $stmt = $this->pdo->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'lighthouse'");
        $stmt->execute([$pageId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getIssueMeta(string $code, int $siteId): ?array {
        $stmt = $this->pdo->prepare("SELECT type, wcag_criteria, match_hash FROM issues WHERE code = ? AND page_id IN (SELECT id FROM pages WHERE site_id = ?) AND match_hash IS NOT NULL AND match_hash != '' LIMIT 1");
        $stmt->execute([$code, $siteId]);
        $val = $stmt->fetch(PDO::FETCH_ASSOC);
        return $val ?: null;
    }

    /**
     * Fetch all WCAG definitions from the database.
     * 
     * @return array
     */
    public function getWcagDefinitions(): array {
        if ($this->wcagDefinitions !== null) return $this->wcagDefinitions;
        
        try {
            $stmt = $this->pdo->query("SELECT * FROM wcag_definitions");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->wcagDefinitions = $rows ?: [];
        } catch (\PDOException $e) {
            $this->wcagDefinitions = []; 
        }
        return $this->wcagDefinitions;
    }

    /**
     * Map a raw WCAG criteria string to readable identifiers (e.g. '1.1.1').
     * 
     * @param string $wcagCriteriaString Comma-separated tags.
     * @return array Unique criteria labels.
     */
    public function mapIssueToCriteria(string $wcagCriteriaString): array {
        $tags = explode(',', $wcagCriteriaString);
        $found = [];
        
        foreach ($tags as $t) {
            $t = trim($t);
            if (preg_match('/^wcag(\d)(\d)(\d+)(a|aa|aaa)?$/', $t, $m)) {
                 $id = "{$m[1]}.{$m[2]}.{$m[3]}";
                 $found[] = $id; 
            }
            elseif (str_starts_with($t, 'section508')) $found[] = 'Section 508';
            elseif ($t === 'best-practice') $found[] = 'Best Practice';
            elseif ($t === 'review-item') $found[] = 'Needs Review';
            elseif (str_starts_with($t, 'act')) $found[] = 'ACT Rule';
            elseif ($t === 'experimental') $found[] = 'Experimental';
        }
        return array_unique($found);
    }

    /**
     * Get unique WCAG tags found across a site for filtering.
     * 
     * @param int $siteId
     * @return array List of tags with formatted labels.
     */
    public function getUniqueWcagTags(int $siteId): array {
        $sql = "
            SELECT DISTINCT i.wcag_criteria 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.url NOT LIKE 'JOURNEY:%'
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId]);
        
        $rawTags = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tags = explode(',', $row['wcag_criteria'] ?? '');
            foreach ($tags as $t) {
                $t = trim($t);
                if ($t) $rawTags[] = $t;
            }
        }
        $rawTags = array_unique($rawTags);
        
        $defs = $this->getWcagDefinitions();
        $defMap = [];
        foreach ($defs as $d) $defMap[$d['id']] = $d['name'];

        $formatted = [];
        foreach ($rawTags as $t) {
            $label = $t;
            if (isset($defMap[$t])) {
                $label = $defMap[$t];
            } elseif (str_contains($t, 'wcag')) {
                if (str_ends_with($t, 'aaa')) $label = "Level AAA";
                elseif (str_ends_with($t, 'aa')) $label = "Level AA";
                elseif (str_ends_with($t, 'a')) $label = "Level A";
                else continue;
            } elseif ($t === 'best-practice') { $label = 'Best Practice'; }
            elseif ($t === 'section508') { $label = 'Section 508'; }
            elseif ($t === 'review-item') { $label = 'Needs Review'; }
            else {
                continue; 
            }
            $formatted[] = ['value' => $t, 'label' => $label];
        }
        
        // Weighted Sort for consistent ordering
        $orderWeight = [
            "Level A" => 1,
            "Level AA" => 2,
            "Level AAA" => 3,
            "Best Practice" => 4,
            "Section 508" => 5,
            "Needs Review" => 6
        ];
        
        usort($formatted, function($a, $b) use ($orderWeight) {
            $wa = $orderWeight[$a['label']] ?? 99;
            $wb = $orderWeight[$b['label']] ?? 99;
            if ($wa !== $wb) return $wa - $wb;
            return strcmp($a['label'], $b['label']);
        });
        return $formatted;
    }

    public function getStaticViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'static', $wcagFilter, $sort, $dir);
    }

    public function getJourneyViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'journey', $wcagFilter, $sort, $dir);
    }

    public function getHeuristicViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'heuristic', $wcagFilter, $sort, $dir);
    }

    public function getInsightsViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'insights', $wcagFilter, $sort, $dir);
    }

    public function getMetadataViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'metadata', $wcagFilter, $sort, $dir);
    }

    public function getContentViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'content', $wcagFilter, $sort, $dir);
    }

    public function getNeurodivergenceViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'neurodivergence', $wcagFilter, $sort, $dir);
    }

    public function getCogaViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'coga', $wcagFilter, $sort, $dir);
    }

    public function getUxViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->getEngineViolations($siteId, 'ux', $wcagFilter, $sort, $dir);
    }

    /**
     * Helper to route engine-specific violation requests.
     */
    public function getViolationsBySource(int $siteId, string $source): array {
        switch ($source) {
            case 'static':          return $this->getStaticViolations($siteId);
            case 'heuristic':       return $this->getHeuristicViolations($siteId);
            case 'journey':         return $this->getJourneyViolations($siteId);
            case 'insights':        return $this->getInsightsViolations($siteId);
            case 'metadata':        return $this->getMetadataViolations($siteId);
            case 'content':         return $this->getContentViolations($siteId);
            case 'neurodivergence': return $this->getNeurodivergenceViolations($siteId);
            case 'coga':            return $this->getCogaViolations($siteId);
            case 'ux':              return $this->getUxViolations($siteId);
            default:                return [];
        }
    }

    public function getEngineViolations(int $siteId, string $engine, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        $stmtSite = $this->pdo->prepare("SELECT engines_static, engines_heuristics, engines_metadata, engines_content, engines_lighthouse, engines_journey, values_enabled, engines_neurodivergence, engines_coga, engines_ux FROM sites WHERE id = ?");
        $stmtSite->execute([$siteId]);
        $siteConfig = $stmtSite->fetch(PDO::FETCH_ASSOC) ?: [];

        switch ($engine) {
            case 'static': if (($siteConfig['engines_static'] ?? 1) == 0) return []; break;
            case 'journey': if (($siteConfig['engines_journey'] ?? 1) == 0) return []; break;
            case 'heuristic': if (($siteConfig['engines_heuristics'] ?? 1) == 0) return []; break;
            case 'insights': if (($siteConfig['engines_lighthouse'] ?? 1) == 0) return []; break;
            case 'metadata': if (($siteConfig['engines_metadata'] ?? 1) == 0) return []; break;
            case 'content': if (($siteConfig['engines_content'] ?? 1) == 0) return []; break;
            case 'neurodivergence': if (($siteConfig['engines_neurodivergence'] ?? 1) == 0) return []; break;
            case 'coga': if (($siteConfig['engines_coga'] ?? 1) == 0) return []; break;
            case 'ux': if (($siteConfig['engines_ux'] ?? 1) == 0) return []; break;
        }

        switch ($engine) {
            case 'neurodivergence':
                $stmtGlob = $this->pdo->query("SELECT value FROM settings WHERE `key` = 'include_neurodivergence_checks'");
                $val = $stmtGlob->fetchColumn();
                if ($val !== false && $val == 0) return [];
                break;
        }

        $params = [$siteId];
        $filterClause = "";
        
        switch ($engine) {
            case 'static': 
                $engineSql = "i.source_type IN ('static', 'axe')"; break;
            case 'journey': 
                $engineSql = "(i.source_type = 'journey' OR p.url LIKE 'JOURNEY:%')"; break;
            case 'heuristic': 
                $engineSql = "i.source_type = 'heuristic' AND p.url NOT LIKE 'JOURNEY:%' AND i.code NOT LIKE 'BP.%'"; break;
            case 'insights': 
                $engineSql = "(i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse'))"; break;
            case 'metadata':
                $engineSql = "i.source_type = 'metadata'"; break;
            case 'content':
                $engineSql = "i.source_type = 'content'"; break;
            case 'neurodivergence':
                $engineSql = "i.source_type = 'neurodivergence'"; break;
            case 'coga':
                $engineSql = "i.source_type = 'coga'"; break;
            case 'ux':
                $engineSql = "i.source_type = 'ux'"; break;
            default: $engineSql = "1=1";
        }

        if ($wcagFilter) {
            if (is_string($wcagFilter)) $wcagFilter = explode(',', $wcagFilter);
            if (is_array($wcagFilter) && !empty($wcagFilter)) {
                $clauses = [];
                foreach ($wcagFilter as $tag) {
                    $tag = trim($tag);
                    if ($tag) {
                        $clauses[] = "i.wcag_criteria LIKE ?";
                        $params[] = "%$tag%";
                    }
                }
                if (!empty($clauses)) {
                    $filterClause = " AND (" . implode(' OR ', $clauses) . ") ";
                }
            }
        }

        $allowedSorts = ['code', 'message', 'total_count', 'page_count'];
        if (!in_array($sort, $allowedSorts)) $sort = 'total_count';
        $dir = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';

        $sql = "
            SELECT i.code, MIN(i.message) as message, MAX(i.type) as type, GROUP_CONCAT(DISTINCT i.wcag_criteria) as wcag_criteria, '$engine' as source_engine, COUNT(*) as total_count, COUNT(DISTINCT i.page_id) as page_count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND $engineSql AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
            $filterClause
            GROUP BY i.code
            ORDER BY $sort $dir
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
             $ruleTitle = $this->getIssueTitle($row['code'], $engine);
             $row['message'] = (!empty($ruleTitle) && $ruleTitle !== $row['code']) ? $ruleTitle : $this->enrichMessage($row['message'], $row['wcag_criteria'] ?? '', $row['code'] ?? '');
             $row['source_engines'] = $engine;
        }
        return $rows;
    }

    /**
     * Get aggregated violations across all four analysis engines.
     * 
     * @param int $siteId
     * @param string|array|null $wcagFilter
     * @param string $sort
     * @param string $dir
     * @return array
     */
    public function getAllViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC', $customTagFilter = null): array {
        // Union of all ten engines
        $params = [$siteId, $siteId, $siteId, $siteId, $siteId, $siteId, $siteId, $siteId, $siteId, $siteId];
        $filterClause = "";
        
        if ($wcagFilter) {
            if (is_string($wcagFilter)) $wcagFilter = explode(',', $wcagFilter);
            if (is_array($wcagFilter) && !empty($wcagFilter)) {
                $clauses = [];
                foreach ($wcagFilter as $tag) {
                    $tag = trim($tag);
                    if ($tag) {
                        $clauses[] = "wcag_criteria LIKE ?";
                        $params[] = "%$tag%";
                    }
                }
                if (!empty($clauses)) {
                    $filterClause .= " AND (" . implode(' OR ', $clauses) . ") ";
                }
            }
        }

        if ($customTagFilter) {
            if (is_string($customTagFilter)) $customTagFilter = explode(',', $customTagFilter);
            if (is_array($customTagFilter) && !empty($customTagFilter)) {
                $tagClauses = [];
                foreach ($customTagFilter as $ctag) {
                    $ctag = trim($ctag);
                    if ($ctag === '_untagged' || $ctag === 'untagged') {
                        $tagClauses[] = "(tags IS NULL OR tags = '')";
                    } elseif ($ctag) {
                        $tagClauses[] = "tags LIKE ?";
                        $params[] = "%$ctag%";
                    }
                }
                if (!empty($tagClauses)) {
                    $filterClause .= " AND (" . implode(' OR ', $tagClauses) . ") ";
                }
            }
        }

        // Whitelist validation for sorting
        $allowedSorts = ['code', 'message', 'total_count', 'page_count', 'source_engines'];
        if (!in_array($sort, $allowedSorts)) $sort = 'total_count';
        $dir = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        
        $sql = "
            SELECT code, MIN(message) as message, MAX(type) as type, GROUP_CONCAT(DISTINCT wcag_criteria) as wcag_criteria, GROUP_CONCAT(DISTINCT source_engine) as source_engines, COUNT(*) as total_count, COUNT(DISTINCT page_id) as page_count 
            FROM (
                -- Engine 1: Static
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'static' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.engines_static, 1) = 1 AND i.source_type IN ('static', 'axe') AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
                
                UNION ALL
                
                -- Engine 2: Journey
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'journey' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                WHERE p.site_id = ? AND (i.source_type = 'journey' OR p.url LIKE 'JOURNEY:%') AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
                
                UNION ALL
                
                -- Engine 3: Heuristic
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'heuristic' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.engines_heuristics, 1) = 1 AND i.source_type = 'heuristic' AND p.url NOT LIKE 'JOURNEY:%' AND i.code NOT LIKE 'BP.%' AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'

                UNION ALL

                -- Engine 4: Insights
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'insights' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.engines_lighthouse, 1) = 1 AND (i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse')) AND i.code NOT LIKE 'METRIC_%' AND i.status IN ('active', 'needs_review')

                UNION ALL

                -- Engine 5: Metadata
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'metadata' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.engines_metadata, 1) = 1 AND i.source_type = 'metadata' AND i.code NOT LIKE 'METRIC_%' AND i.status IN ('active', 'needs_review')

                UNION ALL

                -- Engine 6: Content
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'content' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.engines_content, 1) = 1 AND i.source_type = 'content' AND i.code NOT LIKE 'METRIC_%' AND i.status IN ('active', 'needs_review')

                UNION ALL

                -- Engine 7: Neurodivergence
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'neurodivergence' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                WHERE p.site_id = ? AND i.source_type = 'neurodivergence' AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'

                UNION ALL

                -- Engine 8: Brand Values
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'values' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.values_enabled, 1) = 1 AND i.source_type = 'values' AND i.code NOT LIKE 'METRIC_%' AND i.status IN ('active', 'needs_review')

                UNION ALL

                -- Engine 9: COGA
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'coga' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.engines_coga, 1) = 1 AND i.source_type = 'coga' AND i.code NOT LIKE 'METRIC_%' AND i.status IN ('active', 'needs_review')

                UNION ALL

                -- Engine 10: UX Heuristics
                SELECT i.code, i.message, i.type, i.wcag_criteria, 'ux' as source_engine, i.page_id, i.tags
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                JOIN sites s ON p.site_id = s.id
                WHERE p.site_id = ? AND IFNULL(s.engines_ux, 1) = 1 AND i.source_type = 'ux' AND i.code NOT LIKE 'METRIC_%' AND i.status IN ('active', 'needs_review')
            ) as combined
            WHERE 1=1 $filterClause
            GROUP BY code
            ORDER BY $sort $dir
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
             $ruleTitle = $this->getIssueTitle($row['code'], $row['source_engines'] ?? null);
             $row['message'] = (!empty($ruleTitle) && $ruleTitle !== $row['code']) ? $ruleTitle : $this->enrichMessage($row['message'], $row['wcag_criteria'] ?? '', $row['code'] ?? '');
             $row['source_engines'] = $row['source_engines'] ?? '';
        }
        return $rows;
    }

    private function getViolations(int $siteId, $wcagFilter, bool $isJourney): array {
        $engineSql = $isJourney ? "(i.source_type = 'journey' OR p.url LIKE 'JOURNEY:%')" : "(i.source_type != 'journey' AND p.url NOT LIKE 'JOURNEY:%')";
        $sql = "
            SELECT i.code, MIN(i.message) as message, GROUP_CONCAT(DISTINCT i.wcag_criteria) as wcag_criteria, COUNT(*) as total_count, COUNT(DISTINCT i.page_id) as page_count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND $engineSql AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
        ";
        
        $params = [$siteId];

        if ($wcagFilter) {
            if (is_string($wcagFilter)) $wcagFilter = explode(',', $wcagFilter);
            if (is_array($wcagFilter) && !empty($wcagFilter)) {
                $clauses = [];
                foreach ($wcagFilter as $tag) {
                    $tag = trim($tag);
                    if ($tag) {
                        $clauses[] = "i.wcag_criteria LIKE ?";
                        $params[] = "%$tag%";
                    }
                }
                if (!empty($clauses)) {
                    $sql .= " AND (" . implode(' OR ', $clauses) . ") ";
                }
            }
        }

        $sql .= " GROUP BY i.code ORDER BY total_count DESC ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
             $ruleTitle = $this->getIssueTitle($row['code'], $isJourney ? 'journey' : null);
             $row['message'] = (!empty($ruleTitle) && $ruleTitle !== $row['code']) ? $ruleTitle : $this->enrichMessage($row['message'], $row['wcag_criteria'] ?? '', $row['code'] ?? '');
        }
        return $rows;
    }

    public function getPageIssuesSummary(int $pageId, ?string $wcagFilter = null, bool $includeRemediated = false): array {
        $statusClause = $includeRemediated ? "" : " AND status IN ('active', 'needs_review')";
        $sql = "SELECT * FROM issues WHERE page_id = ? $statusClause AND code NOT LIKE 'METRIC_%'";
        $params = [$pageId];

        if ($wcagFilter) {
            $sql .= " AND wcag_criteria LIKE ?";
            $params[] = "%$wcagFilter%";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $grouped = [];
        foreach ($issues as $i) {
            $code = $i['code'];
            if (!isset($grouped[$code])) {
                $grouped[$code] = [
                    'code' => $code,
                    'message' => $this->enrichMessage($i['message'], $i['wcag_criteria'] ?? '', $code),
                    'type' => $i['type'],
                    'wcag' => $i['wcag_criteria'],
                    'status' => $i['status'],
                    'match_hash' => $i['match_hash'],
                    'source_type' => $i['source_type'] ?? 'static',
                    'count' => 0
                ];
            }
            $grouped[$code]['count']++;
        }
        return array_values($grouped);
    }
    
    public function getIssueInstances(int $pageId, string $code): array {
        // Fetch the site_id for this page
        $stmtSite = $this->pdo->prepare("SELECT site_id FROM pages WHERE id = ?");
        $stmtSite->execute([$pageId]);
        $siteId = (int)$stmtSite->fetchColumn();

        // Fetch all active issues of this code for the site to calculate accurate template sharing
        $stmtSiteIssues = $this->pdo->prepare("
            SELECT i.id, i.page_id, i.selector, i.context, i.match_hash
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ? AND i.code = ? AND i.status IN ('active', 'needs_review')
        ");
        $stmtSiteIssues->execute([$siteId, $code]);
        $siteIssues = $stmtSiteIssues->fetchAll(PDO::FETCH_ASSOC);

        $sigPages = [];
        $sigCount = [];
        foreach ($siteIssues as $sIssue) {
            $parts = explode('|||', $sIssue['context'] ?? '');
            $snippet = trim($parts[0] ?? '');
            $msg = trim($parts[1] ?? '');
            $metaHtml = '';
            if (!empty($parts[2])) {
                $meta = json_decode($parts[2], true);
                if (!empty($meta['html'])) {
                    $metaHtml = trim($meta['html']);
                }
            }
            $contentSig = $metaHtml ?: $snippet;
            $selector = trim($sIssue['selector'] ?? '');
            $rawSig = "{$code}|{$selector}|{$contentSig}|{$msg}";
            $sig = strtolower(preg_replace('/\s+/', ' ', $rawSig));

            if (!isset($sigPages[$sig])) {
                $sigPages[$sig] = [];
                $sigCount[$sig] = 0;
            }
            $sigPages[$sig][$sIssue['page_id']] = true;
            $sigCount[$sig]++;
        }

        $stmt = $this->pdo->prepare("
            SELECT i.*
            FROM issues i
            WHERE i.page_id = ? AND i.code = ? AND i.status IN ('active', 'needs_review')
        ");
        $stmt->execute([$pageId, $code]);
        $pageIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($pageIssues as &$pIssue) {
            $parts = explode('|||', $pIssue['context'] ?? '');
            $snippet = trim($parts[0] ?? '');
            $msg = trim($parts[1] ?? '');
            $metaHtml = '';
            if (!empty($parts[2])) {
                $meta = json_decode($parts[2], true);
                if (!empty($meta['html'])) {
                    $metaHtml = trim($meta['html']);
                }
            }
            $contentSig = $metaHtml ?: $snippet;
            $selector = trim($pIssue['selector'] ?? '');
            $rawSig = "{$code}|{$selector}|{$contentSig}|{$msg}";
            $sig = strtolower(preg_replace('/\s+/', ' ', $rawSig));

            $pIssue['shared_page_count'] = isset($sigPages[$sig]) ? count($sigPages[$sig]) : 1;
            $pIssue['shared_instance_count'] = isset($sigCount[$sig]) ? $sigCount[$sig] : 1;
        }

        return $pageIssues;
    }

    public function getPagesWithViolation(int $siteId, string $code, bool $includeJourneys = false): array {
        $journeyFilter = $includeJourneys ? "" : "AND p.url NOT LIKE 'JOURNEY:%'";
        $stmt = $this->pdo->prepare("
            SELECT MAX(p.id) as id, p.url, MAX(p.status) as status, COUNT(i.id) as instance_count,
                   CASE 
                        WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                        ELSE p.url 
                   END as display_url
            FROM pages p
            JOIN issues i ON p.id = i.page_id
            LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
            WHERE p.site_id = ? AND i.code = ? $journeyFilter
            AND i.status IN ('active', 'needs_review')
            GROUP BY p.url
            ORDER BY instance_count DESC
        ");
        $stmt->execute([$siteId, $code]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get a clean, general human-readable title for a rule/issue code.
     * Prevents instance-specific error messages (e.g. specific buttons, dimensions, or text)
     * from being shown in rule-level page headers, breadcrumbs, and tables.
     * 
     * @param string $code
     * @param string|null $engine
     * @return string
     */
    public function getIssueTitle(string $code, ?string $engine = null): string {
        $code = trim($code);
        if (empty($code)) return '';

        // 1. Check UX Heuristics Engine
        if ($engine === 'ux' || str_starts_with($code, 'ux-')) {
            $uxService = new \App\UxService();
            $title = $uxService->getTitle($code, []);
            if (!empty($title) && !str_starts_with($title, 'UX Heuristic Finding:')) {
                return $title;
            }
        }

        // 2. Check Content Quality & NLP Insights
        if ($engine === 'content' || in_array($code, ['coga-passive', 'coga-simplify', 'coga-equality', 'coga-readability', 'coga-cliches', 'coga-intensify', 'coga-overuse', 'coga-profane', 'reading-level-high', 'language-mismatch'])) {
            $contentService = new \App\ContentInsightService();
            $title = $contentService->getTitle($code, []);
            if (!empty($title) && $title !== 'Content quality recommendation') {
                return $title;
            }
        }

        // 3. Check Enhanced Remediation Service
        $remediationService = new \App\RemediationService();
        $remData = $remediationService->getRemediation($engine ?: '', $code);
        if (!empty($remData['title'])) {
            return $remData['title'];
        }

        // 4. Check Canonical Statement/Rule Dictionary
        if (class_exists('\\App\\StatementDataBuilder')) {
            $canonical = \App\StatementDataBuilder::getCanonicalTitle($code);
            if (!empty($canonical)) {
                return $canonical;
            }
        }

        // 5. Check Remediation Dictionary description (ignoring raw placeholders)
        if (!empty($remData['description']) && !str_starts_with($remData['description'], 'Lighthouse audit:')) {
            return $remData['description'];
        }

        // 6. Fallback: Clean up database message if present
        $stmt = $this->pdo->prepare("SELECT message, wcag_criteria FROM issues WHERE code = ? AND message NOT LIKE 'Lighthouse audit:%' LIMIT 1");
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($row['message'])) {
            return $this->enrichMessage($row['message'], $row['wcag_criteria'] ?? '', $code);
        }

        return $code;
    }

    public function getIssueMessage(string $code, ?string $engine = null): string {
        $title = $this->getIssueTitle($code, $engine);
        if (!empty($title) && $title !== $code) {
            return $title;
        }

        $stmt = $this->pdo->prepare("SELECT message, wcag_criteria FROM issues WHERE code = ? LIMIT 1");
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return $code;
        return $this->enrichMessage($row['message'], $row['wcag_criteria'] ?? '', $code);
    }

    public function getIssuesWithLocations(int $siteId): array {
        $sql = "
            SELECT 
                i.code, 
                i.message, 
                i.wcag_criteria as criterion, 
                COUNT(*) as total_instances, 
                GROUP_CONCAT(DISTINCT p.url) as url_list,
                MIN(p.url) as location_text
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.url NOT LIKE 'JOURNEY:%' AND i.status IN ('active', 'needs_review')
            GROUP BY i.code, i.message 
            ORDER BY total_instances DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['urls'] = !empty($row['url_list']) ? explode(',', $row['url_list']) : [];
            unset($row['url_list']);
            $ruleTitle = $this->getIssueTitle($row['code']);
            $row['message'] = (!empty($ruleTitle) && $ruleTitle !== $row['code']) ? $ruleTitle : $this->enrichMessage($row['message'], $row['criterion'] ?? '', $row['code'] ?? '');
        }
        return $rows;
    }

    public function getAllIssuesIterator(int $siteId) {
        $sql = "
            SELECT 
                CASE 
                    WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                    ELSE p.url 
                END as URL,
                i.type, i.code, i.message, i.selector, i.context, i.wcag_criteria as 'WCAG Tags'
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
            WHERE p.site_id = ?
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId]);
        return $stmt;
    }

    /**
     * Enrich a violation message with WCAG prefixes and clean up third-party noise.
     * 
     * @param string $message
     * @param string $criteriaStr
     * @param string $code
     * @return string
     */
    public function enrichMessage(string $message, string $criteriaStr, string $code = ''): string {
        if ($code === 'COGA_HEURISTIC_AMBIGUOUS_LINK' || preg_match('/^Ambiguous link text (?:".*?"\s+)?used multiple times/i', $message)) {
            $message = 'Ambiguous link text used multiple times pointing to different destinations. Add aria-label or aria-describedby context.';
        }

        if (($code === 'focus-occlusion') && (empty($criteriaStr) || strpos($criteriaStr, 'wcag2411') === false)) {
            $criteriaStr = ($criteriaStr ? $criteriaStr . ',' : '') . 'wcag2411';
        }
        
        $patterns = [
            '/\s*\(\s*https?:\/\/(?:www\.)?(?:dequeuniversity\.com|deque\.com)\/.*?\)\s*/i',
            '/Learn more:.*?dequeuniversity\.com.*?/i'
        ];
        $message = preg_replace($patterns, '', $message);
        $message = trim($message, " \t\n\r\0\x0B-:");

        $refs = $this->mapIssueToCriteria($criteriaStr);
        if (!empty($refs)) {
            $id = reset($refs);
            $prefix = (is_numeric($id[0])) ? "WCAG $id" : $id;
            
            if (!str_starts_with($message, $prefix) && $prefix !== 'Best Practice') {
                return "$prefix: $message";
            }
        }
        return $message;
    }

    /**
     * Add a remediation rule (flagging an issue as False Positive, Won't Fix, etc).
     * 
     * @param array $data Rule definition.
     * @return bool Success status.
     */
    public function addRemediationRule(array $data): bool {
        $sql = "
            INSERT INTO remediation_rules (site_id, scope, match_hash, page_url, issue_code, new_status, justification, user_id, css_selector)
            VALUES (:site_id, :scope, :match_hash, :page_url, :issue_code, :new_status, :justification, :user_id, :css_selector)
        ";
        $stmt = $this->pdo->prepare($sql);
        $success = $stmt->execute([
            ':site_id' => $data['site_id'],
            ':scope' => $data['scope'],
            ':match_hash' => $data['match_hash'],
            ':page_url' => $data['page_url'] ?? null,
            ':issue_code' => $data['issue_code'] ?? null,
            ':new_status' => $data['new_status'],
            ':justification' => $data['justification'] ?? '',
            ':user_id' => $data['user_id'] ?? null,
            ':css_selector' => $data['css_selector'] ?? null
        ]);

        if ($success) {
            $isBrandValue = str_starts_with($data['issue_code'] ?? '', 'brand-value-');

            if (!empty($data['css_selector'])) {
                // Fetch issues for the site to filter via matchSelector
                $issuesSql = "SELECT id, selector, match_hash, page_id FROM issues WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?)";
                $issuesParams = [$data['site_id']];
                
                if ($data['scope'] === 'page' || $data['scope'] === 'instance') {
                    if (!empty($data['page_id'])) {
                        $issuesSql .= " AND page_id = ?";
                        $issuesParams[] = $data['page_id'];
                    } else {
                        $issuesSql .= " AND page_id IN (SELECT id FROM pages WHERE url = ?)";
                        $issuesParams[] = $data['page_url'];
                    }
                }
                
                $issuesStmt = $this->pdo->prepare($issuesSql);
                $issuesStmt->execute($issuesParams);
                $matchingIssueIds = [];
                
                while ($issue = $issuesStmt->fetch(\PDO::FETCH_ASSOC)) {
                    if (self::matchSelector($issue['selector'], $data['css_selector'])) {
                        if ($data['scope'] !== 'instance' || $issue['match_hash'] === $data['match_hash']) {
                            $matchingIssueIds[] = $issue['id'];
                        }
                    }
                }
                
                if (!empty($matchingIssueIds)) {
                    $inClause = implode(',', array_fill(0, count($matchingIssueIds), '?'));
                    $updateSql = "UPDATE issues SET status = ? WHERE id IN ($inClause)";
                    $updateParams = array_merge([$data['new_status']], $matchingIssueIds);
                    
                    $updStmt = $this->pdo->prepare($updateSql);
                    $updStmt->execute($updateParams);
                    $affected = $updStmt->rowCount();
                } else {
                    $affected = 0;
                }
            } else {
                if ($data['scope'] === 'site' || $data['scope'] === 'page') {
                    $updateSql = "UPDATE issues SET status = ? WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?) AND (match_hash = ? OR code = ?)";
                    $updateParams = [$data['new_status'], $data['site_id'], $data['match_hash'], $data['issue_code']];
                    if ($isBrandValue) {
                        $updateSql .= " AND type = 'recommendation'";
                    }
                } else {
                    $updateSql = "UPDATE issues SET status = ? WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?) AND match_hash = ?";
                    $updateParams = [$data['new_status'], $data['site_id'], $data['match_hash']];
                }

                if ($data['scope'] === 'page' || $data['scope'] === 'instance') {
                    if (!empty($data['page_id'])) {
                        $updateSql .= " AND page_id = ?";
                        $updateParams[] = $data['page_id'];
                    } else {
                        $updateSql .= " AND page_id IN (SELECT id FROM pages WHERE url = ?)";
                        $updateParams[] = $data['page_url'];
                    }
                }
                
                $updStmt = $this->pdo->prepare($updateSql);
                $updStmt->execute($updateParams);
                $affected = $updStmt->rowCount();
            }
            
            error_log("Remediation Complete: site_id={$data['site_id']}, scope={$data['scope']}, hash={$data['match_hash']}, rows_updated=$affected");
        }

        return $success;
    }

    /**
     * Count how many issues will be affected by a remediation rule.
     * 
     * @param array $data Rule definition parameters.
     * @return array Affected count breakdown: ['page' => int, 'other' => int, 'total' => int].
     */
    public function countAffectedIssues(array $data): array {
        $siteId = (int)$data['site_id'];
        $pageId = (int)($data['page_id'] ?? 0);
        $pageUrl = $data['page_url'] ?? '';
        $cssSelector = $data['css_selector'] ?? null;
        $hash = $data['match_hash'] ?? '';
        $issueCode = $data['issue_code'] ?? '';
        $scope = $data['scope'] ?? 'site';
        
        $isBrandValue = str_starts_with($issueCode, 'brand-value-');

        // Resolve page ID if page_id is missing but page_url is present
        if ($pageId === 0 && !empty($pageUrl)) {
            $pageStmt = $this->pdo->prepare("SELECT id FROM pages WHERE site_id = ? AND url = ?");
            $pageStmt->execute([$siteId, $pageUrl]);
            $pageId = (int)$pageStmt->fetchColumn();
        }

        if (!empty($cssSelector)) {
            // Fetch all issues for the site
            $issuesSql = "SELECT page_id, selector, match_hash FROM issues WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?) AND status IN ('active', 'needs_review')";
            $issuesParams = [$siteId];
            
            $issuesStmt = $this->pdo->prepare($issuesSql);
            $issuesStmt->execute($issuesParams);
            
            $countPage = 0;
            $countOther = 0;
            
            while ($issue = $issuesStmt->fetch(\PDO::FETCH_ASSOC)) {
                if (self::matchSelector($issue['selector'], $cssSelector)) {
                    if ($scope === 'instance' && $issue['match_hash'] !== $hash) {
                        continue;
                    }
                    if ($issue['page_id'] === $pageId) {
                        $countPage++;
                    } else {
                        $countOther++;
                    }
                }
            }
            
            return [
                'page' => $countPage,
                'other' => $countOther,
                'total' => $countPage + $countOther
            ];
        }

        // Construct standard filters based on scope/hash
        $filterSql = "(match_hash = ? OR code = ?)";
        $params = [$hash, $issueCode];
        if ($isBrandValue) {
            $filterSql .= " AND type = 'recommendation'";
        }

        // 1. Get count on current page
        $pageSql = "SELECT COUNT(*) FROM issues WHERE page_id = ? AND status IN ('active', 'needs_review') AND ($filterSql)";
        $pageParams = array_merge([$pageId], $params);
        $pageStmt = $this->pdo->prepare($pageSql);
        $pageStmt->execute($pageParams);
        $countPage = (int)$pageStmt->fetchColumn();

        // 2. Get count on other pages of the site
        $otherSql = "SELECT COUNT(*) FROM issues WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?) AND page_id != ? AND status IN ('active', 'needs_review') AND ($filterSql)";
        $otherParams = array_merge([$siteId, $pageId], $params);
        $otherStmt = $this->pdo->prepare($otherSql);
        $otherStmt->execute($otherParams);
        $countOther = (int)$otherStmt->fetchColumn();

        return [
            'page' => $countPage,
            'other' => $countOther,
            'total' => $countPage + $countOther
        ];
    }

    /**
     * Check if a stored selector matches a query selector (handling hierarchy).
     * 
     * @param string|null $stored The stored CSS selector path.
     * @param string|null $query The query CSS selector typed by the user.
     * @return bool True if matched.
     */
    public static function matchSelector(?string $stored, ?string $query): bool {
        if ($stored === null || $query === null) {
            return false;
        }
        $stored = trim($stored);
        $query = trim($query);
        
        if (empty($stored) || empty($query)) {
            return false;
        }

        // Direct exact match
        if ($stored === $query) {
            return true;
        }

        // Tokenize query selector by space/combinators
        // E.g., ".navbar-brand .rounded-circle" => [".navbar-brand", ".rounded-circle"]
        $queryParts = preg_split('/[\s>]+/', $query);
        $queryParts = array_filter($queryParts);
        $queryParts = array_values($queryParts);

        // Tokenize stored selector by space/combinators
        $storedParts = preg_split('/[\s>]+/', $stored);
        $storedParts = array_filter($storedParts);
        $storedParts = array_values($storedParts);

        if (empty($queryParts) || empty($storedParts)) {
            return false;
        }

        // The target element (the last part of the query selector) MUST match the target element of the stored selector (the last part of the stored selector).
        $lastQueryPart = end($queryParts);
        $lastStoredPart = end($storedParts);
        if (!self::partMatches($lastStoredPart, $lastQueryPart)) {
            return false;
        }

        // Graceful fallback for legacy flat selectors in database (which have no ancestor path)
        if (count($storedParts) === 1) {
            return true;
        }

        // Match preceding query parts (ancestors) in sequence
        $storedIndex = 0;
        $matchedParts = 0;
        $ancestorQueryParts = array_slice($queryParts, 0, -1);
        $ancestorStoredParts = array_slice($storedParts, 0, -1);

        foreach ($ancestorQueryParts as $qPart) {
            $found = false;
            for ($i = $storedIndex; $i < count($ancestorStoredParts); $i++) {
                if (self::partMatches($ancestorStoredParts[$i], $qPart)) {
                    $storedIndex = $i + 1; // Must match subsequent parts later
                    $matchedParts++;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }

        return $matchedParts === count($ancestorQueryParts);
    }

    private static function partMatches(string $storedPart, string $queryPart): bool {
        // Handle class matches, e.g. ".rounded-circle" matches "div.rounded-circle:nth-of-type(1)"
        if (str_starts_with($queryPart, '.')) {
            $className = substr($queryPart, 1);
            return preg_match('/(?:\.|#|^)' . preg_quote($className, '/') . '(?:\.|#|:|$)/', $storedPart) === 1;
        }
        // Handle ID matches, e.g. "#footer"
        if (str_starts_with($queryPart, '#')) {
            $idName = substr($queryPart, 1);
            return preg_match('/(?:\.|#|^)' . preg_quote($idName, '/') . '(?:\.|#|:|$)/', $storedPart) === 1;
        }
        // Handle tag name matches, e.g. "div" matches "div.rounded-circle"
        return preg_match('/^' . preg_quote($queryPart, '/') . '(?:\.|#|:|$)/', $storedPart) === 1;
    }

    public function removeRemediationRule(int $siteId, string $hash, ?string $scope = null, ?string $pageUrl = null): bool {
        // Fetch rule details before deletion to know if it's selector-based
        $ruleStmt = $this->pdo->prepare("SELECT css_selector FROM remediation_rules WHERE site_id = ? AND match_hash = ?");
        $ruleStmt->execute([$siteId, $hash]);
        $rule = $ruleStmt->fetch(\PDO::FETCH_ASSOC);
        $cssSelector = $rule ? $rule['css_selector'] : null;

        $sql = "DELETE FROM remediation_rules WHERE site_id = ? AND match_hash = ?";
        $params = [$siteId, $hash];
        if ($scope) {
            $sql .= " AND scope = ?";
            $params[] = $scope;
        }
        if ($pageUrl) {
            $sql .= " AND page_url = ?";
            $params[] = $pageUrl;
        }
        $stmt = $this->pdo->prepare($sql);
        $success = $stmt->execute($params);

        if ($success) {
            // Restore issues to active/needs_review
            // Note: Since we don't know the exact original status, we default to 'active'
            // or 'needs_review' if it was a review item.
            if ($cssSelector) {
                $updateSql = "UPDATE issues SET status = 'active' WHERE selector = ? AND page_id IN (SELECT id FROM pages WHERE site_id = ?)";
                $updateParams = [$cssSelector, $siteId];
            } else {
                $updateSql = "UPDATE issues SET status = 'active' WHERE match_hash = ? AND page_id IN (SELECT id FROM pages WHERE site_id = ?)";
                $updateParams = [$hash, $siteId];
            }

            if ($scope === 'page' || $scope === 'instance') {
                $updateSql .= " AND page_id IN (SELECT id FROM pages WHERE url = ?)";
                $updateParams[] = $pageUrl;
            }

            $this->pdo->prepare($updateSql)->execute($updateParams);
        }
        return $success;
    }

    public function getRemediatedIssues(int $siteId): array {
        // Fetch all issues that are not active/needs_review
        $issuesSql = "
            SELECT i.*, p.url, p.status as page_status
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ? AND i.status NOT IN ('active', 'needs_review')
            ORDER BY i.id DESC
        ";
        $issuesStmt = $this->pdo->prepare($issuesSql);
        $issuesStmt->execute([$siteId]);
        $issues = $issuesStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch all remediation rules for the site, ordered by newest first
        $rulesSql = "SELECT * FROM remediation_rules WHERE site_id = ? ORDER BY created_at DESC, id DESC";
        $rulesStmt = $this->pdo->prepare($rulesSql);
        $rulesStmt->execute([$siteId]);
        $rules = $rulesStmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        
        foreach ($issues as $issue) {
            // Find the matching rule for this issue
            $matchedRule = null;
            foreach ($rules as $rule) {
                // If it is a CSS selector rule
                if (!empty($rule['css_selector'])) {
                    if (self::matchSelector($issue['selector'], $rule['css_selector'])) {
                        // Check scope
                        if ($rule['scope'] === 'site') {
                            $matchedRule = $rule;
                            break;
                        } elseif ($rule['scope'] === 'page' && $rule['page_url'] === $issue['url']) {
                            $matchedRule = $rule;
                            break;
                        } elseif ($rule['scope'] === 'instance' && $rule['page_url'] === $issue['url'] && $rule['match_hash'] === $issue['match_hash']) {
                            $matchedRule = $rule;
                            break;
                        }
                    }
                } else {
                    // Standard rule (by match_hash)
                    if ($rule['match_hash'] === $issue['match_hash']) {
                        if ($rule['scope'] === 'site') {
                            $matchedRule = $rule;
                            break;
                        } elseif ($rule['scope'] === 'page' && $rule['page_url'] === $issue['url']) {
                            $matchedRule = $rule;
                            break;
                        } elseif ($rule['scope'] === 'instance' && $rule['page_url'] === $issue['url']) {
                            $matchedRule = $rule;
                            break;
                        }
                    }
                }
            }

            if ($matchedRule) {
                $issue['justification'] = $matchedRule['justification'];
                $issue['rule_status'] = $matchedRule['new_status'];
                $issue['rule_scope'] = $matchedRule['scope'];
                $issue['remediated_at'] = $matchedRule['created_at'] ?? null;
            } else {
                // Fallback: if no rule found, just include empty justification
                $issue['justification'] = '';
                $issue['rule_status'] = $issue['status'];
                $issue['rule_scope'] = 'instance';
                $issue['remediated_at'] = null;
            }
            $results[] = $issue;
        }

        return $results;
    }

    public function getPagesWithLighthouse($site_id) {
        $sql = "SELECT id, url, lighthouse_perf, lighthouse_seo, lighthouse_bp FROM pages WHERE site_id = ? AND (lighthouse_perf IS NOT NULL OR lighthouse_seo IS NOT NULL OR lighthouse_bp IS NOT NULL) ORDER BY url ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$site_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPagesWithMetadata($site_id) {
        $sql = "SELECT id, url, og_score FROM pages WHERE site_id = ? AND og_score IS NOT NULL ORDER BY url ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$site_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPagesWithContent($site_id) {
        $sql = "SELECT id, url, content_word_count, content_reading_time, content_flesch_kincaid, content_sentiment 
                FROM pages WHERE site_id = ? AND content_word_count IS NOT NULL ORDER BY url ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$site_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPageSharedVsUniqueCounts(int $siteId, string $code): array {
        $stmt = $this->pdo->prepare("
            SELECT i.id as issue_id, i.code, i.selector, i.context, i.match_hash, p.id as page_id
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ? 
              AND i.code = ? 
              AND i.status IN ('active', 'needs_review')
        ");
        $stmt->execute([$siteId, $code]);

        $snippetPages = [];
        $issueSnippet = [];
        $rowList = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $parts = explode('|||', $row['context'] ?? '');
            
            $snippet = trim($parts[0] ?? '');
            $msg = trim($parts[1] ?? '');
            $metaHtml = '';
            if (!empty($parts[2])) {
                $meta = json_decode($parts[2], true);
                if (!empty($meta['html'])) {
                    $metaHtml = trim($meta['html']);
                }
            }
            
            $contentSig = $metaHtml ?: $snippet;
            $selector = trim($row['selector'] ?? '');
            $rowCode = trim($row['code'] ?? $code);
            $rawSignature = "{$rowCode}|{$selector}|{$contentSig}|{$msg}";
            $signature = md5(strtolower(preg_replace('/\s+/', ' ', $rawSignature)));
            
            $issueSnippet[$row['issue_id']] = $signature;
            if (!isset($snippetPages[$signature])) {
                $snippetPages[$signature] = [];
            }
            $snippetPages[$signature][$row['page_id']] = true;
            $rowList[] = ['page_id' => $row['page_id'], 'issue_id' => $row['issue_id']];
        }

        $sharedSnippets = [];
        foreach ($snippetPages as $sig => $pIds) {
            if (count($pIds) >= 2) {
                $sharedSnippets[$sig] = true;
            }
        }
        unset($snippetPages);

        $counts = [];
        foreach ($rowList as $row) {
            $pId = $row['page_id'];
            if (!isset($counts[$pId])) {
                $counts[$pId] = [
                    'template' => 0,
                    'unique' => 0,
                    'total' => 0
                ];
            }
            $sig = $issueSnippet[$row['issue_id']];
            if (isset($sharedSnippets[$sig])) {
                $counts[$pId]['template']++;
            } else {
                $counts[$pId]['unique']++;
            }
            $counts[$pId]['total']++;
        }

        return $counts;
    }

    /**
     * Get template breakdown across all issues for a site, with optional code filtering.
     *
     * @param int $siteId
     * @param array|null $codes
     * @return array Map of code => ['template_instances' => int, 'unique_instances' => int, 'template_fingerprints' => int, 'max_shared_pages' => int]
     */
    public function getSiteTemplateBreakdown(int $siteId, ?array $codes = null): array {
        if ($codes !== null && empty($codes)) {
            return [];
        }

        $codeClause = "";
        $params = [$siteId];
        if (!empty($codes)) {
            $placeholders = implode(',', array_fill(0, count($codes), '?'));
            $codeClause = " AND i.code IN ($placeholders)";
            $params = array_merge($params, array_values($codes));
        }

        $stmt = $this->pdo->prepare("
            SELECT i.id, i.code, i.selector, i.context, i.match_hash, p.id as page_id
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ?
              $codeClause
              AND i.status IN ('active', 'needs_review')
              AND i.code NOT LIKE 'METRIC_%'
        ");
        $stmt->execute($params);

        $codeSignatures = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $c = $row['code'];
            $parts = explode('|||', $row['context'] ?? '');
            $snippet = trim($parts[0] ?? '');
            $msg = trim($parts[1] ?? '');
            $metaHtml = '';
            if (!empty($parts[2])) {
                $meta = json_decode($parts[2], true);
                if (!empty($meta['html'])) {
                    $metaHtml = trim($meta['html']);
                }
            }
            
            $contentSig = $metaHtml ?: $snippet;
            $selector = trim($row['selector'] ?? '');
            $rawSignature = "{$c}|{$selector}|{$contentSig}|{$msg}";
            $sig = md5(strtolower(preg_replace('/\s+/', ' ', $rawSignature)));

            if (!isset($codeSignatures[$c])) {
                $codeSignatures[$c] = [];
            }
            if (!isset($codeSignatures[$c][$sig])) {
                $codeSignatures[$c][$sig] = ['pages' => [], 'count' => 0];
            }
            $codeSignatures[$c][$sig]['pages'][$row['page_id']] = true;
            $codeSignatures[$c][$sig]['count']++;
        }

        $breakdown = [];
        foreach ($codeSignatures as $c => $sigs) {
            $templateInstances = 0;
            $uniqueInstances = 0;
            $templateFingerprints = 0;
            $maxSharedPages = 0;

            foreach ($sigs as $sig => $data) {
                $pageCount = count($data['pages']);
                $instCount = $data['count'];
                if ($pageCount >= 2) {
                    $templateInstances += $instCount;
                    $templateFingerprints++;
                    if ($pageCount > $maxSharedPages) {
                        $maxSharedPages = $pageCount;
                    }
                } else {
                    $uniqueInstances += $instCount;
                }
            }

            $breakdown[$c] = [
                'template_instances' => $templateInstances,
                'unique_instances' => $uniqueInstances,
                'template_fingerprints' => $templateFingerprints,
                'max_shared_pages' => $maxSharedPages
            ];
        }

        return $breakdown;
    }

    /**
     * Calculate score for a single page with optional exclusions for simulation.
     */
    public function calculatePageScore(
        int $pageId, 
        ?string $excludeCode = null, 
        ?int $excludeIssueId = null, 
        bool $includeRemediated = false,
        string $targetVersion = '2.2',
        string $targetLevel = 'AA',
        ?string $engine = null
    ): array {
        $statusClause = $includeRemediated ? "" : "AND status IN ('active', 'needs_review')";
        $engineClause = "";
        if ($engine && !in_array($engine, ['issues', 'overview'])) {
            $eMap = [
                'static'          => "source_type IN ('static', 'axe')",
                'neurodivergence' => "source_type = 'neurodivergence'",
                'coga'            => "source_type = 'coga'",
                'content'         => "source_type = 'content'",
                'metadata'        => "source_type = 'metadata'",
                'heuristics'      => "source_type = 'heuristic'",
                'heuristic'       => "source_type = 'heuristic'",
                'values'          => "source_type = 'values'",
                'insights'        => "(code LIKE 'BP.%' OR source_type IN ('insight', 'lighthouse'))",
                'ux'              => "source_type = 'ux'"
            ];
            if (isset($eMap[$engine])) {
                $engineClause = "AND " . $eMap[$engine];
            }
        }

        $stmt = $this->pdo->prepare("
            SELECT code, wcag_criteria, source_type, id
            FROM issues 
            WHERE page_id = ? $statusClause $engineClause AND code NOT LIKE 'METRIC_%'
        ");
        $stmt->execute([$pageId]);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $tagCounts = [];
        $uniqueTagCounts = [];
        $seenCodesPerTag = [];

        foreach ($issues as $issue) {
            if ($excludeIssueId !== null && (int)$issue['id'] === $excludeIssueId) {
                continue;
            }
            if ($excludeCode !== null && $issue['code'] === $excludeCode && $excludeIssueId === null) {
                continue;
            }

            $criteria = $issue['wcag_criteria'];
            if ($issue['code'] === 'focus-occlusion' && empty($criteria)) {
                $criteria = 'wcag2411,wcag2aa';
            }
            if (empty($criteria)) {
                $criteria = 'cat.' . ($issue['source_type'] ?? 'general');
            }

            foreach (explode(',', $criteria ?? '') as $t) {
                $t = trim($t);
                if ($t) {
                    $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                    if (!isset($seenCodesPerTag[$t][$issue['code']])) {
                        $seenCodesPerTag[$t][$issue['code']] = true;
                        $uniqueTagCounts[$t] = ($uniqueTagCounts[$t] ?? 0) + 1;
                    }
                }
            }
        }

        return $this->scoringService->calculateScore([
            'total_pages' => 1,
            'issue_breakdown' => json_encode($tagCounts),
            'unique_breakdown' => json_encode($uniqueTagCounts),
            'site_wide_issues' => 0
        ], $targetVersion, $targetLevel, $engine);
    }

    /**
     * Calculate the point impact (gain) of resolving an issue or specific instance on a page.
     */
    public function calculatePageIssueImpact(
        int $pageId, 
        string $code, 
        ?int $issueId = null,
        string $targetVersion = '2.2',
        string $targetLevel = 'AA',
        ?string $engine = null
    ): float {
        $current = $this->calculatePageScore($pageId, null, null, false, $targetVersion, $targetLevel, $engine);
        $simulated = $this->calculatePageScore($pageId, $code, $issueId, false, $targetVersion, $targetLevel, $engine);
        $curScore = $current['score_raw'] ?? $current['score'];
        $simScore = $simulated['score_raw'] ?? $simulated['score'];
        $gain = $simScore - $curScore;
        if ($gain > 0 && $gain < 0.1) {
            $gain = 0.1;
        }
        return round(max(0, $gain), 1);
    }

    /**
     * Calculate page-level remediation lift and potential gains.
     */
    public function calculatePageRemediationMetrics(int $pageId): array {
        $current = $this->calculatePageScore($pageId, null, null, false);
        $baseline = $this->calculatePageScore($pageId, null, null, true);

        $currentScore = $current['score'];
        $baselineScore = $baseline['score'];
        $pointsSaved = round(max(0, $currentScore - $baselineScore), 1);
        $pointsToGain = max(0, 100 - $currentScore);

        $stmtRem = $this->pdo->prepare("SELECT COUNT(*) FROM issues WHERE page_id = ? AND status NOT IN ('active', 'needs_review') AND code NOT LIKE 'METRIC_%'");
        $stmtRem->execute([$pageId]);
        $remediatedCount = (int)$stmtRem->fetchColumn();

        return [
            'current_score' => $currentScore,
            'baseline_score' => $baselineScore,
            'points_saved' => $pointsSaved,
            'points_to_gain' => $pointsToGain,
            'potential_score' => 100,
            'remediated_count' => $remediatedCount
        ];
    }

    /**
     * Calculate site-wide score impacts (lifts) for multiple issue codes in a single query pass.
     * 
     * @param int $siteId
     * @param array $codes List of issue codes.
     * @param string $targetVersion
     * @param string $targetLevel
     * @param string|null $engine
     * @return array [code => float_lift]
     */
    public function calculateSiteIssuesImpacts(
        int $siteId,
        array $codes,
        string $targetVersion = '2.2',
        string $targetLevel = 'AA',
        ?string $engine = null
    ): array {
        $results = [];
        foreach ($codes as $code) {
            $results[$code] = 0.0;
        }
        if (empty($codes)) return $results;

        $engineClause = "";
        $urlFilter = ($engine === 'heuristic' || $engine === 'heuristics' || $engine === 'journey' || $engine === 'neurodivergence') ? "1=1" : "p.url NOT LIKE 'JOURNEY:%'";

        if ($engine && !in_array($engine, ['issues', 'overview'])) {
            $eMap = [
                'static' => "i.source_type IN ('static', 'axe')",
                'neurodivergence' => "i.source_type = 'neurodivergence'",
                'coga' => "i.source_type = 'coga'",
                'content' => "i.source_type = 'content'",
                'metadata' => "i.source_type = 'metadata'",
                'heuristics' => "i.source_type = 'heuristic'",
                'heuristic' => "i.source_type = 'heuristic'",
                'values' => "i.source_type = 'values'",
                'insights' => "(i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse'))",
                'ux' => "i.source_type = 'ux'"
            ];
            if (isset($eMap[$engine])) {
                $engineClause = "AND " . $eMap[$engine];
            }
        }

        $pageScannedCond = "(p.status = 'scanned' OR (p.status IN ('queued', 'processing') AND p.last_checked IS NOT NULL))";

        $stmtPages = $this->pdo->prepare("SELECT COUNT(*) FROM pages p WHERE p.site_id = ? AND $pageScannedCond AND $urlFilter");
        $stmtPages->execute([$siteId]);
        $totalPages = (int)$stmtPages->fetchColumn();
        if ($totalPages <= 0) $totalPages = 1;

        $stmtAll = $this->pdo->prepare("
            SELECT i.wcag_criteria, i.code, i.message, i.source_type
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND $pageScannedCond AND $urlFilter $engineClause
            AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
        ");
        $stmtAll->execute([$siteId]);
        $rows = $stmtAll->fetchAll(PDO::FETCH_ASSOC);

        $tagCountsCur = [];
        $uniqueTagCountsCur = [];
        $seenCur = [];
        $codeCounts = [];

        foreach ($rows as $row) {
            $c = $row['code'];
            $codeCounts[$c] = ($codeCounts[$c] ?? 0) + 1;

            $criteria = $row['wcag_criteria'];
            if ($c === 'focus-occlusion' && empty($criteria)) {
                $criteria = 'wcag2411,wcag2aa';
            }
            if (empty($criteria)) {
                $criteria = 'cat.' . ($row['source_type'] ?? 'general');
            }

            $tags = explode(',', $criteria ?? '');
            $sig = $c . '|' . $row['message'];

            foreach ($tags as $t) {
                $t = trim($t);
                if (!$t) continue;

                $tagCountsCur[$t] = ($tagCountsCur[$t] ?? 0) + 1;
                if (!isset($seenCur[$t][$sig])) {
                    $seenCur[$t][$sig] = true;
                    $uniqueTagCountsCur[$t] = ($uniqueTagCountsCur[$t] ?? 0) + 1;
                }
            }
        }

        $current = $this->scoringService->calculateScore([
            'total_pages' => $totalPages,
            'issue_breakdown' => json_encode($tagCountsCur),
            'unique_breakdown' => json_encode($uniqueTagCountsCur),
            'site_wide_issues' => 0
        ], $targetVersion, $targetLevel, $engine);
        $curScore = $current['score_raw'] ?? $current['score'];

        foreach ($codes as $code) {
            if (empty($codeCounts[$code])) {
                $results[$code] = 0.0;
                continue;
            }

            $tagCountsSim = [];
            $uniqueTagCountsSim = [];
            $seenSim = [];

            foreach ($rows as $row) {
                if ($row['code'] === $code) continue;

                $criteria = $row['wcag_criteria'];
                if ($row['code'] === 'focus-occlusion' && empty($criteria)) {
                    $criteria = 'wcag2411,wcag2aa';
                }
                if (empty($criteria)) {
                    $criteria = 'cat.' . ($row['source_type'] ?? 'general');
                }

                $tags = explode(',', $criteria ?? '');
                $sig = $row['code'] . '|' . $row['message'];

                foreach ($tags as $t) {
                    $t = trim($t);
                    if (!$t) continue;

                    $tagCountsSim[$t] = ($tagCountsSim[$t] ?? 0) + 1;
                    if (!isset($seenSim[$t][$sig])) {
                        $seenSim[$t][$sig] = true;
                        $uniqueTagCountsSim[$t] = ($uniqueTagCountsSim[$t] ?? 0) + 1;
                    }
                }
            }

            $simulated = $this->scoringService->calculateScore([
                'total_pages' => $totalPages,
                'issue_breakdown' => json_encode($tagCountsSim),
                'unique_breakdown' => json_encode($uniqueTagCountsSim),
                'site_wide_issues' => 0
            ], $targetVersion, $targetLevel, $engine);
            $simScore = $simulated['score_raw'] ?? $simulated['score'];

            $gain = $simScore - $curScore;
            if ($gain > 0 && $gain < 0.1) {
                $gain = 0.1;
            }
            $results[$code] = round(max(0, $gain), 1);
        }

        return $results;
    }

    /**
     * Calculate the site-wide score impact (lift) of resolving a single issue code for a given engine.
     */
    public function calculateSiteIssueImpact(
        int $siteId,
        string $code,
        string $targetVersion = '2.2',
        string $targetLevel = 'AA',
        ?string $engine = null
    ): float {
        $res = $this->calculateSiteIssuesImpacts($siteId, [$code], $targetVersion, $targetLevel, $engine);
        return $res[$code] ?? 0.0;
    }

    /**
     * Categorize all active site issues automatically by the nature/discipline of the work required.
     *
     * @param int $siteId
     * @return array
     */
    public function getSiteWorkNatureBreakdown(int $siteId): array {
        $stmt = $this->pdo->prepare("
            SELECT i.code, i.type, i.selector, i.page_id, COUNT(*) as count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND (i.status IS NULL OR i.status IN ('active', 'needs_review'))
            GROUP BY i.code, i.type, i.selector, i.page_id
        ");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $categories = [
            'content' => [
                'label' => 'Content & Editorial Work',
                'desc' => 'Image alt text, heading hierarchy, link text clarity, readability, and plain language',
                'description' => 'Image alt text, heading hierarchy, link text clarity, readability, and plain language',
                'icon' => 'bi-file-earmark-text',
                'color' => '#0d6efd',
                'bg' => 'bg-primary',
                'instances' => 0,
                'unique_rules' => [],
                'pages' => []
            ],
            'design' => [
                'label' => 'Design & Visual Styling Work',
                'desc' => 'Color contrast ratios, focus indicator outlines, touch target sizes, and layout reflow',
                'description' => 'Color contrast ratios, focus indicator outlines, touch target sizes, and layout reflow',
                'icon' => 'bi-palette',
                'color' => '#fd7e14',
                'bg' => 'bg-warning',
                'instances' => 0,
                'unique_rules' => [],
                'pages' => []
            ],
            'engineering' => [
                'label' => 'Code & Markup Engineering Work',
                'desc' => 'ARIA states/roles, landmark structure, form control labels, duplicate IDs, and keyboard traps',
                'description' => 'ARIA states/roles, landmark structure, form control labels, duplicate IDs, and keyboard traps',
                'icon' => 'bi-code-slash',
                'color' => '#6f42c1',
                'bg' => 'bg-indigo',
                'instances' => 0,
                'unique_rules' => [],
                'pages' => []
            ],
            'vendor' => [
                'label' => 'Third-Party & Embeds Work',
                'desc' => 'Cookie banners, analytics widgets, external iframes, and vendor scripts',
                'description' => 'Cookie banners, analytics widgets, external iframes, and vendor scripts',
                'icon' => 'bi-plugin',
                'color' => '#6c757d',
                'bg' => 'bg-secondary',
                'instances' => 0,
                'unique_rules' => [],
                'pages' => []
            ]
        ];

        $patternPages = [];
        $patternInstances = [];

        foreach ($rows as $row) {
            $code = strtolower($row['code'] ?? '');
            $selector = $row['selector'] ?? '';
            $pageId = (int)$row['page_id'];
            $cnt = (int)$row['count'];
            $key = $code . '|' . $selector;

            if (!isset($patternPages[$key])) {
                $patternPages[$key] = [];
                $patternInstances[$key] = 0;
            }
            $patternPages[$key][$pageId] = true;
            $patternInstances[$key] += $cnt;

            if (
                str_starts_with($code, 'coga-') || 
                str_starts_with($code, 'content-') || 
                str_starts_with($code, 'readability-') ||
                str_starts_with($code, 'sentiment-') ||
                in_array($code, ['image-alt', 'image-redundant-alt', 'link-name', 'heading-order', 'empty-heading', 'p-as-heading', 'label-title-only', 'document-title', 'html-has-lang', 'valid-lang'])
            ) {
                $cat = 'content';
            } elseif (
                str_contains($code, 'contrast') ||
                str_contains($code, 'target-size') ||
                str_contains($code, 'focus') ||
                str_contains($code, 'motion') ||
                in_array($code, ['link-in-text-block', 'orientation', 'reflow', 'text-spacing'])
            ) {
                $cat = 'design';
            } elseif (
                str_starts_with($code, 'cookie-') ||
                str_starts_with($code, 'tracker') ||
                str_contains($code, 'vendor') ||
                str_contains($code, 'iframe')
            ) {
                $cat = 'vendor';
            } else {
                $cat = 'engineering';
            }

            $categories[$cat]['instances'] += $cnt;
            $categories[$cat]['unique_rules'][$code] = true;
            $categories[$cat]['pages'][$pageId] = true;
        }

        $templateInstances = 0;
        $pageInstances = 0;
        $totalInstances = 0;

        foreach ($patternInstances as $key => $instCount) {
            $totalInstances += $instCount;
            $parts = explode('|', $key);
            $sel = $parts[1] ?? '';
            if (count($patternPages[$key]) >= 2 && !empty($sel)) {
                $templateInstances += $instCount;
            } else {
                $pageInstances += $instCount;
            }
        }

        $resultCategories = [];
        foreach ($categories as $key => $cat) {
            $cat['unique_types'] = count($cat['unique_rules']);
            $cat['unique_count'] = count($cat['unique_rules']);
            $cat['pages_affected'] = count($cat['pages']);
            unset($cat['unique_rules'], $cat['pages']);
            $cat['percent'] = $totalInstances > 0 ? round(($cat['instances'] / $totalInstances) * 100, 1) : 0;
            $resultCategories[$key] = $cat;
        }

        return [
            'total_instances' => $totalInstances,
            'template_instances' => $templateInstances,
            'template_percent' => $totalInstances > 0 ? round(($templateInstances / $totalInstances) * 100, 1) : 0,
            'page_instances' => $pageInstances,
            'page_percent' => $totalInstances > 0 ? round(($pageInstances / $totalInstances) * 100, 1) : 0,
            'categories' => $resultCategories
        ];
    }
}
