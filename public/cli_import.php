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

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/includes/env_loader.php';
use App\Database;
use App\SitemapParser;

$site_id = $argv[1] ?? null;

if (!$site_id) {
    echo "Usage: php cli_import.php <site_id>\n";
    exit(1);
}

// DB Connection
$dbPath = __DIR__ . '/../db/database.sqlite';
if (!file_exists($dbPath)) {
    echo "DB not found at $dbPath\n";
    exit(1);
}

$db = new Database($dbPath);
$pdo = $db->getPdo();

// Fetch Site
$stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$stmt->execute([$site_id]);
$site = $stmt->fetch(PDO::FETCH_ASSOC);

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
    $nStmt = $pdo->query("SELECT value FROM settings WHERE `key` = 'node_binary_path'");
    $configNode = $nStmt->fetchColumn();
    // Bypass file_exists() due to open_basedir restrictions on some hosts (like Plesk)
    // We trust the provided path or verifying via exec would be better, but simple trust is robust here.
    if ($configNode && strlen($configNode) > 1) {
        $nodeBin = $configNode;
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

    // Parse
    $parser = new SitemapParser($db);
    try {
        $urls = $parser->parse($site['base_url']);
        
        // Find existing URLs to remove stale ones
        $existing_stmt = $pdo->prepare("SELECT url FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
        $existing_stmt->execute([$site_id]);
        $existing = $existing_stmt->fetchAll(PDO::FETCH_COLUMN);

        $sitemap_urls = array_flip($urls);
        $to_delete = [];
        foreach ($existing as $url) {
            if (!isset($sitemap_urls[$url])) {
                $to_delete[] = $url;
            }
        }

        if (!empty($to_delete)) {
            $chunks = array_chunk($to_delete, 100);
            foreach ($chunks as $chunk) {
                $placeholders = str_repeat('?,', count($chunk) - 1) . '?';
                $del_stmt = $pdo->prepare("DELETE FROM pages WHERE site_id = ? AND url IN ($placeholders)");
                $del_stmt->execute(array_merge([$site_id], $chunk));
            }
            echo " Removed " . count($to_delete) . " stale URLs.\n";
        }

        $insertCmd = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $stmt = $pdo->prepare("$insertCmd INTO pages (site_id, url, status) VALUES (?, ?, ?)");
        $count = 0;
        foreach ($urls as $url) {
            $status = $parser->isExcluded($url) ? 'excluded' : 'new';
            $stmt->execute([$site_id, $url, $status]);
            $count++; // Counts attempts, not successes, but fine for CLI log
        }
        
        echo " processed " . count($urls) . " URLs.\n";
        
    } catch (Exception $e) {
        echo " Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
