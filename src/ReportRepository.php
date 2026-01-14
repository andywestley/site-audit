<?php
namespace App;

use PDO;

class ReportRepository {
    private $pdo;

    public function __construct(Database $db) {
        $this->pdo = $db->getPdo();
    }

    public function getSite(int $siteId): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM sites WHERE id = ?");
        $stmt->execute([$siteId]);
        $site = $stmt->fetch(PDO::FETCH_ASSOC);
        return $site ?: null;
    }

    public function getSiteViolations(int $siteId): array {
        $stmt = $this->pdo->prepare("
            SELECT i.code, i.message, i.wcag_criteria, COUNT(*) as total_count, COUNT(DISTINCT i.page_id) as page_count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? 
            GROUP BY i.code 
            ORDER BY total_count DESC
        ");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSitePages(int $siteId, string $filter = 'scannable'): array {
        $sql = "SELECT p.*, COUNT(i.id) as issue_count 
                FROM pages p 
                LEFT JOIN issues i ON p.id = i.page_id 
                WHERE p.site_id = ? ";

        if ($filter === 'scannable') {
            $sql .= " AND p.status != 'excluded' AND p.status != 'error' AND p.status != 'unscannable'";
        }

        $sql .= " GROUP BY p.id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPage(int $pageId): ?array {
        $stmt = $this->pdo->prepare("SELECT p.*, s.name as site_name, s.id as site_id FROM pages p JOIN sites s ON p.site_id = s.id WHERE p.id = ?");
        $stmt->execute([$pageId]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        return $page ?: null;
    }

    public function getPageIssuesSummary(int $pageId): array {
        $stmt = $this->pdo->prepare("SELECT * FROM issues WHERE page_id = ?");
        $stmt->execute([$pageId]);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Grouping logic (same as was in page.php)
        $grouped = [];
        foreach ($issues as $i) {
            $code = $i['code'];
            if (!isset($grouped[$code])) {
                $grouped[$code] = [
                    'code' => $code,
                    'message' => $i['message'],
                    'type' => $i['type'],
                    'wcag' => $i['wcag_criteria'],
                    'count' => 0
                ];
            }
            $grouped[$code]['count']++;
        }
        
        // Return indexed array for easy iteration
        return array_values($grouped);
    }

    public function getIssueInstances(int $pageId, string $code): array {
        $stmt = $this->pdo->prepare("SELECT * FROM issues WHERE page_id = ? AND code = ?");
        $stmt->execute([$pageId, $code]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPagesWithViolation(int $siteId, string $code): array {
        $stmt = $this->pdo->prepare("
            SELECT p.*, COUNT(i.id) as instance_count
            FROM pages p
            JOIN issues i ON p.id = i.page_id
            WHERE p.site_id = ? AND i.code = ?
            GROUP BY p.id
            ORDER BY instance_count DESC
        ");
        $stmt->execute([$siteId, $code]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getIssueMessage(string $code): string {
        $stmt = $this->pdo->prepare("SELECT message FROM issues WHERE code = ? LIMIT 1");
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['message'] ?? $code;
    }
}
