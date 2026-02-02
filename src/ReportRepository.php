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
    private $scoringService;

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
        return $this->violationRepo->getSiteViolations($siteId, $wcagFilter);
    }

    public function getJourneyViolations(int $siteId, $wcagFilter = null): array {
        return $this->violationRepo->getJourneyViolations($siteId, $wcagFilter);
    }

    public function getSitePages(int $siteId, string $filter = 'scannable'): array {
        return $this->pageRepo->getSitePages($siteId, $filter);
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

    public function getPagesWithViolation(int $siteId, string $code): array {
        return $this->violationRepo->getPagesWithViolation($siteId, $code);
    }
    
    public function getIssueMessage(string $code): string {
        return $this->violationRepo->getIssueMessage($code);
    }

    public function getSiteHistory(int $siteId, int $limit = 30): array {
        return $this->statsRepo->getSiteHistory($siteId, $limit);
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
        return $this->statsRepo->getLiveSnapshot($siteId);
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

    public function calculateUnifiedScore(array $staticStats, array $interactiveStats): array {
        return $this->scoringService->calculateUnifiedScore($staticStats, $interactiveStats);
    }

    public function calculateScore(array $snapshot): array {
        return $this->scoringService->calculateScore($snapshot);
    }
    
    // --- Helper Proxy ---
    public function mapIssueToCriteria(string $wcagCriteriaString): array {
        return $this->violationRepo->mapIssueToCriteria($wcagCriteriaString);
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
}
