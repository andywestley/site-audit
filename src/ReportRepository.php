<?php
/**
 * @file ReportRepository.php
 * @description Facade Repository that delegates to domain-specific Repositories/Services.
 * Part of the modular 3-layer architecture: Repositories (Data) -> Controllers (Logic) -> Views (UI).
 * 
 * @package Site Audit\Repositories
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

use PDO;

/**
 * Main Report Repository (Facade)
 */
class ReportRepository {
    /** @var \PDO The database connection. */
    private $pdo;
    /** @var \App\Database The database wrapper. */
    private $db;
    /** @var StatsRepository */
    private $statsRepo;
    /** @var ViolationRepository */
    private $violationRepo;
    /** @var PageRepository */
    private $pageRepo;
    /** @var ScoringService */
    public $scoringService;
    /** @var RemediationService */
    private $remediationService;
    /** @var TagRepository */
    private $tagRepo;

    /**
     * ReportRepository constructor.
     * 
     * @param Database $db
     */
    public function __construct(Database $db) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
        
        $this->scoringService = new ScoringService();
        $this->statsRepo = new StatsRepository($this->db);
        $this->violationRepo = new ViolationRepository($this->db);
        $this->pageRepo = new PageRepository($this->db);
        $this->remediationService = new RemediationService();
        $this->tagRepo = new TagRepository($this->db);
    }

    public function getViolationRepository(): ViolationRepository {
        return $this->violationRepo;
    }

    public function getTagRepository(): TagRepository {
        return $this->tagRepo;
    }

    public function getStatsRepository(): StatsRepository {
        return $this->statsRepo;
    }
    
    // --- Delegation Methods ---

    /**
     * Get site details by ID.
     * 
     * @param int $siteId
     * @return array|null
     */
    public function getSite(int $siteId): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM sites WHERE id = ?");
        $stmt->execute([$siteId]);
        $val = $stmt->fetch(PDO::FETCH_ASSOC);
        return $val ?: null;
    }

    public function getAllSites(): array {
        $stmt = $this->pdo->query("SELECT * FROM sites");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateSite(int $id, array $data): void {
        $fields = [];
        $values = [];
        foreach ($data as $key => $val) {
            $fields[] = "`$key` = ?";
            $values[] = $val;
        }
        $values[] = $id;

        $sql = "UPDATE sites SET " . implode(", ", $fields) . " WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($values);
    }

    public function updateSiteSchedule(int $id, int $day, string $time): void {
        $stmt = $this->pdo->prepare("UPDATE sites SET scan_day = ?, scan_time = ? WHERE id = ?");
        $stmt->execute([$day, $time, $id]);
    }

    public function updateSiteScheduleWithFrequency(int $id, int $day, string $time, string $frequency): void {
        $stmt = $this->pdo->prepare("UPDATE sites SET scan_day = ?, scan_time = ?, frequency = ? WHERE id = ?");
        $stmt->execute([$day, $time, $frequency, $id]);
    }

    public function getScheduledSites(): array {
        $stmt = $this->pdo->query("
            SELECT id, name, frequency, scan_time, scan_day, last_scan_date, discovery_mode
            FROM sites 
            WHERE enabled = 1 
            AND frequency IN ('daily', 'weekly')
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSiteNames(): array {
        $stmt = $this->pdo->query("SELECT id, name FROM sites");
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function deleteSite(int $id): void {
        $stmt = $this->pdo->prepare("DELETE FROM sites WHERE id = ?");
        $stmt->execute([$id]);
    }

    public function clearSiteSuspension(int $id): void {
        $stmt = $this->pdo->prepare("UPDATE sites SET rate_limited = 0, suspension_reason = NULL WHERE id = ?");
        $stmt->execute([$id]);
    }

    public function getGlobalSetting(string $key): ?string {
        $stmt = $this->pdo->prepare("SELECT value FROM settings WHERE `key` = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : null;
    }

    public function getUniqueWcagTags(int $siteId): array {
        return $this->violationRepo->getUniqueWcagTags($siteId);
    }

    /**
     * Get static violations for a site.
     * 
     * @param int $siteId
     * @param string|null $wcagFilter
     * @return array
     */
    public function getSiteViolations(int $siteId, $wcagFilter = null): array {
        return $this->violationRepo->getStaticViolations($siteId, $wcagFilter);
    }

    public function getStaticViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getStaticViolations($siteId, $wcagFilter, $sort, $dir);
    }
    
    public function getAllViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC', $customTagFilter = null): array {
        return $this->violationRepo->getAllViolations($siteId, $wcagFilter, $sort, $dir, $customTagFilter);
    }

    public function getJourneyViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getJourneyViolations($siteId, $wcagFilter, $sort, $dir);
    }

    public function getHeuristicViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getHeuristicViolations($siteId, $wcagFilter, $sort, $dir);
    }

    public function getInsightsViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getInsightsViolations($siteId, $wcagFilter, $sort, $dir);
    }

    public function getMetadataViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getMetadataViolations($siteId, $wcagFilter, $sort, $dir);
    }

    public function getContentViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getContentViolations($siteId, $wcagFilter, $sort, $dir);
    }

    public function getCogaViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getCogaViolations($siteId, $wcagFilter, $sort, $dir);
    }

    public function getNeurodivergenceViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getNeurodivergenceViolations($siteId, $wcagFilter, $sort, $dir);
    }

    public function getEngineViolations(int $siteId, string $engine, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getEngineViolations($siteId, $engine, $wcagFilter, $sort, $dir);
    }

    public function getLiveValuesSnapshot(int $siteId): array {
        return $this->statsRepo->getLiveValuesSnapshot($siteId);
    }
    
    /**
     * Get all issues with their geographic locations (if available).
     * 
     * @param int $siteId
     * @return array
     */
    public function getIssuesWithLocations(int $siteId): array {
        return $this->violationRepo->getIssuesWithLocations($siteId);
    }
    
    public function getAggregatedIssues(int $siteId): array {
        // Used by Markdown export
        // Map fields to match template: status, wcag_criteria, issue_description, affected_pages_count
        $rows = $this->violationRepo->getStaticViolations($siteId);
        $mapped = [];
        foreach ($rows as $r) {
            $mapped[] = [
                'status' => 'Fail',
                'wcag_criteria' => $r['wcag_criteria'],
                'issue_description' => $r['message'],
                'affected_pages_count' => $r['page_count']
            ];
        }
        return $mapped;
    }
    
    public function getPriorityIssues(int $siteId, int $limit = 5): array {
        $all = $this->violationRepo->getStaticViolations($siteId);
        return array_slice($all, 0, $limit);
    }
    
    public function getSiteWorkNatureBreakdown(int $siteId): array {
        return $this->violationRepo->getSiteWorkNatureBreakdown($siteId);
    }

    public function getSiteTagBreakdown(int $siteId): array {
        return $this->tagRepo->getSiteTagBreakdown($siteId);
    }

    public function getSitePageHealthDistribution(int $siteId): array {
        return $this->pageRepo->getSitePageHealthDistribution($siteId);
    }

    public function getAllIssuesIterator(int $siteId) {
        return $this->violationRepo->getAllIssuesIterator($siteId);
    }

    public function getSitePages(int $siteId, string $filter = 'scannable', ?int $limit = null, ?int $offset = null, string $sort = 'url', string $dir = 'ASC', ?string $search = null, bool $includeJourneys = true): array {
        return $this->pageRepo->getSitePages($siteId, $filter, $limit, $offset, $sort, $dir, $search, $includeJourneys);
    }

    public function getDiscoveredPageIds(int $siteId): array {
        return $this->pageRepo->getDiscoveredPageIds($siteId);
    }

    public function addManualPages(int $siteId, array $rawUrls, bool $queueImmediately = true, int $priority = 10): array {
        return $this->pageRepo->addManualPages($siteId, $rawUrls, $queueImmediately, $priority);
    }

    public function getPage(int $pageId): ?array {
        return $this->pageRepo->getPage($pageId);
    }

    /**
     * Get a summary of issues for a specific page.
     * 
     * @param int $pageId
     * @param string|null $wcagFilter
     * @return array
     */
    public function getPageIssuesSummary(int $pageId, ?string $wcagFilter = null): array {
        return $this->violationRepo->getPageIssuesSummary($pageId, $wcagFilter);
    }

    public function getIssueInstances(int $pageId, string $code): array {
        return $this->violationRepo->getIssueInstances($pageId, $code);
    }

    public function getPageSharedVsUniqueCounts(int $siteId, string $code): array {
        return $this->violationRepo->getPageSharedVsUniqueCounts($siteId, $code);
    }

    public function getSiteTemplateBreakdown(int $siteId, ?array $codes = null): array {
        return $this->violationRepo->getSiteTemplateBreakdown($siteId, $codes);
    }

    public function getPagesWithViolation(int $siteId, string $code, bool $includeJourneys = false): array {
        return $this->violationRepo->getPagesWithViolation($siteId, $code, $includeJourneys);
    }

    public function getRemediatedIssues(int $siteId): array {
        return $this->violationRepo->getRemediatedIssues($siteId);
    }

    public function getPagesWithLighthouse(int $siteId): array {
        return $this->violationRepo->getPagesWithLighthouse($siteId);
    }

    public function getPagesWithMetadata(int $siteId): array {
        return $this->violationRepo->getPagesWithMetadata($siteId);
    }

    public function getPagesWithContent(int $siteId): array {
        return $this->violationRepo->getPagesWithContent($siteId);
    }
    
    public function getIssueMessage(string $code): string {
        return $this->violationRepo->getIssueMessage($code);
    }

    public function calculatePageScore(int $pageId, ?string $excludeCode = null, ?int $excludeIssueId = null, bool $includeRemediated = false, string $targetVersion = '2.2', string $targetLevel = 'AA', ?string $engine = null): array {
        return $this->violationRepo->calculatePageScore($pageId, $excludeCode, $excludeIssueId, $includeRemediated, $targetVersion, $targetLevel, $engine);
    }

    public function calculatePageIssueImpact(int $pageId, string $code, ?int $issueId = null, string $targetVersion = '2.2', string $targetLevel = 'AA', ?string $engine = null): float {
        return $this->violationRepo->calculatePageIssueImpact($pageId, $code, $issueId, $targetVersion, $targetLevel, $engine);
    }

    public function calculatePageRemediationMetrics(int $pageId): array {
        return $this->violationRepo->calculatePageRemediationMetrics($pageId);
    }

    public function calculateSiteIssuesImpacts(int $siteId, array $codes, string $targetVersion = '2.2', string $targetLevel = 'AA', ?string $engine = null): array {
        return $this->violationRepo->calculateSiteIssuesImpacts($siteId, $codes, $targetVersion, $targetLevel, $engine);
    }

    public function calculateSiteIssueImpact(int $siteId, string $code, string $targetVersion = '2.2', string $targetLevel = 'AA', ?string $engine = null): float {
        return $this->violationRepo->calculateSiteIssueImpact($siteId, $code, $targetVersion, $targetLevel, $engine);
    }

    public function getSiteHistory(int $siteId, string $sourceType = 'static', int $limit = 30, ?string $fromDate = null, ?string $toDate = null): array {
        return $this->statsRepo->getSiteHistory($siteId, $sourceType, $limit, $fromDate, $toDate);
    }

    /**
     * Prepares standardized Chart.js time-series data with live snapshot injection.
     *
     * @param int $siteId
     * @param string $engine
     * @param array $currentStats
     * @param int $dashInstances
     * @param int $dashUnique
     * @param string $scoreLabel
     * @param string $primaryColor
     * @param int $limit
     * @return array
     */
    public function getEngineHistoryChartData(
        int $siteId,
        string $engine,
        array $currentStats,
        int $dashInstances,
        int $dashUnique,
        string $scoreLabel = 'Compliance Score',
        string $primaryColor = '#dc3545',
        int $limit = 30
    ): array {
        $historyData = $this->getSiteHistory($siteId, $engine, $limit);
        $chartLabels = [];
        $dataTotal = [];
        $dataScore = [];
        $dataUnique = [];
        $dataPages = [];

        foreach ($historyData as $h) {
            if (empty($h['recorded_at'])) continue;
            $chartLabels[] = date('M d', strtotime($h['recorded_at']));
            $dataTotal[] = (int)($h['total_issues'] ?? 0);
            $dataPages[] = (int)($h['total_pages'] ?? 0);

            $histStats = $this->calculateScore($h);
            $dataScore[] = (int)($histStats['score'] ?? 0);
            $dataUnique[] = (int)($h['total_unique_issues'] ?? 0);
        }

        if (!empty($historyData)) {
            $lastH = end($historyData);
            $lastInstances = (int)($lastH['total_issues'] ?? 0);
            $lastUnique = (int)($lastH['total_unique_issues'] ?? 0);
            $lastScore = (int)($this->calculateScore($lastH)['score'] ?? 0);

            if ($dashInstances !== $lastInstances || $dashUnique !== $lastUnique || ($currentStats['score'] ?? 0) !== $lastScore) {
                $chartLabels[] = 'Live';
                $dataTotal[] = (int)$dashInstances;
                $dataUnique[] = (int)$dashUnique;
                $dataScore[] = (int)($currentStats['score'] ?? 0);
            }
        }

        $chartDatasets = [];
        if (!empty($historyData) || !empty($chartLabels)) {
            $chartDatasets = [
                [
                    'label' => $scoreLabel,
                    'data' => $dataScore,
                    'borderColor' => $primaryColor,
                    'backgroundColor' => 'rgba(220, 53, 69, 0.1)',
                    'tension' => 0.4,
                    'yAxisID' => 'y1',
                    'borderWidth' => 3,
                    'pointRadius' => 0
                ],
                [
                    'label' => 'Total Instances',
                    'data' => $dataTotal,
                    'borderColor' => $primaryColor,
                    'backgroundColor' => 'rgba(220, 53, 69, 0.05)',
                    'tension' => 0.4,
                    'yAxisID' => 'y',
                    'fill' => true
                ],
                [
                    'label' => 'Unique Issues',
                    'data' => $dataUnique,
                    'borderColor' => '#fd7e14',
                    'borderDash' => [5, 5],
                    'tension' => 0.1,
                    'yAxisID' => 'y1'
                ]
            ];
        }

        return [
            'historyData' => $historyData,
            'chartLabels' => $chartLabels,
            'chartDatasets' => $chartDatasets,
            'dataTotal' => $dataTotal,
            'dataScore' => $dataScore,
            'dataUnique' => $dataUnique,
            'dataPages' => $dataPages
        ];
    }
    
    public function getJourneyHistory(int $siteId, int $limit = 30, ?string $fromDate = null, ?string $toDate = null): array {
        return $this->statsRepo->getJourneyHistory($siteId, $limit, $fromDate, $toDate);
    }

    public function getLatestSnapshot(int $siteId): ?array {
        return $this->statsRepo->getLatestSnapshot($siteId);
    }

    public function hasSnapshotToday(int $siteId): bool {
        return $this->statsRepo->hasSnapshotToday($siteId);
    }

    public function getLiveSnapshot(int $siteId, string $sourceType = 'static'): array {
        return $this->statsRepo->getLiveSnapshot($siteId, $sourceType);
    }

    public function getLiveHeuristicSnapshot(int $siteId): array {
        return $this->statsRepo->getLiveHeuristicSnapshot($siteId);
    }
    
    public function getLiveJourneySnapshot(int $siteId): array {
        return $this->statsRepo->getLiveJourneySnapshot($siteId);
    }

    public function getLiveMetadataSnapshot(int $siteId): array {
        return $this->statsRepo->getLiveMetadataSnapshot($siteId);
    }

    public function getLiveContentSnapshot(int $siteId): array {
        return $this->statsRepo->getLiveContentSnapshot($siteId);
    }

    public function getLiveNeurodivergenceSnapshot(int $siteId): array {
        return $this->statsRepo->getLiveNeurodivergenceSnapshot($siteId);
    }

    /**
     * Capture a point-in-time snapshot of site metrics.
     * 
     * @param int $siteId
     * @return void
     */
    public function captureSiteSnapshot(int $siteId): void {
        $site = $this->getSite($siteId);
        if (!$site) return;

        $engines = ['static', 'heuristic', 'insights', 'metadata', 'content', 'neurodivergence'];
        foreach ($engines as $engine) {
            $snapshot = $this->statsRepo->getLiveSnapshot($siteId, $engine);
            if ($snapshot) $this->statsRepo->captureSiteSnapshot($siteId, $snapshot);
        }

        // Values
        if ($site['values_enabled'] ?? false) {
            $snapshot = $this->statsRepo->getLiveValuesSnapshot($siteId);
            $this->statsRepo->captureSiteSnapshot($siteId, $snapshot);
        }

        // Journey uses a separate table currently
        $this->statsRepo->captureJourneySnapshot($siteId);
    }
    
    public function captureJourneySnapshot(int $siteId): void {
        $this->statsRepo->captureJourneySnapshot($siteId);
    }

    public function getLastScanTime(int $siteId): ?string {
        return $this->statsRepo->getLastScanTime($siteId);
    }

    public function getIssueHistory(int $siteId, string $code, int $limit = 30): array {
        return $this->statsRepo->getIssueHistory($siteId, $code, $limit);
    }

    public function getPageIssueHistory(int $pageId, string $code, int $limit = 30): array {
        return $this->statsRepo->getPageIssueHistory($pageId, $code, $limit);
    }

    public function calculateUnifiedScore(array $staticStats, array $heuristicStats, array $journeyStats, array $metadataStats = [], array $contentStats = [], array $insightStats = [], array $valuesStats = [], array $neuroStats = [], array $cogaStats = []): array {
        return $this->scoringService->calculateUnifiedScore($staticStats, $heuristicStats, $journeyStats, $metadataStats, $contentStats, $insightStats, $valuesStats, $neuroStats, $cogaStats);
    }

    /**
     * Calculate score for a snapshot based on site target settings.
     * 
     * @param array $snapshot
     * @return array
     */
    public function calculateScore(array $snapshot): array {
        $siteId = $snapshot['site_id'] ?? null;
        $targetVersion = '2.2';
        $targetLevel = 'AA';

        if ($siteId) {
            $site = $this->getSite($siteId);
            if ($site) {
                $targetVersion = $site['target_version'] ?? '2.2';
                $targetLevel = $site['target_level'] ?? 'AA';
            }
        }

        return $this->scoringService->calculateScore($snapshot, $targetVersion, $targetLevel, $snapshot['source_type'] ?? null);
    }
    
    // --- Helper Proxy ---
    public function mapIssueToCriteria(string $wcagCriteriaString): array {
        return $this->violationRepo->mapIssueToCriteria($wcagCriteriaString);
    }

    public function formatIssueTitle(string $message, string $criteriaStr, string $code = ''): string {
        return $this->violationRepo->enrichMessage($message, $criteriaStr, $code);
    }

    public function isIssueInScope(string $wcagCriteria, string $targetVersion, string $targetLevel): bool {
        $tags = explode(',', $wcagCriteria);
        foreach ($tags as $tag) {
            if ($this->scoringService->classifyTag(trim($tag), $targetVersion, $targetLevel) === 'IN_SCOPE') {
                return true;
            }
        }
        return false;
    }
    
    public function getWcagDefinitions(): array {
        return $this->violationRepo->getWcagDefinitions();
    }
    
    // --- Journey Logic Helper ---
    public function queueJourneyScan(int $siteId, int $journeyId): void {
        $this->pageRepo->queueJourneyScan($siteId, $journeyId);
    }

    public function getJourneyRunStats(int $siteId, int $journeyId): ?array {
        return $this->pageRepo->getJourneyRunStats($siteId, $journeyId);
    }

    public function getSitePageCount(int $siteId, string $filter = 'all', ?string $search = null, bool $includeJourneys = true): int {
        return $this->pageRepo->getSitePageCount($siteId, $filter, $search, $includeJourneys);
    }

    public function getSiteAffectedPageCount(int $siteId): int {
        return $this->statsRepo->getSiteAffectedPageCount($siteId);
    }
    public function getPageScanHistory(int $pageId, int $limit = 30): array {
        return $this->statsRepo->getPageScanHistory($pageId, $limit);
    }

    public function getAveragePageScanDuration(int $pageId): float {
        return $this->statsRepo->getAveragePageScanDuration($pageId);
    }

    public function getSiteScanDurationHistory(int $siteId, string $mode = 'pages', int $limit = 30): array {
        return $this->statsRepo->getSiteScanDurationHistory($siteId, $mode, $limit);
    }

    /**
     * Get enhanced remediation data for an issue.
     */
    public function getRemediationData(string $engine, string $code): ?array {
        return $this->remediationService->getRemediation($engine, $code);
    }

    /**
     * Get active scan progress if running.
     */
    public function getActiveScanProgress(int $siteId): ?array {
        return $this->pageRepo->getActiveScanProgress($siteId);
    }
}
