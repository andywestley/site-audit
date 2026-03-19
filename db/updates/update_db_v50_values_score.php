<?php
// Migration v50: Add values_score column to pages
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    // 1. Add Column (Safe if already exists via try/catch)
    try {
        $pdo->exec("ALTER TABLE pages ADD COLUMN values_score INTEGER");
        echo "Column 'values_score' added to 'pages' table.\n";
    } catch (Exception $e) {
        if (str_contains(strtolower($e->getMessage()), 'duplicate column')) {
            echo "Column 'values_score' already exists. Skipping add.\n";
        } else {
            throw $e;
        }
    }

    // 2. Backfill existing data
    $stmt = $pdo->query("SELECT id, values_metrics FROM pages WHERE values_metrics IS NOT NULL AND values_score IS NULL");
    $pages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalUpdated = 0;
    foreach ($pages as $p) {
        $metrics = json_decode($p['values_metrics'], true);
        if (!is_array($metrics) || empty($metrics)) continue;

        $scores = array_column($metrics, 'score');
        if (empty($scores)) continue;

        // Average of scores for this page
        $avgScore = array_sum($scores) / count($scores);
        $rounded = round($avgScore);

        $upd = $pdo->prepare("UPDATE pages SET values_score = ? WHERE id = ?");
        $upd->execute([$rounded, $p['id']]);
        $totalUpdated++;
    }

    echo "Migration v50 Complete. Updated $totalUpdated pages with resonance scores.\n";
} catch (Exception $e) {
    echo "Migration v50 Error: " . $e->getMessage() . "\n";
}
?>
