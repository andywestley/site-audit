<?php
/**
 * Update Script: Rebuild Missing Match Hashes
 *
 * Populates empty or NULL match_hash values in the issues table to ensure
 * instance-level remediation works correctly for all historical records.
 */

// Safe check if run within migrate.php (which already defines $pdo)
if (!isset($pdo)) {
    require_once __DIR__ . '/../../public/includes/init.php';
    $db = new \App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    // Select all issues with missing match_hash
    $stmt = $pdo->query("SELECT id, code, selector, context FROM issues WHERE match_hash IS NULL OR match_hash = ''");
    $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Found " . count($issues) . " issues with missing or empty match_hash.\n";

    if (count($issues) > 0) {
        $pdo->beginTransaction();
        
        $updateStmt = $pdo->prepare("UPDATE issues SET match_hash = ? WHERE id = ?");
        
        $updatedCount = 0;
        foreach ($issues as $issue) {
            $code = $issue['code'] ?? '';
            $selector = $issue['selector'] ?? '';
            $context = $issue['context'] ?? '';
            
            // Replicate DatabaseSqlite.js normalization
            $normalizedContext = preg_replace('/\s+/', ' ', trim($context));
            $hashString = "{$code}|{$selector}|{$normalizedContext}";
            $hash = hash('sha256', $hashString);
            
        $updateStmt->execute([$hash, $issue['id']]);
            $updatedCount++;
        }
        
        // Sync and apply any existing remediation rules to the newly populated hashes
        $syncSql = "
            UPDATE issues 
            SET status = (
                SELECT r.new_status 
                FROM remediation_rules r 
                WHERE r.match_hash = issues.match_hash 
                  AND r.site_id = (SELECT p.site_id FROM pages p WHERE p.id = issues.page_id)
                  AND (
                      r.scope = 'site' OR 
                      (r.scope = 'page' AND r.page_url = (SELECT p.url FROM pages p WHERE p.id = issues.page_id)) OR
                      (r.scope = 'instance' AND r.page_url = (SELECT p.url FROM pages p WHERE p.id = issues.page_id))
                  )
                LIMIT 1
            )
            WHERE EXISTS (
                SELECT 1 
                FROM remediation_rules r 
                WHERE r.match_hash = issues.match_hash 
                  AND r.site_id = (SELECT p.site_id FROM pages p WHERE p.id = issues.page_id)
                  AND (
                      r.scope = 'site' OR 
                      (r.scope = 'page' AND r.page_url = (SELECT p.url FROM pages p WHERE p.id = issues.page_id)) OR
                      (r.scope = 'instance' AND r.page_url = (SELECT p.url FROM pages p WHERE p.id = issues.page_id))
                  )
            )
        ";
        $synced = $pdo->exec($syncSql);
        
        $pdo->commit();
        echo "Successfully populated match_hash for {$updatedCount} issues.\n";
        echo "Applied existing remediation rules to {$synced} matching issues.\n";
    } else {
        echo "No issues required hash regeneration.\n";
    }
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "Error during migration: " . $e->getMessage() . "\n";
    throw $e;
}
