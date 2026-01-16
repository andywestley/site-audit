<?php
if (php_sapi_name() !== 'cli') {
    die("CLI only");
}

require_once __DIR__ . '/../vendor/autoload.php';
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

echo " Importing sitemap for [{$site['name']}]...\n";

// Parse
$parser = new SitemapParser($db);
try {
    $urls = $parser->parse($site['base_url']);
    
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, ?)");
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
