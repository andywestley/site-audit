<?php
namespace App;

use PDO;

class ReportRepository {
    private $pdo;

    private $tagMapping = [
        'wcag2a' => 'WCAG 2.2 Level A',
        'wcag2aa' => 'WCAG 2.2 Level AA',
        'wcag21a' => 'WCAG 2.1 Level A',
        'wcag21aa' => 'WCAG 2.1 Level AA',
        'wcag22a' => 'WCAG 2.2 Level A',
        'wcag22aa' => 'WCAG 2.2 Level AA',
        'best-practice' => 'Best Practices',
        'section508' => 'Section 508',
        'cat.color' => 'Category: Color',
        'cat.text-alternatives' => 'Category: Text Alternatives',
        'cat.forms' => 'Category: Forms',
        'cat.keyboard' => 'Category: Keyboard'
    ];

    public function __construct(Database $db) {
        $this->pdo = $db->getPdo();
    }

    public function getSite(int $siteId): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM sites WHERE id = ?");
        $stmt->execute([$siteId]);
        $site = $stmt->fetch(PDO::FETCH_ASSOC);
        return $site ?: null;
    }

    public function getUniqueWcagTags(int $siteId): array {
        $sql = "
            SELECT DISTINCT i.wcag_criteria 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ?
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
        sort($rawTags);
        
        $formatted = [];
        foreach ($rawTags as $t) {
            $label = $t;
            
            if (str_contains($t, 'wcag')) {
                $ver = '2.2';
                if (str_contains($t, '20')) $ver = '2.0';
                if (str_contains($t, '21')) $ver = '2.1';
                // if (str_contains($t, '22')) $ver = '2.2'; // Already default
                
                if (str_ends_with($t, 'aaa')) $label = "WCAG $ver AAA";
                elseif (str_ends_with($t, 'aa')) $label = "WCAG $ver AA";
                elseif (str_ends_with($t, 'a')) $label = "WCAG $ver A";
                else continue;
                
            } elseif ($t === 'best-practice') {
                $label = 'Best Practice';
            } elseif ($t === 'section508') {
                $label = 'Section 508';
            } elseif ($t === 'review-item') {
                $label = 'Needs Review';
            } else {
                continue;
            }
            
            $formatted[] = ['value' => $t, 'label' => $label];
        }
        
        usort($formatted, fn($a, $b) => strcmp($a['label'], $b['label']));
        
        return $formatted;
    }

    public function getSiteViolations(int $siteId, $wcagFilter = null): array {
        $sql = "
            SELECT i.code, i.message, i.wcag_criteria, COUNT(*) as total_count, COUNT(DISTINCT i.page_id) as page_count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? 
        ";
        
        $params = [$siteId];

        if ($wcagFilter) {
            // Handle array or comma-separated string
            if (is_string($wcagFilter)) {
                $wcagFilter = explode(',', $wcagFilter);
            }
            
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

        $sql .= "
            GROUP BY i.code 
            ORDER BY total_count DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSitePages(int $siteId, string $filter = 'scannable'): array {
        // Use subqueries to strict ensure 1 row per page (prevents join duplication)
        $sql = "SELECT p.*, 
                (SELECT COUNT(*) FROM issues i WHERE i.page_id = p.id) as issue_count,
                (SELECT GROUP_CONCAT(wcag_criteria) FROM issues i WHERE i.page_id = p.id) as all_tags
                FROM pages p 
                WHERE p.site_id = ? ";

        if ($filter === 'scannable') {
            $sql .= " AND p.status != 'excluded' AND p.status != 'error' AND p.status != 'unscannable'";
        }
        
        // No GROUP BY needed with subqueries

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

    public function getPageIssuesSummary(int $pageId, ?string $wcagFilter = null): array {
        $sql = "SELECT * FROM issues WHERE page_id = ?";
        $params = [$pageId];

        if ($wcagFilter) {
            $sql .= " AND wcag_criteria LIKE ?";
            $params[] = "%$wcagFilter%";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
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
            SELECT MAX(p.id) as id, p.url, COUNT(i.id) as instance_count
            FROM pages p
            JOIN issues i ON p.id = i.page_id
            WHERE p.site_id = ? AND i.code = ?
            GROUP BY p.url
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

    // --- History & Trends ---

    public function getSiteHistory(int $siteId, int $limit = 30): array {
        $stmt = $this->pdo->prepare("
            SELECT * FROM site_stats_history 
            WHERE site_id = ? 
            ORDER BY recorded_at ASC 
            LIMIT ?
        ");
        $stmt->execute([$siteId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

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
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM site_stats_history 
            WHERE site_id = ? AND date(recorded_at) = date('now')
        ");
        $stmt->execute([$siteId]);
        return $stmt->fetchColumn() > 0;
    }

    // Live Snapshot for real-time score
    public function getLiveSnapshot(int $siteId): array {
        // 1. Calculate Totals
        // Get Total Pages
        $stmtPage = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND status = 'scanned'");
        $stmtPage->execute([$siteId]);
        $total_pages = (int)$stmtPage->fetchColumn();

        // Get Total Issues
        $stmtIssue = $this->pdo->prepare("
            SELECT COUNT(i.id) 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.status = 'scanned'
        ");
        $stmtIssue->execute([$siteId]);
        $total_issues = (int)$stmtIssue->fetchColumn();

        // 2. Breakdown by Tag (for correct weighting)
        $stmt2 = $this->pdo->prepare("
            SELECT i.wcag_criteria 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.status = 'scanned'
        ");
        $stmt2->execute([$siteId]);
        $rows = $stmt2->fetchAll(PDO::FETCH_COLUMN);

        $tagCounts = [];
        foreach ($rows as $criteria) {
            if (!$criteria) continue;
            foreach (explode(',', $criteria) as $tag) {
                $t = trim($tag);
                if ($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
            }
        }

        // 3. Calculate Site-Wide Issues
        $site_wide_issues = 0;
        if ($total_pages > 0) {
            // Get counts of each issue code across pages
            $stmtSW = $this->pdo->prepare("
                SELECT i.code, COUNT(DISTINCT i.page_id) as p_count 
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                WHERE p.site_id = ? AND p.status = 'scanned'
                GROUP BY i.code
            ");
            $stmtSW->execute([$siteId]);
            $issueCounts = $stmtSW->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($issueCounts as $ic) {
                if ($ic['p_count'] == $total_pages) {
                    $site_wide_issues++;
                }
            }
        }

        return [
            'total_issues' => $total_issues,
            'total_pages' => $total_pages,
            'issue_breakdown' => json_encode($tagCounts),
            'site_wide_issues' => $site_wide_issues,
            'recorded_at' => date('Y-m-d H:i:s')
        ];
    }
    
    public function captureSiteSnapshot(int $siteId): void {
        $snapshot = $this->getLiveSnapshot($siteId);

        // Insert Snapshot
        $stmt = $this->pdo->prepare("
            INSERT INTO site_stats_history 
            (site_id, total_issues, total_pages, site_wide_issues, issue_breakdown) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $siteId, 
            $snapshot['total_issues'], 
            $snapshot['total_pages'], 
            $snapshot['site_wide_issues'], 
            $snapshot['issue_breakdown']
        ]);
    }

    public function getLastScanTime(int $siteId): ?string {
        $stmt = $this->pdo->prepare("SELECT MAX(last_checked) FROM pages WHERE site_id = ?");
        $stmt->execute([$siteId]);
        return $stmt->fetchColumn();
    }

    public function calculateScore(array $snapshot): array {
        if (!$snapshot || ($snapshot['total_pages'] ?? 0) <= 0) {
            return ['score' => 0, 'density' => 0, 'weighted' => 0];
        }
    
        $bd = json_decode($snapshot['issue_breakdown'] ?? '{}', true);
        if (!is_array($bd)) $bd = [];

        // Helper to robustly sum versions (2.0, 2.1, 2.2)
        // We can just access the keys directly if we know the worker stores them as 'wcag2a', 'wcag21a' etc.
        // Or strictly sum known keys.
        
        $countA = ($bd['wcag2a']??0) + ($bd['wcag21a']??0) + ($bd['wcag22a']??0);
        $countAA = ($bd['wcag2aa']??0) + ($bd['wcag21aa']??0) + ($bd['wcag22aa']??0);
        $countAAA = ($bd['wcag2aaa']??0) + ($bd['wcag21aaa']??0) + ($bd['wcag22aaa']??0);
        $countBP = $bd['best-practice'] ?? 0;
        $countReview = $bd['review-item'] ?? 0;
        $count508 = $bd['section508'] ?? 0;
    
        // Weights
        $wA = 3.0;
        $wAA = 1.5;
        $wAAA = 0.5;
        $wBP = 0.1;
        $wReview = 0.1;
        
        $weightedCount = 
            ($countA * $wA) + 
            ($countAA * $wAA) + 
            ($countAAA * $wAAA) + 
            ($countBP * $wBP) + 
            ($countReview * $wReview);
            
        // Fallback
        if ($weightedCount == 0 && ($snapshot['total_issues']??0) > 0) {
            $weightedCount = $snapshot['total_issues'] * 1.5;
        }
        
        $density = $weightedCount / $snapshot['total_pages'];
        
        // Scoring Formula
        $score = max(0, min(100, round(100 - ($density * 6))));
        
        return [
            'score' => $score,
            'density' => $density,
            'weighted' => $weightedCount,
            'counts' => [
                'A' => $countA,
                'AA' => $countAA,
                'AAA' => $countAAA,
                '508' => $count508,
                'BP' => $countBP,
                'Review' => $countReview
            ]
        ];
    }
}
