<?php
/**
 * @file storage.php
 * @description API for managing temporary file storage, including screenshot cleanup and log rotation.
 * 
 * @package Site Audit\API\Admin
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$action = $_GET['action'] ?? 'stats';
$siteId = $_GET['site_id'] ?? null;

$screenshotDir = realpath(__DIR__ . '/../data/screenshots');

function getDirSize($path) {
    if (!is_dir($path)) return ['size' => 0, 'count' => 0];
    $size = 0;
    $count = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) as $file) {
        if ($file->isFile()) {
            $size += $file->getSize();
            $count++;
        }
    }
    return ['size' => $size, 'count' => $count];
}

function formatSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, 2) . ' ' . $units[$pow];
}

function deleteDir($path) {
    if (!is_dir($path)) return;
    $files = array_diff(scandir($path), array('.', '..'));
    foreach ($files as $file) {
        (is_dir("$path/$file")) ? deleteDir("$path/$file") : unlink("$path/$file");
    }
    return rmdir($path);
}

if ($action === 'stats') {
    // 1. Get Site Mappings
    $journeyMap = $pdo->query("SELECT id, site_id FROM user_journeys")->fetchAll(PDO::FETCH_KEY_PAIR);
    $pageMap = $pdo->query("SELECT id, site_id FROM pages")->fetchAll(PDO::FETCH_KEY_PAIR);
    $siteNames = $pdo->query("SELECT id, name FROM sites")->fetchAll(PDO::FETCH_KEY_PAIR);

    $globalStats = getDirSize($screenshotDir);
    
    $siteBreakdown = [];
    foreach ($siteNames as $id => $name) {
        $siteBreakdown[$id] = [
            'id' => $id,
            'name' => $name,
            'journey_size' => 0,
            'journey_count' => 0,
            'page_size' => 0,
            'page_count' => 0,
            'total_size' => 0,
            'total_count' => 0
        ];
    }

    // 2. Scan Journey Folders
    if (is_dir($screenshotDir)) {
        foreach (scandir($screenshotDir) as $item) {
            if ($item === '.' || $item === '..' || $item === 'pages') continue;
            $path = "$screenshotDir/$item";
            if (is_dir($path) && isset($journeyMap[$item])) {
                $sId = $journeyMap[$item];
                $stats = getDirSize($path);
                $siteBreakdown[$sId]['journey_size'] += $stats['size'];
                $siteBreakdown[$sId]['journey_count'] += $stats['count'];
            }
        }

        // 3. Scan Page Folders
        $pageDir = "$screenshotDir/pages";
        if (is_dir($pageDir)) {
            foreach (scandir($pageDir) as $item) {
                if ($item === '.' || $item === '..') continue;
                $path = "$pageDir/$item";
                if (is_dir($path) && isset($pageMap[$item])) {
                    $sId = $pageMap[$item];
                    $stats = getDirSize($path);
                    $siteBreakdown[$sId]['page_size'] += $stats['size'];
                    $siteBreakdown[$sId]['page_count'] += $stats['count'];
                }
            }
        }
    }

    // Calc totals
    foreach ($siteBreakdown as &$site) {
        $site['total_size'] = $site['journey_size'] + $site['page_size'];
        $site['total_count'] = $site['journey_count'] + $site['page_count'];
        $site['total_size_fmt'] = formatSize($site['total_size']);
    }

    $free = disk_free_space($screenshotDir);
    if ($free === false) $free = 0;
    
    $total = disk_total_space($screenshotDir);
    if ($total === false || $total == 0) $total = 1; // Prevent division by zero

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'global' => [
            'size' => $globalStats['size'],
            'size_fmt' => formatSize($globalStats['size']),
            'count' => $globalStats['count'],
            'disk_free' => $free,
            'disk_free_fmt' => formatSize($free),
            'disk_total' => $total,
            'disk_total_fmt' => formatSize($total),
            'usage_pct' => round((($total - $free) / $total) * 100, 1)
        ],
        'sites' => array_values($siteBreakdown)
    ]);
    exit;
}

if ($action === 'clear_all') {
    if (is_dir($screenshotDir)) {
        $files = array_diff(scandir($screenshotDir), array('.', '..'));
        foreach ($files as $file) {
            $path = "$screenshotDir/$file";
            (is_dir($path)) ? deleteDir($path) : unlink($path);
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'clear_site' && $siteId) {
    $journeyMap = $pdo->prepare("SELECT id FROM user_journeys WHERE site_id = ?");
    $journeyMap->execute([$siteId]);
    $journeys = $journeyMap->fetchAll(PDO::FETCH_COLUMN);

    $pageMap = $pdo->prepare("SELECT id FROM pages WHERE site_id = ?");
    $pageMap->execute([$siteId]);
    $pages = $pageMap->fetchAll(PDO::FETCH_COLUMN);

    foreach ($journeys as $jid) {
        $path = "$screenshotDir/$jid";
        if (is_dir($path)) deleteDir($path);
    }
    foreach ($pages as $pid) {
        $path = "$screenshotDir/pages/$pid";
        if (is_dir($path)) deleteDir($path);
    }
    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid action']);
