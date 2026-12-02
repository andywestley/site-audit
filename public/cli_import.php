<?php
/**
 * CLI Discovery Controller.
 *
 * CLI controller for automated sitemap imports and crawler triggers.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only");
}

require_once __DIR__ . '/includes/init.php';
use App\Database;
use App\SitemapParser;

$site_id = $argv[1] ?? null;

if (!$site_id) {
    echo "Usage: php cli_import.php <site_id>\n";
    exit(1);
}

// DB Connection via unified init
$db = getDatabase();
$pdo = $db->getPdo();

$reportRepo = new \App\ReportRepository($db);
$pageRepo = new \App\PageRepository($db);

// Fetch Site
$site = $reportRepo->getSite((int)$site_id);

if (!$site) {
    echo "Site not found\n";
    exit(1);
}

// Check Discovery Mode
if (($site['discovery_mode'] ?? 'sitemap') === 'crawl') {
    
    // Check if Auto-Crawl is enabled
    if (empty($site['run_crawl_on_import'])) {
        echo " Discovery Mode: Crawler. Auto-Run Disabled (Skipping).\n";
        exit(0);
    }
    
    echo " Discovery Mode: Crawler. Triggering Node Crawler...\n";
    
    // We need to trigger the worker's crawler.
    // Since this is PHP CLI, we can't easily validly run the Node scanner class directly unless we have a separate node script.
    // However, the worker `scheduler.js` already has the logic.
    // If we want to force a run, we can maybe add a "crawl_requested" flag, or simply execute a small node script wrapper.
    
    // Let's assume we create a small wrapper `worker/crawl_site.js` or `run_crawler.js`?
    // OR easier: just call the scanner via a new inline node script?
    
    $nodeScript = __DIR__ . '/../worker/run_crawler.js';
    if (!file_exists($nodeScript)) {
         echo "Error: Crawler script not found at $nodeScript\n";
         exit(1);
    }
    
    // Find Node
    $nodeBin = 'node'; // Default

    // 1. Check Settings
    $configNode = $db->getSetting('node_binary_path');
    if ($configNode && strlen($configNode) > 1) {
        $isWin = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');
        $isLinuxPath = str_starts_with($configNode, '/');
        if ($isWin && $isLinuxPath) {
            $nodeBin = 'node';
        } else {
            $nodeBin = $configNode;
        }
        echo " Using Configured Node: $nodeBin\n";
    } elseif (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
        // 2. Auto-detect logic via shell commands (bypassing open_basedir)
        $detected = @exec("which node");
        if ($detected) {
            $nodeBin = $detected;
        } else {
             // Fallback list - verified via exec, not file_exists
             $possibleNodes = [
                '/usr/bin/node',
                '/usr/local/bin/node',
                '/opt/plesk/node/24/bin/node',
                '/opt/plesk/node/22/bin/node',
                '/opt/plesk/node/20/bin/node',
                '/opt/plesk/node/18/bin/node'
             ];
             foreach($possibleNodes as $path) {
                 // Try simple version check to see if it runs
                 $ver = @shell_exec("$path -v 2>/dev/null");
                 if ($ver) {
                     $nodeBin = $path;
                     break;
                 }
             }
        }
    }

    // Pass args: site_id
    $cmd = "\"$nodeBin\" \"$nodeScript\" {$site['id']}";
    echo " Executing: $cmd\n";
    
    exec($cmd . " 2>&1", $output, $returnVar);
    echo implode("\n", $output);
    
    if ($returnVar !== 0) {
        echo "\nCrawler failed with exit code $returnVar\n";
        exit(1);
    }
    
} else {
    // SITEMAP MODE
    echo " Importing sitemap for [{$site['name']}]...\n";

    try {
        $syncService = new \App\SitemapSyncService($db);
        $result = $syncService->sync((int)$site_id, null, $site);

        foreach ($result['steps'] as $s) {
            $prefix = ($s['status'] === 'ok') ? '✓' : '✗';
            echo " [{$prefix}] {$s['name']}: {$s['detail']}\n";
        }

        if (!$result['success']) {
            echo " Error: " . ($result['error'] ?? 'Sitemap sync failed') . "\n";
            exit(1);
        }

        $stats = $result['stats'] ?? [];
        echo " Processed " . ($stats['total_parsed'] ?? 0) . " URLs (+ " . ($stats['new_added'] ?? 0) . " added, - " . ($stats['stale_removed'] ?? 0) . " stale removed, " . ($stats['excluded_by_extension'] ?? 0) . " excluded).\n";

    } catch (Exception $e) {
        echo " Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
