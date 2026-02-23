<?php
namespace App;

use PDO;

/**
 * Facade Repository that delegates to domain-specific Repositories/Services.
 * Keeps consumers (site.php, etc) working without change.
 */
class ReportRepository {
    private $pdo;
    private $statsRepo;
    private $violationRepo;
    private $pageRepo;
    public $scoringService;

    public function __construct(Database $db) {
        $this->pdo = $db->getPdo();
        
        $this->scoringService = new ScoringService();
        $this->statsRepo = new StatsRepository($this->pdo);
        $this->violationRepo = new ViolationRepository($this->pdo);
        $this->pageRepo = new PageRepository($this->pdo);
    }
    
    // --- Delegation Methods ---

    public function getSite(int $siteId): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM sites WHERE id = ?");
        $stmt->execute([$siteId]);
        $site = $stmt->fetch(PDO::FETCH_ASSOC);
        return $site ?: null;
    }

    public function getUniqueWcagTags(int $siteId): array {
        return $this->violationRepo->getUniqueWcagTags($siteId);
    }

    public function getSiteViolations(int $siteId, $wcagFilter = null): array {
        return $this->violationRepo->getStaticViolations($siteId, $wcagFilter);
    }

    public function getStaticViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getStaticViolations($siteId, $wcagFilter, $sort, $dir);
    }
    
    public function getAllViolations(int $siteId, $wcagFilter = null, string $sort = 'total_count', string $dir = 'DESC'): array {
        return $this->violationRepo->getAllViolations($siteId, $wcagFilter, $sort, $dir);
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
    
    public function getIssuesWithLocations(int $siteId): array {
        return $this->violationRepo->getIssuesWithLocations($siteId);
    }
    
    public function getAggregatedIssues(int $siteId): array {
        // Used by Markdown export
        // Map fields to match template: status, wcag_criteria, issue_description, affected_pages_count
        $rows = $this->violationRepo->getSiteViolations($siteId);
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
        $all = $this->violationRepo->getSiteViolations($siteId);
        return array_slice($all, 0, $limit);
    }
    
    public function getAllIssuesIterator(int $siteId) {
        return $this->violationRepo->getAllIssuesIterator($siteId);
    }

    public function getSitePages(int $siteId, string $filter = 'scannable', ?int $limit = null, ?int $offset = null, string $sort = 'url', string $dir = 'ASC', ?string $search = null, bool $includeJourneys = true): array {
        return $this->pageRepo->getSitePages($siteId, $filter, $limit, $offset, $sort, $dir, $search, $includeJourneys);
    }

    public function getPage(int $pageId): ?array {
        return $this->pageRepo->getPage($pageId);
    }

    public function getPageIssuesSummary(int $pageId, ?string $wcagFilter = null): array {
        return $this->violationRepo->getPageIssuesSummary($pageId, $wcagFilter);
    }

    public function getIssueInstances(int $pageId, string $code): array {
        return $this->violationRepo->getIssueInstances($pageId, $code);
    }

    public function getPagesWithViolation(int $siteId, string $code, bool $includeJourneys = false): array {
        return $this->violationRepo->getPagesWithViolation($siteId, $code, $includeJourneys);
    }

    public function getPagesWithLighthouse(int $siteId): array {
        return $this->violationRepo->getPagesWithLighthouse($siteId);
    }
    
    public function getIssueMessage(string $code): string {
        return $this->violationRepo->getIssueMessage($code);
    }

    public function getSiteHistory(int $siteId, string $sourceType = 'static', int $limit = 30): array {
        return $this->statsRepo->getSiteHistory($siteId, $sourceType, $limit);
    }
    
    public function getJourneyHistory(int $siteId, int $limit = 30): array {
        return $this->statsRepo->getJourneyHistory($siteId, $limit);
    }

    public function getLatestSnapshot(int $siteId): ?array {
        return $this->statsRepo->getLatestSnapshot($siteId);
    }

    public function hasSnapshotToday(int $siteId): bool {
        return $this->statsRepo->hasSnapshotToday($siteId);
    }

    public function getLiveSnapshot(int $siteId): array {
        return $this->statsRepo->getLiveSnapshot($siteId, 'static');
    }

    public function getLiveHeuristicSnapshot(int $siteId): array {
        return $this->statsRepo->getLiveHeuristicSnapshot($siteId);
    }
    
    public function getLiveJourneySnapshot(int $siteId): array {
        return $this->statsRepo->getLiveJourneySnapshot($siteId);
    }

    public function captureSiteSnapshot(int $siteId): void {
        // Need to pass data from live to capture? 
        // StatsRepo::captureSiteSnapshot expects data relative to how it was designed.
        // Original: `captureSiteSnapshot($id)` did both fetch and insert.
        // New: `captureSiteSnapshot($id, $data)` inserts. 
        // Let's check StatsRepository definition.
        // I defined it as `captureSiteSnapshot(int, array)`. 
        // So we need to fetch first.
        $snapshot = $this->statsRepo->getLiveSnapshot($siteId);
        $this->statsRepo->captureSiteSnapshot($siteId, $snapshot);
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

    public function calculateUnifiedScore(array $staticStats, array $heuristicStats, array $journeyStats): array {
        return $this->scoringService->calculateUnifiedScore($staticStats, $heuristicStats, $journeyStats);
    }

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

        return $this->scoringService->calculateScore($snapshot, $targetVersion, $targetLevel);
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
    public function getPageScanHistory(int $pageId, int $limit = 30): array {
        return $this->statsRepo->getPageScanHistory($pageId, $limit);
    }

    public function getAveragePageScanDuration(int $pageId): float {
        return $this->statsRepo->getAveragePageScanDuration($pageId);
    }

    public function getSiteScanDurationHistory(int $siteId, string $mode = 'pages', int $limit = 30): array {
        return $this->statsRepo->getSiteScanDurationHistory($siteId, $mode, $limit);
    }
}
