<?php
/**
 * @file export_testbed_sites.php
 * @description CLI tool to export testbed sites, pages, and user journeys from your production database.
 * Run this on your production instance to create an accurate export file.
 *
 * Usage:
 *   php bin/export_testbed_sites.php
 *   php bin/export_testbed_sites.php --all-testbeds
 *   php bin/export_testbed_sites.php --site_ids=1,2,3,4
 */

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once __DIR__ . '/../public/includes/init.php';

use App\Database;

echo "========================================================\n";
echo " Site Audit — Testbed Site Export Utility\n";
echo "========================================================\n\n";

try {
    $db = getDatabase();
    $pdo = $db->getPdo();

    // Fetch all sites
    $stmt = $pdo->query("SELECT id, name, base_url, discovery_mode, frequency, enabled FROM sites ORDER BY id ASC");
    $allSites = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($allSites)) {
        echo "❌ No sites found in the current database.\n";
        exit(1);
    }

    echo "Discovered sites in current database:\n";
    foreach ($allSites as $s) {
        echo "  [ID: {$s['id']}] {$s['name']} ({$s['base_url']})\n";
    }
    echo "\n";

    // Parse options or prompt
    $options = getopt("", ["site_ids:", "all-testbeds", "output:"]);
    $selectedIds = [];

    if (isset($options['site_ids'])) {
        $selectedIds = array_filter(array_map('intval', explode(',', $options['site_ids'])));
    } elseif (isset($options['all-testbeds'])) {
        // Auto-match testbed sites by keyword
        foreach ($allSites as $s) {
            if (stripos($s['name'], 'testbed') !== false || stripos($s['base_url'], 'inaccessible') !== false || stripos($s['base_url'], 'testbed') !== false) {
                $selectedIds[] = (int)$s['id'];
            }
        }
    }

    // If still empty, prompt interactively
    if (empty($selectedIds)) {
        echo "Enter the Site IDs to export (comma-separated, e.g. 1,2,3,4) or 'all': ";
        $handle = fopen("php://stdin", "r");
        $line = trim(fgets($handle));
        fclose($handle);

        if (strtolower($line) === 'all') {
            foreach ($allSites as $s) {
                $selectedIds[] = (int)$s['id'];
            }
        } else {
            $selectedIds = array_filter(array_map('intval', explode(',', $line)));
        }
    }

    if (empty($selectedIds)) {
        echo "❌ No site IDs selected for export.\n";
        exit(1);
    }

    $inClause = implode(',', array_fill(0, count($selectedIds), '?'));

    // 1. Export Sites
    $siteStmt = $pdo->prepare("SELECT * FROM sites WHERE id IN ($inClause)");
    $siteStmt->execute($selectedIds);
    $exportedSites = $siteStmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Export User Journeys
    $journeyStmt = $pdo->prepare("SELECT * FROM user_journeys WHERE site_id IN ($inClause)");
    $journeyStmt->execute($selectedIds);
    $exportedJourneys = $journeyStmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Export Pages
    $pageStmt = $pdo->prepare("SELECT site_id, url, status, priority, auth_required FROM pages WHERE site_id IN ($inClause)");
    $pageStmt->execute($selectedIds);
    $exportedPages = $pageStmt->fetchAll(PDO::FETCH_ASSOC);

    $exportData = [
        'exported_at' => date('c'),
        'source_db' => $db->isMysql() ? 'mysql' : 'sqlite',
        'sites' => $exportedSites,
        'user_journeys' => $exportedJourneys,
        'pages' => $exportedPages
    ];

    $outputPath = $options['output'] ?? __DIR__ . '/../Seed data/testbed_sites_export.json';
    $outputDir = dirname($outputPath);
    if (!is_dir($outputDir)) {
        @mkdir($outputDir, 0775, true);
    }

    file_put_contents($outputPath, json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    echo "\n✨ Export Successful!\n";
    echo "  - Exported Sites: " . count($exportedSites) . "\n";
    echo "  - Exported User Journeys: " . count($exportedJourneys) . "\n";
    echo "  - Exported Pages: " . count($exportedPages) . "\n";
    echo "  - Saved to: {$outputPath}\n\n";

} catch (\Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
