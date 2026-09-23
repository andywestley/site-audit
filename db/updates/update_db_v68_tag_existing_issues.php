<?php
/**
 * Migration v68: Apply Editorial Tag and Tag Rule for link-name on existing sites
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    if (!isset($pdo)) {
        $dbPath = __DIR__ . '/../database.sqlite';
        $db = new \App\Database($dbPath);
        $pdo = $db->getPdo();
    }

    echo "Starting database update v68 (Site-wide Editorial Tagging for link-name)...\n";

    // 1. Find all sites that have 'link-name' issues
    $stmt = $pdo->query("
        SELECT DISTINCT p.site_id 
        FROM issues i 
        JOIN pages p ON i.page_id = p.id 
        WHERE i.code = 'link-name'
    ");
    $siteIds = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];

    foreach ($siteIds as $siteId) {
        $siteId = (int)$siteId;

        // Check if rule already exists
        $chk = $pdo->prepare("SELECT id FROM issue_tag_rules WHERE site_id = ? AND issue_code = 'link-name' AND tag_slug = 'editorial'");
        $chk->execute([$siteId]);
        if (!$chk->fetchColumn()) {
            // Get sample hash
            $hStmt = $pdo->prepare("SELECT match_hash FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ? AND i.code = 'link-name' AND match_hash IS NOT NULL LIMIT 1");
            $hStmt->execute([$siteId]);
            $sampleHash = $hStmt->fetchColumn() ?: 'site-link-name';

            $ins = $pdo->prepare("INSERT INTO issue_tag_rules (site_id, tag_slug, scope, match_hash, issue_code) VALUES (?, 'editorial', 'site', ?, 'link-name')");
            $ins->execute([$siteId, $sampleHash]);
            echo "Added site-wide tag rule for site $siteId (link-name -> editorial).\n";
        }

        // Update all link-name issues for this site that don't have editorial tag
        $stmtIssues = $pdo->prepare("
            SELECT i.id, i.tags 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND i.code = 'link-name'
        ");
        $stmtIssues->execute([$siteId]);
        $rows = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);

        $upd = $pdo->prepare("UPDATE issues SET tags = ? WHERE id = ?");
        $updatedCount = 0;
        foreach ($rows as $r) {
            $tags = !empty($r['tags']) ? explode(',', $r['tags']) : [];
            $tags = array_map('trim', $tags);
            if (!in_array('editorial', $tags)) {
                $tags[] = 'editorial';
                $tags = array_filter(array_unique($tags));
                $upd->execute([implode(',', $tags), $r['id']]);
                $updatedCount++;
            }
        }
        echo "Updated $updatedCount link-name issue occurrences on site $siteId with 'editorial' tag.\n";
    }

    echo "Migration v68 complete.\n";
} catch (\Throwable $e) {
    echo "Migration v68 warning: " . $e->getMessage() . "\n";
}
