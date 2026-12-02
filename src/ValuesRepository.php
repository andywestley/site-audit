<?php
namespace App;

use PDO;

class ValuesRepository {
    private $db;
    private $pdo;

    public function __construct(Database $db) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
    }

    public function getValuesIssues(int $siteId, string $sort = 'total_count', string $dir = 'DESC'): array {
        $orderSql = ($sort === 'code') ? 'i.code' : 'total_count';
        $dirSql = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';

        $stmt = $this->pdo->prepare("
            SELECT i.code, MIN(i.message) as message, i.wcag_criteria, COUNT(i.id) as total_count, COUNT(DISTINCT p.id) as page_count
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND i.source_type = 'values' AND i.code NOT LIKE 'METRIC_%' AND i.status IN ('active', 'needs_review')
            GROUP BY i.code, i.wcag_criteria 
            ORDER BY $orderSql $dirSql
        ");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPagesWithValuesMetrics(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT id, url, status, values_metrics FROM pages WHERE site_id = ? AND values_metrics IS NOT NULL");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSitePages(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT id, url, status, values_metrics FROM pages WHERE site_id = ?");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getOccurrenceIssues(int $pageId, string $valueTarget, string $fallbackCode): array {
        $formattedValue = preg_replace('/\s+/', '-', strtolower(trim($valueTarget)));
        
        $stmt = $this->pdo->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND (code LIKE ? OR code = ?) AND status IN ('active', 'needs_review')");
        $stmt->execute([$pageId, 'brand-value-' . $formattedValue . '%', $fallbackCode]);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($issues)) {
            $stmt = $this->pdo->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND (code = 'brand-value-value' OR message LIKE ?) AND status IN ('active', 'needs_review')");
            $stmt->execute([$pageId, '%(' . trim($valueTarget) . ')%']);
            $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($issues)) {
            $stmt = $this->pdo->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND status IN ('active', 'needs_review') LIMIT 50");
            $stmt->execute([$pageId]);
            $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return $issues;
    }

    public function getPageValuesMetrics(int $pageId): ?string {
        $stmt = $this->pdo->prepare("SELECT values_metrics FROM pages WHERE id = ?");
        $stmt->execute([$pageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row['values_metrics'] : null;
    }

    public function getLiveOccurrenceCounts(int $siteId, string $valueTarget, string $fallbackCode): array {
        $formattedValue = preg_replace('/\s+/', '-', strtolower(trim($valueTarget)));
        $likePattern = 'brand-value-' . $formattedValue . '%';

        $stmt = $this->pdo->prepare("
            SELECT i.page_id, i.type, COUNT(i.id) as cnt
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ? AND i.source_type = 'values' AND (i.code LIKE ? OR i.code = ?) AND i.status IN ('active', 'needs_review')
            GROUP BY i.page_id, i.type
        ");
        $stmt->execute([$siteId, $likePattern, $fallbackCode]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $counts = [];
        foreach ($rows as $row) {
            $pid = (int)$row['page_id'];
            if (!isset($counts[$pid])) {
                $counts[$pid] = ['core' => 0, 'expanded' => 0];
            }
            if ($row['type'] === 'recommendation') {
                $counts[$pid]['expanded'] += (int)$row['cnt'];
            } else {
                $counts[$pid]['core'] += (int)$row['cnt'];
            }
        }
        return $counts;
    }
}
