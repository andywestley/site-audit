<?php
/**
 * Verification script for standardized report generation.
 */
require_once __DIR__ . '/../public/includes/init.php';

use App\Database;
use App\ReportRepository;
use App\ExportRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();
$repo = new ReportRepository($db);
$exportRepo = new ExportRepository($pdo);

// Find a site with issues to test with
$site = $pdo->query("SELECT id, name FROM sites LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$site) {
    die("No sites found in DB. Please ensure a site is scanned first.\n");
}

$siteId = $site['id'];
echo "Testing with Site: {$site['name']} (ID: $siteId)\n";

$templates = ['overview', 'engine', 'page'];
$formats = ['html', 'md', 'word'];

foreach ($templates as $tpl) {
    foreach ($formats as $fmt) {
        echo "Generating $tpl report in $fmt... ";
        
        $jobId = $exportRepo->createJob([
            'site_id' => $siteId,
            'job_type' => 'audit',
            'orientation' => $tpl,
            'format' => $fmt,
            'audience' => 'technical',
            'engines' => ['static', 'journey', 'heuristic', 'insights', 'metadata', 'content']
        ]);

        $cmd = "php bin/render_report.php --job_id=$jobId";
        $output = shell_exec($cmd);

        if ($output && !empty($output)) {
            echo "SUCCESS\n";
            $preview = substr(strip_tags($output), 0, 100);
            // echo "  Preview: $preview...\n";
            
            // Save to tmp for manual inspection
            $tmpFile = __DIR__ . "/../tmp/test_report_{$tpl}.{$fmt}";
            file_put_contents($tmpFile, $output);
            echo "  Saved to: $tmpFile\n";
        } else {
            echo "FAILED (Empty output)\n";
        }
    }
}

echo "\nVerification Complete.\n";
