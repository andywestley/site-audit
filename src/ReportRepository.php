<?php
namespace App;

use PDO;

class ReportRepository {
    private $pdo;

    // Cached mapping from DB
    private $tagMapping = null;
    
    // Cache definitions to avoid repeated DB calls
    private $wcagDefinitions = null;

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
        // Fetch used tags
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
        
        // Fetch Definitions from DB
        $defs = $this->getWcagDefinitions();
        $defMap = [];
        foreach ($defs as $d) {
            $defMap[$d['id']] = $d['name']; // Map ID -> Name
        }

        $formatted = [];
        foreach ($rawTags as $t) {
            $label = $t;
            
            // 1. Try DB Match
            if (isset($defMap[$t])) {
                $label = $defMap[$t];
            } 
            // 2. Fallback for specific WCAG tags "wcag111" -> "WCAG 2.2 Level A" (Approx)
            elseif (str_contains($t, 'wcag')) {
                // If it's a specific SC like wcag111, maybe we don't want it in the filter list? 
                // Or map it to something generic?
                // The dashboard filter usually wants generic tags "wcag2a", not "wcag111".
                // Keep the heuristic for now if DB miss, OR skip it.
                // Given the new "Unifying Labels" goal, let's rely on DB or generic fallback.
                
                 $ver = '2.2';
                 if (str_contains($t, '20')) $ver = '2.0';
                 if (str_contains($t, '21')) $ver = '2.1';
                 
                 if (str_ends_with($t, 'aaa')) $label = "WCAG $ver AAA";
                 elseif (str_ends_with($t, 'aa')) $label = "WCAG $ver AA";
                 elseif (str_ends_with($t, 'a')) $label = "WCAG $ver A";
                 else continue; // Skip unknown specific tags logic if not in DB?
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
            WHERE p.site_id = ? AND p.url NOT LIKE 'JOURNEY:%' 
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
            GROUP BY i.code, i.message 
            ORDER BY total_count DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // System-wide Fix: Prepend Criteria to Message
        foreach ($rows as &$row) {
             $criteriaRef = $this->mapIssueToCriteria($row['wcag_criteria'] ?? '');
             if (!empty($criteriaRef)) {
                 $id = reset($criteriaRef);
                 // Format: "WCAG 1.1.1" or "Section 508" or "Best Practice" or "Needs Review"
                 // If ID starts with number, assume WCAG.
                 if (is_numeric($id[0])) $prefix = "WCAG $id";
                 else $prefix = $id; 
                 
                 // Check if already prefixed. We check identifying start of string.
                 $currentMsg = $row['message'];
                 // If the message definitely doesn't start with the prefix, add it.
                 // We use a loose check for common prefixes to avoid double stamping "Best Practice: Best Practice..."
                 // But simpler: Check if message starts with "$prefix:" or just "$prefix"
                 if (!str_starts_with($currentMsg, $prefix)) {
                      // Avoid "Best Practice: Best practice for..." duplication if the message text itself mimics the category
                      $row['message'] = "$prefix: " . $row['message']; 
                 }
             }
        }
        
        return $rows;
    }

    public function getJourneyViolations(int $siteId, $wcagFilter = null): array {
        // Mirror logic of getSiteViolations but for JOURNEY:% URLs
        $sql = "
            SELECT i.code, i.message, i.wcag_criteria, COUNT(*) as total_count, COUNT(DISTINCT i.page_id) as journey_count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.url LIKE 'JOURNEY:%' 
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

        $sql .= "
            GROUP BY i.code, i.message 
            ORDER BY total_count DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Apply Message Prefix logic for consistency
        foreach ($rows as &$row) {
             $criteriaRef = $this->mapIssueToCriteria($row['wcag_criteria'] ?? '');
             if (!empty($criteriaRef)) {
                 $id = reset($criteriaRef);
                 if (is_numeric($id[0])) $prefix = "WCAG $id";
                 else $prefix = $id; 
                 
                 $currentMsg = $row['message'];
                 if (!str_starts_with($currentMsg, $prefix)) {
                      $row['message'] = "$prefix: " . $row['message']; 
                 }
             }
        }
        
        return $rows;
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
        
        $sql .= " AND p.url NOT LIKE 'JOURNEY:%' ";
        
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
            WHERE p.site_id = ? AND i.code = ? AND p.url NOT LIKE 'JOURNEY:%'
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
            SELECT * FROM (
                SELECT * FROM site_stats_history 
                WHERE site_id = ? 
                ORDER BY recorded_at DESC 
                LIMIT ?
            ) sub
            ORDER BY recorded_at ASC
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
        $stmtPage = $this->pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND status = 'scanned' AND url NOT LIKE 'JOURNEY:%'");
        $stmtPage->execute([$siteId]);
        $total_pages = (int)$stmtPage->fetchColumn();

        // Get Total Issues
        $stmtIssue = $this->pdo->prepare("
            SELECT COUNT(i.id) 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.status = 'scanned' AND p.url NOT LIKE 'JOURNEY:%'
        ");
        $stmtIssue->execute([$siteId]);
        $total_issues = (int)$stmtIssue->fetchColumn();

        // 2. Breakdown by Tag (for correct weighting)
        $stmt2 = $this->pdo->prepare("
            SELECT i.wcag_criteria 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.status = 'scanned' AND p.url NOT LIKE 'JOURNEY:%'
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

        // 3. Calculate Site-Wide Issues & Unique Breakdown
        $site_wide_issues = 0;
        $uniqueTagCounts = []; // Store unique counts per tag
        
        // Fetch all issues to calculate unique breakdown strictly
        // We need (wcag_criteria, code, message)
        $stmtAll = $this->pdo->prepare("
             SELECT i.wcag_criteria, i.code, i.message
             FROM issues i 
             JOIN pages p ON i.page_id = p.id 
             WHERE p.site_id = ? AND p.status = 'scanned' AND p.url NOT LIKE 'JOURNEY:%'
        ");
        $stmtAll->execute([$siteId]);
        $rowsAll = $stmtAll->fetchAll(PDO::FETCH_ASSOC);

        $uniqueTracker = []; // [tag][code+message] = boolean

        foreach ($rowsAll as $row) {
            $tags = explode(',', $row['wcag_criteria'] ?? '');
            $signature = $row['code'] . '|' . $row['message'];
            
            foreach ($tags as $tag) {
                $t = trim($tag);
                if (!$t) continue;
                
                // Track Unique
                if (!isset($uniqueTracker[$t][$signature])) {
                    $uniqueTracker[$t][$signature] = true;
                    $uniqueTagCounts[$t] = ($uniqueTagCounts[$t] ?? 0) + 1;
                }
            }
        }

        return [
            'total_issues' => $total_issues,
            'total_pages' => $total_pages,
            'issue_breakdown' => json_encode($tagCounts),
            // Unique counts map: {"wcag2aa": 5, "best-practice": 2} (Count of unique Code+Message)
            'unique_breakdown' => json_encode($uniqueTagCounts), // New Field
            'site_wide_issues' => $site_wide_issues,
            'recorded_at' => date('Y-m-d H:i:s')
        ];
    }
    
    public function getLiveJourneySnapshot(int $siteId): array {
        // 1. Calculate Totals
        // Get Total Scanned Journeys
        $stmtPage = $this->pdo->prepare("SELECT COUNT(DISTINCT id) FROM pages WHERE site_id = ? AND status = 'scanned' AND url LIKE 'JOURNEY:%'");
        $stmtPage->execute([$siteId]);
        $total_pages = (int)$stmtPage->fetchColumn(); // Treat Journeys as "Pages" for density

        // Get Total Issues
        $stmtIssue = $this->pdo->prepare("
            SELECT i.wcag_criteria, i.code, i.message
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND p.status = 'scanned' AND p.url LIKE 'JOURNEY:%'
        ");
        $stmtIssue->execute([$siteId]);
        $allIssues = $stmtIssue->fetchAll(PDO::FETCH_ASSOC);
        $total_issues = count($allIssues);

        // 2. Breakdown
        $tagCounts = [];
        $uniqueTagCounts = [];
        
        $uniqueTracker = []; // [tag][code+msg] = true

        foreach ($allIssues as $row) {
             $tags = explode(',', $row['wcag_criteria'] ?? '');
             $signature = $row['code'] . '|' . $row['message'];
             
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
        }

        return [
            'total_issues' => $total_issues,
            'total_pages' => $total_pages,
            'issue_breakdown' => json_encode($tagCounts),
            'unique_breakdown' => json_encode($uniqueTagCounts),
            'site_wide_issues' => 0, // Not relevant for journeys usually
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


    
    public function calculateUnifiedScore(array $staticStats, array $interactiveStats): array {
        $sScore = $staticStats['score'];
        $iScore = $interactiveStats['score'];
        
        // Check if Journeys exist (if total_pages/journeys > 0)
        // interactiveStats might be empty or 0 pages.
        $hasJourneys = ($interactiveStats['total_pages'] ?? 0) > 0;
        
        if (!$hasJourneys) {
            return [
                'score' => $sScore,
                'label' => 'Static Only',
                'static_score' => $sScore,
                'interactive_score' => null
            ];
        }
        
        // Composite Calculation
        // 80% Static, 20% Interactive
        $composite = ($sScore * 0.8) + ($iScore * 0.2);
        
        // Critical Path Safety Valve
        // If Interactive Score < 40 (Critical Fail), Cap Overall at 60.
        if ($iScore < 40) {
            $composite = min($composite, 60);
            $label = 'Capped (Critical Journey Fail)';
        } else {
            $label = 'Composite';
        }
        
        return [
            'score' => round($composite),
            'label' => $label,
            'static_score' => $sScore,
            'interactive_score' => $iScore
        ];
    }

    public function calculateScore(array $snapshot): array {
        if (!$snapshot || ($snapshot['total_pages'] ?? 0) <= 0) {
            return [
                'score' => 0, 
                'breakdown' => ['compliance' => 0, 'best_practice' => 0, 'excellence' => 0],
                'counts' => ['A'=>0,'AA'=>0,'AAA'=>0,'508'=>0,'BP'=>0,'Review'=>0],
                'total_pages' => 0
            ];
        }

        $bd = json_decode($snapshot['issue_breakdown'] ?? '{}', true);
        if (!is_array($bd)) $bd = [];
        
        // Unique Breakdown (New Feature)
        $uniqueBd = isset($snapshot['unique_breakdown']) ? json_decode($snapshot['unique_breakdown'], true) : $bd; // Fallback to total if unique missing
        if (!is_array($uniqueBd)) $uniqueBd = $bd;

        // 1. Consolidate Counts (Total vs Unique)
        // Helper to sum tags
        $sumTags = fn($arr, $tags) => array_sum(array_map(fn($t) => $arr[$t]??0, $tags));
        
        $tagsA = ['wcag2a', 'wcag21a', 'wcag22a'];
        $tagsAA = ['wcag2aa', 'wcag21aa', 'wcag22aa'];
        $tagsAAA = ['wcag2aaa', 'wcag21aaa', 'wcag22aaa'];
        // others
        
        $totalA = $sumTags($bd, $tagsA);
        $totalAA = $sumTags($bd, $tagsAA);
        $totalAAA = $sumTags($bd, $tagsAAA);
        $total508 = $bd['section508'] ?? 0;
        
        $uniqueA = $sumTags($uniqueBd, $tagsA);
        $uniqueAA = $sumTags($uniqueBd, $tagsAA);
        // ... etc (Actually we need unique for everything for formula)
        
        $countA = $totalA; // For UI display, we still show totals usually? Or unique? User asked for unique separate.
        // For the Score Formula, we calculate Effective Density.
        
        $totalPages = $snapshot['total_pages'];
        
        // --- SCORE COMPONENT 1: ISSUE DENSITY (60%) ---
        // Formula: Effective Errors = (Unique * 0.8) + (Total * 0.2)
        // We sum effective errors across categories with Weights.
        
        $calcEffective = function($total, $unique, $weight) {
            $effCount = ($unique * 0.8) + ($total * 0.2);
            return $effCount * $weight;
        };

        $wA = 3.0; $wAA = 2.0; $w508 = 2.0;
        
        $effA = $calcEffective($totalA, $uniqueA, $wA);
        $effAA = $calcEffective($totalAA, $uniqueAA, $wAA);
        $eff508 = $calcEffective($total508, ($uniqueBd['section508']??0), $w508);
        
        $totalEffectiveErrors = $effA + $effAA + $eff508;
        $density = $totalEffectiveErrors / $totalPages;
        
        // Decay K=5 (5 weighted effective errors per page = 50% score)
        $kDensity = 5; 
        $densityScore = $density > 0 ? (100 / (1 + ($density / $kDensity))) : 100;

        // --- SCORE COMPONENT 2: CRITERIA BREADTH (20%) ---
        // Penalty for % of WCAG criteria failed.
        // Baseline: 50 success criteria.
        // Count how many keys in uniqueBd are WCAG related and > 0.
        
        $uniqueCriteriaCount = 0;
        foreach ($uniqueBd as $tag => $cnt) {
             if ($cnt > 0 && (str_contains($tag, 'wcag') || $tag === 'section508')) {
                 $uniqueCriteriaCount++;
             }
        }
        // Baseline
        $baseline = 50; 
        $breadthPenalty = ($uniqueCriteriaCount / $baseline) * 100; // % of criteria failed
        $breadthScore = max(0, 100 - $breadthPenalty);

        // --- SCORE COMPONENT 3: EXCELLENCE (20%) ---
        // Bonus for Best Practice / AAA
        // Weighted effective counts again
        $effAAA = $calcEffective($totalAAA, $uniqueAAA, 1.0);
        $effBP = $calcEffective(($bd['best-practice']??0), ($uniqueBd['best-practice']??0), 0.5);
        
        // We want a score that starts low and builds up? Or starts high and penalized?
        // Usually Excellence is a bonus. Let's say: 
        // 100 * (1 / (1 + Density))? 
        // Or simple: 100 if Density is LOW? 
        // Let's stick to the "inverse penalty" pattern: Score 100 means "No missed opportunities". 
        // Wait, "Excellence" usually means presence of good things? 
        // Actually, accessibility checkers usually penalize "Bad Practices". "Best Practice" violations effectively.
        
        $effExcellence = $effAAA + $effBP;
        $excDensity = $effExcellence / $totalPages;
        $kExc = 15;
        $excScore = $excDensity > 0 ? (100 / (1 + ($excDensity / $kExc))) : 100;

        // FINAL WEIGHTS
        $finalScore = ($densityScore * 0.60) + ($breadthScore * 0.20) + ($excScore * 0.20);
        $finalScore = round($finalScore);

        return [
            'score' => $finalScore,
            'breakdown' => [
                'compliance' => round($densityScore),
                'breadth' => round($breadthScore),
                'excellence' => round($excScore)
            ],
            'counts' => [
                'A' => $totalA,
                'AA' => $totalAA,
                'AAA' => $totalAAA,
                '508' => $total508,
                'BP' => $bd['best-practice']??0,
                'Review' => $bd['review-item']??0
            ],
            'unique_counts' => [ // Pass back for UI if needed
                'A' => $uniqueA,
                'AA' => $uniqueAA
            ],
            'total_pages' => $totalPages
        ];
    }
    
    // --- Journey Stats ---

    public function getJourneyHistory(int $siteId, int $limit = 30): array {
        $stmt = $this->pdo->prepare("
            SELECT * FROM (
                SELECT * FROM journey_stats_history 
                WHERE site_id = ? 
                ORDER BY recorded_at DESC 
                LIMIT ?
            ) sub
            ORDER BY recorded_at ASC
        ");
        $stmt->execute([$siteId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // --- Journey Logic Helpers (moved from site.php) ---

    public function queueJourneyScan(int $siteId, int $journeyId): void {
        $jUrl = "JOURNEY:" . $journeyId;
        
        // Upsert page if missing
        $stmtPage = $this->pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, 'queued')");
        $stmtPage->execute([$siteId, $jUrl]);
        
        // Reset status
        $stmtUpd = $this->pdo->prepare("UPDATE pages SET status = 'queued', last_checked = NULL WHERE url = ? AND site_id = ?");
        $stmtUpd->execute([$jUrl, $siteId]);
    }

    public function getJourneyRunStats(int $siteId, int $journeyId): ?array {
        $url = "JOURNEY:" . $journeyId;
        
        $stmtPage = $this->pdo->prepare("SELECT id, last_checked, status FROM pages WHERE url = ? AND site_id = ?");
        $stmtPage->execute([$url, $siteId]);
        $pageRow = $stmtPage->fetch(PDO::FETCH_ASSOC);

        if (!$pageRow) return null;

        // Base Data
        $data = [
            'id' => $pageRow['id'],
            'status' => $pageRow['status'],
            'last_checked' => $pageRow['last_checked'],
            'score' => 0,
            'counts' => []
        ];

        // If scannable/scanned, fetch issues
        if ($pageRow['status'] !== 'queued') {
            $stmtIssues = $this->pdo->prepare("SELECT wcag_criteria FROM issues WHERE page_id = ?");
            $stmtIssues->execute([$pageRow['id']]);
            $issues = $stmtIssues->fetchAll(PDO::FETCH_COLUMN);

            $tagCounts = [];
            foreach ($issues as $criteria) {
                foreach(explode(',', $criteria ?? '') as $t) {
                    $t = trim($t);
                    if($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                }
            }
            
            // Calculate Score (Single Page context)
            $stats = $this->calculateScore([
                'total_pages' => 1,
                'issue_breakdown' => json_encode($tagCounts),
                'site_wide_issues' => 0
            ]);
            
            $data['score'] = $stats['score'];
            $data['counts'] = $stats['counts']; // A, AA, etc
        }
        
        return $data;
    }
    
    public function captureJourneySnapshot(int $siteId): void {
        // 1. Calculate Journey Totals (Live)
        $stmt = $this->pdo->prepare("
            SELECT i.wcag_criteria, p.url 
            FROM pages p 
            JOIN issues i ON p.id = i.page_id 
            WHERE p.site_id = ? AND p.status = 'scanned' AND p.url LIKE 'JOURNEY:%'
        ");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $totalIssues = 0;
        $tagCounts = [];
        foreach ($rows as $r) {
            $totalIssues++;
            $tags = explode(',', $r['wcag_criteria'] ?? '');
            foreach ($tags as $t) {
                $t = trim($t);
                if ($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
            }
        }
        
        // Count Journeys Scanned (via Pages)
        $stmtCnt = $this->pdo->prepare("SELECT COUNT(DISTINCT id) FROM pages WHERE site_id = ? AND status = 'scanned' AND url LIKE 'JOURNEY:%'");
        $stmtCnt->execute([$siteId]);
        $totalJourneys = (int)$stmtCnt->fetchColumn();

        // Count Total Steps (Approx from user_journeys or simpler approach)
        // For accurate history, we should fetch UserJourneys as logic in worker.
        $stmtSteps = $this->pdo->prepare("SELECT steps FROM user_journeys WHERE site_id = ?");
        $stmtSteps->execute([$siteId]);
        $jRows = $stmtSteps->fetchAll(PDO::FETCH_ASSOC);
        
        $totalSteps = 0;
        foreach ($jRows as $j) {
            $s = json_decode($j['steps'] ?? '[]', true);
            if(is_array($s)) $totalSteps += count($s);
        }
        // Note: This counts ALL steps defined, not just scanned ones. Acceptable for high-level metric.

        // Insert
        $sql = "INSERT INTO journey_stats_history (site_id, total_issues, total_journeys, total_steps, issue_breakdown) VALUES (?, ?, ?, ?, ?)";
        $stmtIns = $this->pdo->prepare($sql);
        $stmtIns->execute([$siteId, $totalIssues, $totalJourneys, $totalSteps, json_encode($tagCounts)]);
    }
    // --- WCAG & Helper Methods ---

    public function getWcagDefinitions(): array {
        if ($this->wcagDefinitions !== null) return $this->wcagDefinitions;
        
        // Try Fetch from DB
        try {
            $stmt = $this->pdo->query("SELECT * FROM wcag_definitions");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->wcagDefinitions = $rows ?: [];
        } catch (\PDOException $e) {
            // Table might not exist if migration failed/not run
            $this->wcagDefinitions = []; 
        }
        return $this->wcagDefinitions;
    }

    public function mapIssueToCriteria(string $wcagCriteriaString): array {
        $tags = explode(',', $wcagCriteriaString);
        $found = [];
        
        foreach ($tags as $t) {
            $t = trim($t);
            // Axe tag mapping: wcag111 -> 1.1.1
            if (preg_match('/^wcag(\d)(\d)(\d)$/', $t, $m)) {
                 $id = "{$m[1]}.{$m[2]}.{$m[3]}";
                 $found[] = $id; // Will become "WCAG X.X.X"
            }
            // Section 508
            elseif (str_starts_with($t, 'section508')) {
                 $found[] = 'Section 508';
            }
            // Best Practice
            elseif ($t === 'best-practice') {
                 $found[] = 'Best Practice';
            }
            // Needs Review (Common Axe tag)
            elseif ($t === 'review-item') {
                 $found[] = 'Needs Review';
            }
            // ACT Rules
            elseif (str_starts_with($t, 'act')) {
                 $found[] = 'ACT Rule';
            }
            // Experimental
            elseif ($t === 'experimental') {
                 $found[] = 'Experimental';
            }
        }
        return array_unique($found);
    }
    
    // --- Export Logic Moved from scripts ---
    
    public function getIssuesWithLocations(int $siteId): array {
        // Fetch Issue Data joined with URLs
        $sql = "
            SELECT 
                i.code, 
                i.message, 
                i.wcag_criteria,
                p.url, 
                count(*) as instance_count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND i.type='error' AND p.url NOT LIKE 'JOURNEY:%' 
            GROUP BY i.code, i.message, p.url, i.wcag_criteria
            ORDER BY i.code, p.url
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId]);
        $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Aggregation Logic (Code + Message)
        $aggregated = [];
        foreach ($rawRows as $r) {
            // Sanitize here too if we want safe data out of Repo? 
            // Or keep repo returning raw data. Repository usually returns raw data.
            // But we need to group by Message. If message varies by whitespace, we might have issues.
            // Let's stick to strict grouping.
            
            $key = $r['code'] . '|' . $r['message'];
            
            if (!isset($aggregated[$key])) {
                $aggregated[$key] = [
                    'code' => $r['code'],
                    'message' => $r['message'],
                    'wcag_raw' => $r['wcag_criteria'],
                    'urls' => [],
                    'total_instances' => 0
                ];
            }
            
            if (!in_array($r['url'], $aggregated[$key]['urls'])) {
                $aggregated[$key]['urls'][] = $r['url'];
            }
            $aggregated[$key]['total_instances'] += $r['instance_count'];
        }
        
        // Final formatting of location text
        $result = [];
        foreach ($aggregated as $i) {
            // Map Criteria
            $ids = $this->mapIssueToCriteria($i['wcag_raw']);
            $i['criterion'] = implode(', ', $ids); // e.g. "1.1.1, 1.2.1"
            
            // Format URL text
            $count = count($i['urls']);
            if ($count === 0) $txt = "Unknown location";
            elseif ($count === 1) $txt = '<a href="'.$i['urls'][0].'">'.$i['urls'][0].'</a>';
            elseif ($count <= 5) {
                 // Convert URLs to links
                 $links = array_map(fn($u) => '<a href="'.$u.'">'.$u.'</a>', $i['urls']);
                 $txt = implode(', ', $links);
            }
            else $txt = '<a href="'.$i['urls'][0].'">'.$i['urls'][0].'</a> and ' . ($count - 1) . ' other pages';
            
            $i['location_text'] = $txt;
            $i['location_text'] = $txt;
            
            // System-wide Fix: Prepend Criteria to Message
            // System-wide Fix: Prepend Criteria to Message
            if (!empty($ids)) {
                 $id = reset($ids); // Get first ID
                 if ($id) {
                     // If ID starts with number, assume WCAG.
                     if (is_numeric($id[0])) $prefix = "WCAG $id";
                     else $prefix = $id;
    
                     if (!str_starts_with($i['message'], $prefix)) {
                         $i['message'] = "$prefix: " . $i['message'];
                     }
                 }
            }

            $result[] = $i;
        }
        
        return $result;
    }

    public function getPriorityIssues(int $siteId, int $limit = 5): array {
        $sql = "SELECT message, code, count(distinct page_id) as page_count, count(*) as total_count 
                FROM issues i 
                JOIN pages p ON i.page_id = p.id 
                WHERE p.site_id = ? AND i.type = 'error' AND p.url NOT LIKE 'JOURNEY:%' 
                GROUP BY message, code 
                ORDER BY page_count DESC, total_count DESC 
                LIMIT ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAllIssuesIterator(int $siteId): \PDOStatement {
        $sql = "SELECT p.url, i.type, i.code, i.message, i.selector, i.context, i.wcag_criteria
                FROM issues i
                JOIN pages p ON i.page_id = p.id
                WHERE p.site_id = ? AND p.url NOT LIKE 'JOURNEY:%'
                ORDER BY p.url, i.type, i.code";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId]);
        return $stmt;
    }

    public function getAggregatedIssues(int $siteId): array {
        $sql = "
            SELECT 
                i.code as wcag_criteria,
                i.message as issue_description,
                count(distinct i.page_id) as affected_pages_count,
                CASE WHEN i.type = 'error' THEN 'Fail' ELSE 'Warning' END as status
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ? AND p.url NOT LIKE 'JOURNEY:%'
            GROUP BY i.code, i.message
            ORDER BY status, i.code
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
