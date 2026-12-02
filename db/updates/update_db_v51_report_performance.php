<?php
/**
 * Update DB v51: Database Performance for Reports.
 * Adds missing indexes to the issues table to speed up report generation.
 */

try {
    // 1. Index on issues(page_id) - Critical for per-page reports
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_issues_page_id ON issues(page_id)");
    echo "Created index idx_issues_page_id\n";

    // 2. Index on issues(code) - Helps with Engine reports
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_issues_code ON issues(code)");
    echo "Created index idx_issues_code\n";

    // 3. Composite index for filtering
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_issues_source_status ON issues(source_type, status)");
    echo "Created index idx_issues_source_status\n";

    echo "\nDatabase performance indexes applied successfully.\n";

} catch (Exception $e) {
    echo "\nError applying indexes: " . $e->getMessage() . "\n";
}
