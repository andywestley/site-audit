<?php
/**
 * @file TagRepository.php
 * @description Manages custom issue tags, classification definitions (system & site-scoped),
 * and tagging rules that persist across scans using SHA-256 fingerprints and CSS selectors.
 * 
 * @package Site Audit\Repositories
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

use PDO;

class TagRepository {
    /** @var Database */
    private $db;
    /** @var PDO */
    private $pdo;

    /**
     * TagRepository constructor.
     * 
     * @param Database $db
     */
    public function __construct(Database $db) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
    }

    /**
     * Get all available tags for a given site (combining global system tags and site-specific tags).
     * 
     * @param int|null $siteId
     * @return array
     */
    public function getTagsForSite(?int $siteId): array {
        if ($siteId !== null && $siteId > 0) {
            $stmt = $this->pdo->prepare("
                SELECT * FROM site_custom_tags 
                WHERE site_id IS NULL OR site_id = ? 
                ORDER BY CASE WHEN site_id IS NULL THEN 0 ELSE 1 END, name ASC
            ");
            $stmt->execute([$siteId]);
        } else {
            $stmt = $this->pdo->prepare("
                SELECT * FROM site_custom_tags 
                WHERE site_id IS NULL 
                ORDER BY name ASC
            ");
            $stmt->execute([]);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Get a map of tag slug => tag details for easy lookup.
     * 
     * @param int|null $siteId
     * @return array<string, array>
     */
    public function getTagMap(?int $siteId): array {
        $tags = $this->getTagsForSite($siteId);
        $map = [];
        foreach ($tags as $tag) {
            $map[$tag['slug']] = $tag;
        }
        return $map;
    }

    /**
     * Create a new custom tag.
     * 
     * @param string $name Tag display name.
     * @param string $slug Tag URL/key slug.
     * @param string $color Hex or CSS color code.
     * @param int|null $siteId Site ID (null for system-wide tag).
     * @param string|null $description Optional description.
     * @return int|false ID of the created tag or false on failure.
     */
    public function createTag(string $name, string $slug, string $color, ?int $siteId = null, ?string $description = null) {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $slug), '-'));
        if (empty($slug)) {
            $slug = 'tag-' . substr(md5(uniqid('', true)), 0, 6);
        }
        $name = trim($name);
        if (empty($name)) {
            return false;
        }
        $color = trim($color) ?: '#0d6efd';

        // Check if slug already exists in this scope
        if ($siteId !== null && $siteId > 0) {
            $checkStmt = $this->pdo->prepare("SELECT id FROM site_custom_tags WHERE slug = ? AND (site_id = ? OR site_id IS NULL)");
            $checkStmt->execute([$slug, $siteId]);
        } else {
            $checkStmt = $this->pdo->prepare("SELECT id FROM site_custom_tags WHERE slug = ? AND site_id IS NULL");
            $checkStmt->execute([$slug]);
        }
        $existingId = $checkStmt->fetchColumn();
        if ($existingId) {
            return (int)$existingId;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO site_custom_tags (site_id, name, slug, color, description)
            VALUES (?, ?, ?, ?, ?)
        ");
        $success = $stmt->execute([
            $siteId > 0 ? $siteId : null,
            $name,
            $slug,
            $color,
            $description ?? ''
        ]);

        return $success ? (int)$this->pdo->lastInsertId() : false;
    }

    /**
     * Delete a custom tag definition.
     * 
     * @param int $tagId
     * @param int|null $siteId
     * @return bool
     */
    public function deleteTag(int $tagId, ?int $siteId = null): bool {
        if ($siteId !== null && $siteId > 0) {
            $stmt = $this->pdo->prepare("DELETE FROM site_custom_tags WHERE id = ? AND site_id = ?");
            return $stmt->execute([$tagId, $siteId]);
        }
        $stmt = $this->pdo->prepare("DELETE FROM site_custom_tags WHERE id = ?");
        return $stmt->execute([$tagId]);
    }

    /**
     * Add an issue tagging rule and immediately update matching active issues.
     * 
     * @param array $rule
     * @return bool
     */
    public function addTagRule(array $rule): bool {
        $siteId = (int)($rule['site_id'] ?? 0);
        $tagSlug = trim($rule['tag_slug'] ?? '');
        $scope = $rule['scope'] ?? 'instance'; // instance, page, site
        $matchHash = $rule['match_hash'] ?? '';
        $pageUrl = $rule['page_url'] ?? null;
        $issueCode = $rule['issue_code'] ?? null;
        $cssSelector = !empty($rule['css_selector']) ? trim($rule['css_selector']) : null;
        $userId = $rule['user_id'] ?? null;

        if (!$siteId || !$tagSlug || !$matchHash) {
            return false;
        }

        // 1. Check if rule already exists
        $checkSql = "
            SELECT id FROM issue_tag_rules 
            WHERE site_id = :site_id AND tag_slug = :tag_slug AND scope = :scope AND match_hash = :match_hash
        ";
        $checkParams = [
            ':site_id' => $siteId,
            ':tag_slug' => $tagSlug,
            ':scope' => $scope,
            ':match_hash' => $matchHash
        ];
        if ($cssSelector !== null) {
            $checkSql .= " AND css_selector = :css_selector";
            $checkParams[':css_selector'] = $cssSelector;
        }
        $checkStmt = $this->pdo->prepare($checkSql);
        $checkStmt->execute($checkParams);
        if (!$checkStmt->fetchColumn()) {
            $insertStmt = $this->pdo->prepare("
                INSERT INTO issue_tag_rules (site_id, tag_slug, scope, match_hash, page_url, issue_code, css_selector, user_id)
                VALUES (:site_id, :tag_slug, :scope, :match_hash, :page_url, :issue_code, :css_selector, :user_id)
            ");
            $insertStmt->execute([
                ':site_id' => $siteId,
                ':tag_slug' => $tagSlug,
                ':scope' => $scope,
                ':match_hash' => $matchHash,
                ':page_url' => $pageUrl,
                ':issue_code' => $issueCode,
                ':css_selector' => $cssSelector,
                ':user_id' => $userId
            ]);
        }

        // 2. Synchronously apply to existing issues in database
        $this->applyTagToMatchingIssues($siteId, $tagSlug, $scope, $matchHash, $pageUrl, $issueCode, $cssSelector, $rule['page_id'] ?? null);

        return true;
    }

    /**
     * Remove a tagging rule and remove the tag from matching issues.
     * 
     * @param int $siteId
     * @param string $matchHash
     * @param string $tagSlug
     * @param string|null $scope
     * @return bool
     */
    public function removeTagRule(int $siteId, string $matchHash, string $tagSlug, ?string $scope = null): bool {
        $sql = "DELETE FROM issue_tag_rules WHERE site_id = ? AND match_hash = ? AND tag_slug = ?";
        $params = [$siteId, $matchHash, $tagSlug];
        if ($scope !== null) {
            $sql .= " AND scope = ?";
            $params[] = $scope;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        // Find issues that match and strip the tag
        $findSql = "
            SELECT i.id, i.tags FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ? AND (i.match_hash = ? OR i.tags LIKE ?)
        ";
        $findStmt = $this->pdo->prepare($findSql);
        $findStmt->execute([$siteId, $matchHash, "%$tagSlug%"]);
        $issues = $findStmt->fetchAll(PDO::FETCH_ASSOC);

        $updateStmt = $this->pdo->prepare("UPDATE issues SET tags = ? WHERE id = ?");
        foreach ($issues as $iss) {
            $existing = self::parseTags($iss['tags'] ?? '');
            if (in_array($tagSlug, $existing)) {
                $newTags = array_values(array_diff($existing, [$tagSlug]));
                $newTagStr = !empty($newTags) ? implode(',', $newTags) : null;
                $updateStmt->execute([$newTagStr, $iss['id']]);
            }
        }

        return true;
    }

    /**
     * Helper to parse comma-separated tags into an array.
     * 
     * @param string|null $tagStr
     * @return array
     */
    public static function parseTags(?string $tagStr): array {
        if (!$tagStr) return [];
        $parts = explode(',', $tagStr);
        $clean = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') {
                $clean[] = $p;
            }
        }
        return array_values(array_unique($clean));
    }

    /**
     * Apply tag to matching issues in DB.
     */
    private function applyTagToMatchingIssues(
        int $siteId,
        string $tagSlug,
        string $scope,
        string $matchHash,
        ?string $pageUrl,
        ?string $issueCode,
        ?string $cssSelector,
        ?int $pageId = null
    ): void {
        $issuesSql = "SELECT i.id, i.code, i.selector, i.match_hash, i.tags, i.page_id FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ?";
        $issuesParams = [$siteId];

        if ($scope === 'page' || $scope === 'instance') {
            if (!empty($pageId)) {
                $issuesSql .= " AND i.page_id = ?";
                $issuesParams[] = $pageId;
            } elseif (!empty($pageUrl)) {
                $issuesSql .= " AND p.url = ?";
                $issuesParams[] = $pageUrl;
            }
        }

        if ($scope === 'instance' && empty($cssSelector)) {
            $issuesSql .= " AND i.match_hash = ?";
            $issuesParams[] = $matchHash;
        }

        $stmt = $this->pdo->prepare($issuesSql);
        $stmt->execute($issuesParams);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $updateStmt = $this->pdo->prepare("UPDATE issues SET tags = ? WHERE id = ?");

        foreach ($rows as $row) {
            $shouldTag = false;
            if (!empty($cssSelector)) {
                if (ViolationRepository::matchSelector($row['selector'] ?? '', $cssSelector)) {
                    $shouldTag = true;
                }
            } elseif ($scope === 'instance') {
                if (($row['match_hash'] ?? '') === $matchHash) {
                    $shouldTag = true;
                }
            } elseif ($scope === 'page' || $scope === 'site') {
                if (empty($issueCode) || ($row['match_hash'] ?? '') === $matchHash || ($row['code'] ?? '') === $issueCode) {
                    $shouldTag = true;
                }
            }

            if ($shouldTag) {
                $currentTags = self::parseTags($row['tags'] ?? '');
                if (!in_array($tagSlug, $currentTags)) {
                    $currentTags[] = $tagSlug;
                    $updateStmt->execute([implode(',', $currentTags), $row['id']]);
                }
            }
        }
    }

    /**
     * Get structured rules array for scanner lookup.
     * 
     * @param int $siteId
     * @return array
     */
    public function getSiteTagRules(int $siteId): array {
        $stmt = $this->pdo->prepare("
            SELECT scope, match_hash, page_url, tag_slug, css_selector, issue_code 
            FROM issue_tag_rules 
            WHERE site_id = ?
        ");
        $stmt->execute([$siteId]);

        $rules = [
            'instance' => [],
            'page' => [],
            'site' => [],
            'code' => [
                'site' => [],
                'page' => []
            ],
            'selector' => [
                'instance' => [],
                'page' => [],
                'site' => []
            ]
        ];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $scope = $row['scope'];
            $hash = $row['match_hash'];
            $url = $row['page_url'];
            $tag = $row['tag_slug'];
            $cssSelector = $row['css_selector'];
            $issueCode = $row['issue_code'];

            if (!empty($cssSelector)) {
                if ($scope === 'site') {
                    $rules['selector']['site'][$cssSelector][] = $tag;
                } elseif ($url) {
                    $rules['selector'][$scope][$url][$cssSelector][] = $tag;
                }
            } else {
                if ($scope === 'site') {
                    if ($hash) {
                        $rules['site'][$hash][] = $tag;
                    }
                    if ($issueCode) {
                        $rules['code']['site'][$issueCode][] = $tag;
                    }
                } elseif ($url) {
                    if ($hash) {
                        $rules[$scope][$url][$hash][] = $tag;
                    }
                    if ($issueCode && $scope === 'page') {
                        $rules['code']['page'][$url][$issueCode][] = $tag;
                    }
                }
            }
        }

        return $rules;
    }

    /**
     * Resolve tags for a specific issue occurrence during crawl/scan.
     * 
     * @param array $rules Result of getSiteTagRules
     * @param string $pageUrl
     * @param string $matchHash
     * @param string|null $selector
     * @param string|null $issueCode
     * @return array Unique list of tag slugs
     */
    public static function resolveTagsForOccurrence(array $rules, string $pageUrl, string $matchHash, ?string $selector = null, ?string $issueCode = null): array {
        $assigned = [];

        // 1. Instance match
        if (isset($rules['instance'][$pageUrl][$matchHash])) {
            $assigned = array_merge($assigned, (array)$rules['instance'][$pageUrl][$matchHash]);
        }

        // 2. Page match
        if (isset($rules['page'][$pageUrl][$matchHash])) {
            $assigned = array_merge($assigned, (array)$rules['page'][$pageUrl][$matchHash]);
        }

        // 3. Site match by hash
        if (isset($rules['site'][$matchHash])) {
            $assigned = array_merge($assigned, (array)$rules['site'][$matchHash]);
        }

        // 4. Site / Page match by issue code
        if ($issueCode) {
            if (!empty($rules['code']['site'][$issueCode])) {
                $assigned = array_merge($assigned, (array)$rules['code']['site'][$issueCode]);
            }
            if (!empty($rules['code']['page'][$pageUrl][$issueCode])) {
                $assigned = array_merge($assigned, (array)$rules['code']['page'][$pageUrl][$issueCode]);
            }
        }

        // 5. Selector matches
        if ($selector) {
            // Site-wide selector rules
            if (!empty($rules['selector']['site'])) {
                foreach ($rules['selector']['site'] as $css => $tags) {
                    if (ViolationRepository::matchSelector($selector, $css)) {
                        $assigned = array_merge($assigned, (array)$tags);
                    }
                }
            }
            // Page-scoped selector rules
            if (!empty($rules['selector']['page'][$pageUrl])) {
                foreach ($rules['selector']['page'][$pageUrl] as $css => $tags) {
                    if (ViolationRepository::matchSelector($selector, $css)) {
                        $assigned = array_merge($assigned, (array)$tags);
                    }
                }
            }
        }

        return array_values(array_unique($assigned));
    }

    /**
     * Aggregate tag counts per issue code for the site issues list.
     * 
     * @param int $siteId
     * @return array<string, array<string, int>> Map of issue_code => [tag_slug => count, '_untagged' => count, '_total' => count]
     */
    public function getSiteIssueTagBreakdown(int $siteId): array {
        $stmt = $this->pdo->prepare("
            SELECT i.code, i.tags, COUNT(*) as cnt 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
            GROUP BY i.code, i.tags
        ");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $breakdown = [];
        foreach ($rows as $r) {
            $code = $r['code'];
            $cnt = (int)$r['cnt'];
            if (!isset($breakdown[$code])) {
                $breakdown[$code] = ['_total' => 0, '_untagged' => 0];
            }
            $breakdown[$code]['_total'] += $cnt;

            $tags = self::parseTags($r['tags'] ?? '');
            if (empty($tags)) {
                $breakdown[$code]['_untagged'] += $cnt;
            } else {
                foreach ($tags as $t) {
                    if (!isset($breakdown[$code][$t])) {
                        $breakdown[$code][$t] = 0;
                    }
                    $breakdown[$code][$t] += $cnt;
                }
            }
        }

        return $breakdown;
    }

    /**
     * Aggregate tag counts for issues on a specific page.
     * 
     * @param int $pageId
     * @return array<string, array<string, int>>
     */
    public function getPageIssueTagBreakdown(int $pageId): array {
        $stmt = $this->pdo->prepare("
            SELECT i.code, i.tags, COUNT(*) as cnt 
            FROM issues i 
            WHERE i.page_id = ? AND i.status IN ('active', 'needs_review') AND i.code NOT LIKE 'METRIC_%'
            GROUP BY i.code, i.tags
        ");
        $stmt->execute([$pageId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $breakdown = [];
        foreach ($rows as $r) {
            $code = $r['code'];
            $cnt = (int)$r['cnt'];
            if (!isset($breakdown[$code])) {
                $breakdown[$code] = ['_total' => 0, '_untagged' => 0];
            }
            $breakdown[$code]['_total'] += $cnt;

            $tags = self::parseTags($r['tags'] ?? '');
            if (empty($tags)) {
                $breakdown[$code]['_untagged'] += $cnt;
            } else {
                foreach ($tags as $t) {
                    if (!isset($breakdown[$code][$t])) {
                        $breakdown[$code][$t] = 0;
                    }
                    $breakdown[$code][$t] += $cnt;
                }
            }
        }

        return $breakdown;
    }

    /**
     * Aggregate human-classified tag counts and untagged backlog across the entire site.
     *
     * @param int $siteId
     * @return array
     */
    public function getSiteTagBreakdown(int $siteId): array {
        $tags = $this->getTagsForSite($siteId);
        $tagMap = [];
        foreach ($tags as $t) {
            $tagMap[$t['slug']] = [
                'name' => $t['name'],
                'slug' => $t['slug'],
                'color' => $t['color'] ?: '#0d6efd',
                'description' => $t['description'] ?? '',
                'instances' => 0,
                'unique_rules' => []
            ];
        }

        $stmt = $this->pdo->prepare("
            SELECT i.id, i.code, i.tags 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND i.code NOT LIKE 'METRIC_%'
        ");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $totalIssues = count($rows);
        $taggedCount = 0;
        $untaggedCount = 0;

        foreach ($rows as $row) {
            $code = strtolower($row['code'] ?? '');
            $parsed = self::parseTags($row['tags'] ?? '');
            if (empty($parsed)) {
                $untaggedCount++;
            } else {
                $taggedCount++;
                foreach ($parsed as $slug) {
                    if (isset($tagMap[$slug])) {
                        $tagMap[$slug]['instances']++;
                        $tagMap[$slug]['unique_rules'][$code] = true;
                    }
                }
            }
        }

        $resultTags = [];
        foreach ($tagMap as $slug => $t) {
            $t['issue_count'] = count($t['unique_rules']);
            $t['unique_count'] = count($t['unique_rules']);
            $t['total_instances'] = $t['instances'];
            unset($t['unique_rules']);
            $t['percent'] = $totalIssues > 0 ? round(($t['instances'] / $totalIssues) * 100, 1) : 0;
            $resultTags[] = $t;
        }

        // Sort tags by instance count DESC
        usort($resultTags, fn($a, $b) => $b['instances'] <=> $a['instances']);

        return [
            'total_instances' => $totalIssues,
            'tagged_instances' => $taggedCount,
            'untagged_instances' => $untaggedCount,
            'tagged_percent' => $totalIssues > 0 ? round(($taggedCount / $totalIssues) * 100, 1) : 0,
            'untagged_percent' => $totalIssues > 0 ? round(($untaggedCount / $totalIssues) * 100, 1) : 0,
            'tags' => $resultTags
        ];
    }
}
