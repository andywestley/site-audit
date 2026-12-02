<?php
/**
 * @file StatsRepository.php
 * @description Manages historical data, snapshots, and statistical aggregation for sites and pages.
 * Supports real-time scoring via live snapshot generation.
 * @package Site Audit\Repositories
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

use PDO;

/**
 * Statistics and History Repository
 */
class StatsRepository {
    /** @var Database The database wrapper. */
    private $db;
    /** @var \PDO The database connection. */
    private $pdo;

    /**
     * StatsRepository constructor.
     * 
     * @param Database $db
     */
    public function __construct(Database $db) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
    }

    /**
     * Get historical snapshot data for a site.
     * 
     * @param int $siteId
     * @param string $sourceType 'static' or 'heuristic'.
     * @param int $limit
     * @return array
     */
    public function getSiteHistory(int $siteId, string $sourceType = 'static', int $limit = 30, ?string $fromDate = null, ?string $toDate = null): array {
        $where = "site_id = ? AND source_type = ?";
        $params = [$siteId, $sourceType];

        if ($fromDate) {
            $where .= " AND recorded_at >= ?";
            $params[] = $fromDate . ' 00:00:00';
        }
        if ($toDate) {
            $where .= " AND recorded_at <= ?";
            $params[] = $toDate . ' 23:59:59';
        }

        $params[] = $limit;

        $stmt = $this->pdo->prepare("
            SELECT * FROM (
                SELECT * FROM site_stats_history 
                WHERE {$where}
                ORDER BY recorded_at DESC 
                LIMIT ?
            ) sub
            ORDER BY recorded_at ASC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getJourneyHistory(int $siteId, int $limit = 30, ?string $fromDate = null, ?string $toDate = null): array {
        $where = "site_id = ?";
        $params = [$siteId];

        if ($fromDate) {
            $where .= " AND recorded_at >= ?";
            $params[] = $fromDate . ' 00:00:00';
        }
        if ($toDate) {
            $where .= " AND recorded_at <= ?";
            $params[] = $toDate . ' 23:59:59';
        }

        $params[] = $limit;

        $stmt = $this->pdo->prepare("
            SELECT * FROM (
                SELECT * FROM journey_stats_history 
                WHERE {$where}
                ORDER BY recorded_at DESC 
                LIMIT ?
            ) sub
            ORDER BY recorded_at ASC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get the most recent site snapshot.
     * 
     * @param int $siteId
     * @return array|null
     */
    public function getLatestSnapshot(int $siteId): ?array {
        $stmt = $this->pdo->prepare("
            SELECT * FROM site_stats_history 
            WHERE site_id = ? 
            ORDER BY recorded_at DESC 
            LIMIT 1
        ");
        $stmt->execute([$siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function hasSnapshotToday(int $siteId): bool {
        if ($this->db->isMysql()) {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM site_stats_history 
                WHERE site_id = ? AND DATE(recorded_at) = CURDATE()
            ");
        } else {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM site_stats_history 
                WHERE site_id = ? AND date(recorded_at) = date('now')
            ");
        }
        $stmt->execute([$siteId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function getLatestJobIdForPage(int $pageId): ?int {
        $stmt = $this->pdo->prepare("SELECT id FROM scan_history WHERE page_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$pageId]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int)$val : null;
    }
    
    public function getLastScanTime(int $siteId): ?string {
        $stmt = $this->pdo->prepare("SELECT MAX(last_checked) FROM pages WHERE site_id = ?");
        $stmt->execute([$siteId]);
        return $stmt->fetchColumn();
    }

    // Live Snapshot for real-time score
    /**
     * Generate a live snapshot of current site metrics for real-time scoring.
     * 
     * @param int $siteId
     * @param string $sourceType
     * @return array Calculated metrics and issue breakdowns.
     */
    public function getLiveSnapshot(int $siteId, string $sourceType = 'static'): array {
        if ($sourceType === 'neurodivergence') {
            $stmtGlob = $this->pdo->prepare("SELECT value FROM settings WHERE `key` = 'include_neurodivergence_checks'");
            $stmtGlob->execute();
            $globVal = $stmtGlob->fetchColumn();
            $includeNeuroGlobal = ($globVal !== false) ? (int)$globVal : 1;

            $stmtSite = $this->pdo->prepare("SELECT engines_neurodivergence FROM sites WHERE id = ?");
            $stmtSite->execute([$siteId]);
            $siteVal = $stmtSite->fetchColumn();
            $includeNeuroSite = ($siteVal !== false && $siteVal !== null) ? (int)$siteVal : 1;

            if ($includeNeuroGlobal === 0 || $includeNeuroSite === 0) {
                return [
                    'site_id' => $siteId,
                    'source_type' => 'neurodivergence',
                    'total_issues' => 0,
                    'total_pages' => 0,
                    'total_unique_issues' => 0,
                    'issue_breakdown' => json_encode([]),
                    'unique_breakdown' => json_encode([]), 
                    'code_breakdown' => json_encode([]),
                    'site_wide_issues' => 0,
                    'recorded_at' => date('Y-m-d H:i:s')
                ];
            }
        }

        // 1. Calculate Totals
        // Get Total Issues filtered by source_type (Allowing heuristic to include Journey pages)
        $urlFilter = ($sourceType === 'heuristic' || $sourceType === 'journey' || $sourceType === 'neurodivergence') ? "1=1" : "p.url NOT LIKE 'JOURNEY:%'";
        
        switch ($sourceType) {
            case 'static': 
                $engineSql = "i.source_type IN ('static', 'axe') AND IFNULL(s.engines_static, 1) = 1"; break;
            case 'journey': 
                $engineSql = "(i.source_type = 'journey' OR p.url LIKE 'JOURNEY:%') AND IFNULL(s.engines_journey, 1) = 1"; break;
            case 'heuristic': 
                $engineSql = "i.source_type = 'heuristic' AND p.url NOT LIKE 'JOURNEY:%' AND i.code NOT LIKE 'BP.%' AND IFNULL(s.engines_heuristics, 1) = 1"; break;
            case 'insights': 
                $engineSql = "(i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse')) AND IFNULL(s.engines_lighthouse, 1) = 1"; break;
            case 'metadata':
                $engineSql = "i.source_type = 'metadata' AND IFNULL(s.engines_metadata, 1) = 1"; break;
            case 'content':
                $engineSql = "i.source_type = 'content' AND IFNULL(s.engines_content, 1) = 1"; break;
            case 'values':
                $engineSql = "i.source_type = 'values' AND IFNULL(s.values_enabled, 1) = 1"; break;
            case 'neurodivergence':
                $engineSql = "i.source_type = 'neurodivergence'"; break;
            case 'coga':
                $engineSql = "i.source_type = 'coga' AND IFNULL(s.engines_coga, 1) = 1"; break;
            case 'ux':
                $engineSql = "i.source_type = 'ux' AND IFNULL(s.engines_ux, 1) = 1"; break;
            default: $engineSql = "1=1";
        }

        $pageScannedCond = "(p.status = 'scanned' OR (p.status IN ('queued', 'processing') AND p.last_checked IS NOT NULL))";
        $pageDirectScannedCond = "(status = 'scanned' OR (status IN ('queued', 'processing') AND last_checked IS NOT NULL))";

        $stmtIssue = $this->pdo->prepare("
            SELECT COUNT(i.id) 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            JOIN sites s ON p.site_id = s.id
            WHERE p.site_id = ? AND $pageScannedCond AND $urlFilter AND $engineSql
            AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
        ");
        $stmtIssue->execute([$siteId]);
        $total_issues = (int)$stmtIssue->fetchColumn();

        // Total Pages check for existence
        if ($sourceType === 'heuristic') {
            // Reverted: The "Trinity" model implies ALL pages should be subject to heuristic scanning.
            // The previous "dilution" was due to JSDOM fallbacks (missing data), not an algorithmic flaw.
            // Once re-scanned with fixed Puppeteer, static pages will contribute heuristic issues.
            $stmtPage = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND $pageDirectScannedCond");
        } else {
            $stmtPage = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND $pageDirectScannedCond AND url NOT LIKE 'JOURNEY:%'");
        }
        $stmtPage->execute([$siteId]);
        $total_pages = (int)$stmtPage->fetchColumn();

        // Safety for zero division
        if ($total_pages === 0 && $total_issues > 0) {
           $total_pages = 1;
        }

        // If no issues exist, check if the engine was ever actually run
        if ($total_issues === 0) {
            $history = $this->getSiteHistory($siteId, $sourceType, 1);
            if (empty($history)) {
                return [];
            }
        }

        // 3. Calculate Site-Wide Issues & Unique Breakdown
        $site_wide_issues = 0;
        $tagCounts = [];
        $uniqueTagCounts = []; 
        
        $uniqueTracker = []; // [tag][code] = boolean
        $globalUniqueTracker = []; // [code] = boolean
        $affectedPageTracker = [];
        
        // Fetch all issues to calculate unique breakdown strictly
        $stmtAll = $this->pdo->prepare("
             SELECT i.wcag_criteria, i.code, i.message, i.page_id
             FROM issues i 
             JOIN pages p ON i.page_id = p.id 
             JOIN sites s ON p.site_id = s.id
             WHERE p.site_id = ? AND $pageScannedCond AND $urlFilter AND $engineSql
             AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
        ");
        $stmtAll->execute([$siteId]);
        $rowsAll = $stmtAll->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rowsAll as $row) {
            $tags = explode(',', $row['wcag_criteria'] ?? '');
            $signature = $row['code'];
            if (!empty($row['page_id'])) {
                $affectedPageTracker[$row['page_id']] = true;
            }
            
            // For heuristics, we ALSO track the heuristic code itself in the breakdown
            if ($sourceType === 'heuristic') {
                $tags[] = $row['code'];
            }

            foreach ($tags as $tag) {
                $t = trim($tag);
                if (!$t) continue;
                
                // Track Total
                $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                
                // Track Unique
                if (!isset($uniqueTracker[$t][$signature])) {
                    $uniqueTracker[$t][$signature] = true;
                    $uniqueTagCounts[$t] = ($uniqueTagCounts[$t] ?? 0) + 1;
                }
            }

            // Track Global Unique for the engine
            if (!isset($globalUniqueTracker[$signature])) {
                $globalUniqueTracker[$signature] = true;
            }
        }

        $codeCounts = [];
        foreach ($rowsAll as $row) {
            $code = $row['code'];
            $codeCounts[$code] = ($codeCounts[$code] ?? 0) + 1;
        }

        return [
            'site_id' => $siteId,
            'source_type' => $sourceType,
            'total_issues' => $total_issues,
            'total_pages' => $total_pages,
            'pages_affected' => count($affectedPageTracker),
            'total_unique_issues' => count($globalUniqueTracker),
            'issue_breakdown' => json_encode($tagCounts),
            'unique_breakdown' => json_encode($uniqueTagCounts), 
            'code_breakdown' => json_encode($codeCounts),
            'site_wide_issues' => $site_wide_issues,
            'recorded_at' => date('Y-m-d H:i:s')
        ];
    }

    public function getLiveHeuristicSnapshot(int $siteId): array {
        return $this->getLiveSnapshot($siteId, 'heuristic');
    }

    public function getLiveNeurodivergenceSnapshot(int $siteId): array {
        return $this->getLiveSnapshot($siteId, 'neurodivergence');
    }

    public function getLiveMetadataSnapshot(int $siteId): array {
        $pageDirectScannedCond = "(status = 'scanned' OR (status IN ('queued', 'processing') AND last_checked IS NOT NULL))";
        // 1. Calculate Average Score from og_score column
        $stmtScore = $this->pdo->prepare("SELECT AVG(og_score) FROM pages WHERE site_id = ? AND $pageDirectScannedCond AND og_score IS NOT NULL");
        $stmtScore->execute([$siteId]);
        $avgScore = (float)$stmtScore->fetchColumn();

        // 2. Fetch Issues with source_type = 'metadata'
        $snapshot = $this->getLiveSnapshot($siteId, 'metadata');
        $snapshot['average_og_score'] = round($avgScore);
        
        return $snapshot;
    }

    public function getLiveContentSnapshot(int $siteId): array {
        $pageDirectScannedCond = "(status = 'scanned' OR (status IN ('queued', 'processing') AND last_checked IS NOT NULL))";
        // 1. Calculate Aggregate NLP Metrics
        $stmtNLP = $this->pdo->prepare("
            SELECT 
                AVG(content_word_count) as avg_words,
                AVG(content_reading_time) as avg_reading,
                AVG(content_flesch_kincaid) as avg_fk,
                AVG(content_sentiment) as avg_sentiment
            FROM pages 
            WHERE site_id = ? AND $pageDirectScannedCond AND content_word_count IS NOT NULL
        ");
        $stmtNLP->execute([$siteId]);
        $nlp = $stmtNLP->fetch(PDO::FETCH_ASSOC);

        // 2. Fetch Issues with source_type = 'content'
        $snapshot = $this->getLiveSnapshot($siteId, 'content');
        
        // Merge metrics
        $snapshot['metrics'] = [
            'avg_word_count' => (int)$nlp['avg_words'],
            'avg_reading_time' => (int)$nlp['avg_reading'],
            'avg_flesch_kincaid' => (float)$nlp['avg_fk'],
            'avg_sentiment' => (int)$nlp['avg_sentiment']
        ];
        
        return $snapshot;
    }
    
    public function getLiveJourneySnapshot(int $siteId): array {
        $pageScannedCond = "(p.status = 'scanned' OR (p.status IN ('queued', 'processing') AND p.last_checked IS NOT NULL))";
        $pageDirectScannedCond = "(status = 'scanned' OR (status IN ('queued', 'processing') AND last_checked IS NOT NULL))";

        // 1. Calculate Totals
        // Get Total Scanned Journeys
        $stmtPage = $this->pdo->prepare("SELECT COUNT(DISTINCT id) FROM pages WHERE site_id = ? AND $pageDirectScannedCond AND url LIKE 'JOURNEY:%'");
        $stmtPage->execute([$siteId]);
        $total_pages = (int)$stmtPage->fetchColumn(); 

        // Get Total Issues (Include ALL source types on journey pages)
        $stmtIssue = $this->pdo->prepare("
            SELECT i.wcag_criteria, i.code, i.message, i.page_id
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND $pageScannedCond AND p.url LIKE 'JOURNEY:%'
        ");
        $stmtIssue->execute([$siteId]);
        $allIssues = $stmtIssue->fetchAll(PDO::FETCH_ASSOC);
        $total_issues = count($allIssues);

        // 2. Breakdown
        $tagCounts = [];
        $uniqueTagCounts = [];
        $uniqueTracker = []; // [tag][code] = true
        $globalUniqueTracker = []; // [code] = true
        $affectedJourneyTracker = [];

        foreach ($allIssues as $row) {
             $tags = explode(',', $row['wcag_criteria'] ?? '');
             $signature = $row['code'];
             if (!empty($row['page_id'])) {
                 $affectedJourneyTracker[$row['page_id']] = true;
             }
             
             foreach ($tags as $tag) {
                 $t = trim($tag);
                 if (!$t) continue;
                 
                 // Total
                 $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                 
                 // Unique
                 if (!isset($uniqueTracker[$t][$signature])) {
                     $uniqueTracker[$t][$signature] = true;
                     $uniqueTagCounts[$t] = ($uniqueTagCounts[$t] ?? 0) + 1;
                 }
             }

             if (!isset($globalUniqueTracker[$signature])) {
                 $globalUniqueTracker[$signature] = true;
             }
        }

        return [
            'site_id' => $siteId,
            'total_issues' => $total_issues,
            'total_pages' => $total_pages,
            'pages_affected' => count($affectedJourneyTracker),
            'total_unique_issues' => count($globalUniqueTracker),
            'issue_breakdown' => json_encode($tagCounts),
            'unique_breakdown' => json_encode($uniqueTagCounts),
            'site_wide_issues' => 0, 
            'recorded_at' => date('Y-m-d H:i:s')
        ];
    }

    public function getSiteAffectedPageCount(int $siteId): int {
        $pageScannedCond = "(p.status = 'scanned' OR (p.status IN ('queued', 'processing') AND p.last_checked IS NOT NULL))";
        $stmt = $this->pdo->prepare("
            SELECT COUNT(DISTINCT i.page_id) 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? 
              AND $pageScannedCond
              AND p.url NOT LIKE 'JOURNEY:%'
              AND i.status IN ('active', 'needs_review')
              AND i.code NOT LIKE 'METRIC_%'
        ");
        $stmt->execute([$siteId]);
        return (int)$stmt->fetchColumn();
    }

    public function getLiveValuesSnapshot(int $siteId): array {
        $pageDirectScannedCond = "(status = 'scanned' OR (status IN ('queued', 'processing') AND last_checked IS NOT NULL))";
        $stmt = $this->pdo->prepare("SELECT values_metrics FROM pages WHERE site_id = ? AND values_metrics IS NOT NULL AND $pageDirectScannedCond");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $aggregates = [];
        $totalResonatingPages = 0;

        foreach ($rows as $r) {
            $metrics = json_decode($r['values_metrics'], true);
            if (!is_array($metrics)) continue;
            
            $hasResonance = false;
            foreach ($metrics as $valName => $m) {
                if (!isset($aggregates[$valName])) {
                    $aggregates[$valName] = ['total_score' => 0, 'count' => 0, 'total_occurrences' => 0];
                }
                $score = $m['score'] ?? 0;
                $aggregates[$valName]['total_score'] += $score;
                $aggregates[$valName]['count']++;
                $aggregates[$valName]['total_occurrences'] += ($m['occurrences'] ?? 0);
                if ($score > 0) $hasResonance = true;
            }
            if ($hasResonance) $totalResonatingPages++;
        }

        $issueBreakdown = [];
        $uniqueBreakdown = [];
        $totalIssues = 0;

        foreach ($aggregates as $name => &$agg) {
            $agg['avg_score'] = $agg['count'] > 0 ? round($agg['total_score'] / $agg['count'], 1) : 0;
            $issueBreakdown[$name] = $agg['avg_score'];
            $uniqueBreakdown[$name] = $agg['total_occurrences'];
            $totalIssues += $agg['total_occurrences'];
        }

        return [
            // Standard Snapshot Fields
            'site_id' => $siteId,
            'source_type' => 'values',
            'total_issues' => $totalIssues,
            'total_pages' => $totalResonatingPages,
            'pages_affected' => $totalResonatingPages,
            'total_unique_issues' => count($aggregates),
            'site_wide_issues' => 0,
            'issue_breakdown' => json_encode($issueBreakdown),
            'unique_breakdown' => json_encode($uniqueBreakdown),
            'code_breakdown' => json_encode($uniqueBreakdown),
            'recorded_at' => date('Y-m-d H:i:s'),

            // Original Expected Fields
            'aggregates' => $aggregates,
            'total_resonating_pages' => $totalResonatingPages,
            'total_values' => count($aggregates)
        ];
    }

    /**
     * Persist a site snapshot to history.
     * 
     * @param int $siteId
     * @param array $snapshot
     * @return void
     */
    public function captureSiteSnapshot(int $siteId, array $snapshot): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO site_stats_history 
            (site_id, total_issues, total_pages, site_wide_issues, total_unique_issues, issue_breakdown, unique_breakdown, source_type) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $siteId, 
            $snapshot['total_issues'], 
            $snapshot['total_pages'], 
            $snapshot['site_wide_issues'], 
            $snapshot['total_unique_issues'] ?? 0,
            $snapshot['issue_breakdown'],
            $snapshot['unique_breakdown'] ?? null,
            $snapshot['source_type'] ?? 'static'
        ]);

        // Capture specific issue counts for this site
        $this->captureIssueStats($siteId, $snapshot);
    }

    private function captureIssueStats(int $siteId, array $snapshot): void {
        $breakdown = json_decode($snapshot['code_breakdown'] ?? '{}', true);
        if (empty($breakdown)) return;

        $sql = "INSERT INTO issue_stats_history (site_id, issue_code, instance_count, recorded_at) VALUES (?, ?, ?, ?)";
        $stmt = $this->pdo->prepare($sql);
        $now = date('Y-m-d H:i:s');

        foreach ($breakdown as $code => $count) {
            $stmt->execute([$siteId, $code, $count, $now]);
        }
    }

    public function captureJourneySnapshot(int $siteId): void {
        $snapshot = $this->getLiveJourneySnapshot($siteId);
        
        // Count Total Steps (Approx from user_journeys)
        $stmtSteps = $this->pdo->prepare("SELECT steps FROM user_journeys WHERE site_id = ?");
        $stmtSteps->execute([$siteId]);
        $jRows = $stmtSteps->fetchAll(PDO::FETCH_ASSOC);
        
        $totalSteps = 0;
        foreach ($jRows as $j) {
            $s = json_decode($j['steps'] ?? '[]', true);
            if(is_array($s)) $totalSteps += count($s);
        }

        // Insert
        $sql = "INSERT INTO journey_stats_history (site_id, total_issues, total_journeys, total_steps, total_unique_issues, issue_breakdown, unique_breakdown) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmtIns = $this->pdo->prepare($sql);
        $stmtIns->execute([
            $siteId, 
            $snapshot['total_issues'], 
            $snapshot['total_pages'], // total_journeys
            $totalSteps, 
            $snapshot['total_unique_issues'] ?? 0,
            $snapshot['issue_breakdown'],
            $snapshot['unique_breakdown'] ?? null
        ]);
    }

    public function getPageScanHistory(int $pageId, int $limit = 30): array {
        $stmt = $this->pdo->prepare("
            SELECT duration_ms, created_at, error_count, warning_count, success
            FROM scan_history 
            WHERE page_id = ? AND duration_ms IS NOT NULL 
            ORDER BY created_at DESC 
            LIMIT ?
        ");
        $stmt->execute([$pageId, $limit]);
        return array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function getAveragePageScanDuration(int $pageId): float {
        $stmt = $this->pdo->prepare("SELECT AVG(duration_ms) FROM scan_history WHERE page_id = ? AND duration_ms IS NOT NULL AND success = 1");
        $stmt->execute([$pageId]);
        return (float)$stmt->fetchColumn();
    }
    public function getSiteScanDurationHistory(int $siteId, string $mode = 'pages', int $limit = 30): array {
        $urlFilter = ($mode === 'journeys') ? "p.url LIKE 'JOURNEY:%'" : "p.url NOT LIKE 'JOURNEY:%'";
        
        $stmt = $this->pdo->prepare("
            SELECT AVG(CAST(duration_ms AS DECIMAL)) as avg_duration, date(created_at) as scan_date
            FROM scan_history h
            JOIN pages p ON h.page_id = p.id
            WHERE p.site_id = ? AND h.duration_ms IS NOT NULL AND h.success = 1 AND $urlFilter
            GROUP BY date(created_at)
            ORDER BY scan_date DESC
            LIMIT ?
        ");
        $stmt->execute([$siteId, $limit]);
        return array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function getIssueHistory(int $siteId, string $code, int $limit = 30): array {
        $stmt = $this->pdo->prepare("
            SELECT * FROM (
                SELECT instance_count, recorded_at 
                FROM issue_stats_history 
                WHERE site_id = ? AND issue_code = ? 
                ORDER BY recorded_at DESC 
                LIMIT ?
            ) sub
            ORDER BY recorded_at ASC
        ");
        $stmt->execute([$siteId, $code, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPageIssueHistory(int $pageId, string $code, int $limit = 30): array {
        $stmt = $this->pdo->prepare("
            SELECT * FROM (
                SELECT instance_count, recorded_at 
                FROM page_issue_stats_history 
                WHERE page_id = ? AND issue_code = ? 
                ORDER BY recorded_at DESC 
                LIMIT ?
            ) sub
            ORDER BY recorded_at ASC
        ");
        $stmt->execute([$pageId, $code, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getJobDetails(int $id): ?array {
        $stmt = $this->pdo->prepare("
            SELECT sh.*, p.url, p.id as page_id, s.name as site_name, s.id as site_id, p.interactivity_score,
                   (SELECT COUNT(*) FROM issues WHERE page_id = p.id AND status IN ('ignored', 'remediated', 'false_positive', 'fixed', 'dismissed')) as remediated_count,
                   CASE 
                        WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                        ELSE p.url 
                   END as display_url
            FROM scan_history sh
            LEFT JOIN pages p ON sh.page_id = p.id
            LEFT JOIN sites s ON p.site_id = s.id
            LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
            WHERE sh.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        return $job ?: null;
    }
}


