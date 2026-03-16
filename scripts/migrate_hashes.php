<?php
/**
 * One-off migration to populate missing match_hash values for legacy issues.
 */
require_once __DIR__ . '/../public/includes/init.php';
use App\Database;

// Initialize Database
$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

echo "Starting one-off hash migration for legacy data...\n";

// 1. Fetch all issues where match_hash is missing
$stmt = $pdo->query("SELECT id, code, selector, context FROM issues WHERE match_hash IS NULL OR match_hash = ''");
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($issues);
echo "Found $total issues without hashes.\n";

if ($total === 0) {
    echo "Nothing to migrate. Exiting.\n";
    exit;
}

// 2. Prepare update statement
$updateStmt = $pdo->prepare("UPDATE issues SET match_hash = ? WHERE id = ?");

$processed = 0;
$startTime = microtime(true);

$pdo->beginTransaction();

foreach ($issues as $issue) {
    // Normalize context to match Scanner logic
    $normalizedContext = preg_replace('/\s+/', ' ', trim($issue['context'] ?? ''));
    
    // Generate hash: code|selector|normalizedContext (Matches worker/database.js and Scanner.php)
    // EXCEPTION: Metadata/Lighthouse metric issues often have variable JSON in context; we keep those as code-only or unique.
    if (str_starts_with($issue['code'], 'METRIC_')) {
        continue;
    }

    $hash = hash('sha256', ($issue['code'] ?? '') . '|' . ($issue['selector'] ?? '') . '|' . $normalizedContext);
    
    $updateStmt->execute([$hash, $issue['id']]);
    $processed++;
    
    if ($processed % 500 === 0) {
        $pdo->commit();
        $elapsed = round(microtime(true) - $startTime, 2);
        echo "Processed $processed / $total ($elapsed seconds)...\n";
        $pdo->beginTransaction();
    }
}

$pdo->commit();
$totalTime = round(microtime(true) - $startTime, 2);
echo "Migration finished! $processed records updated in $totalTime seconds.\n";
