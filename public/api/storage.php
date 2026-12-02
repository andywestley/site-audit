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
use App\PageRepository;
use App\JourneyRepository;
use App\ReportRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();

$pageRepo = new PageRepository($db);
$journeyRepo = new JourneyRepository($db->getPdo());
$reportRepo = new ReportRepository($db);

$action = $_GET['action'] ?? 'stats';
$siteId = $_GET['site_id'] ?? null;
$type = $_GET['type'] ?? 'all';

$screenshotDir = realpath(__DIR__ . '/../data/screenshots');
$lighthouseDir = realpath(__DIR__ . '/../../data/lighthouse');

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
    $journeyMap = $journeyRepo->getAllJourneyMappings();
    $pageMap = $pageRepo->getAllPageMappings();
    $siteNames = $reportRepo->getSiteNames();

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
            'lighthouse_size' => 0,
            'lighthouse_count' => 0,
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

    // 4. Scan Lighthouse Snapshots (data/lighthouse/{page_id}.json.gz)
    $globalLighthouseSize = 0;
    $globalLighthouseCount = 0;
    if ($lighthouseDir && is_dir($lighthouseDir)) {
        foreach (scandir($lighthouseDir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = "$lighthouseDir/$item";
            if (is_file($path) && preg_match('/^(\d+)\.json\.gz$/', $item, $m)) {
                $pId = (int)$m[1];
                if (isset($pageMap[$pId])) {
                    $sId = $pageMap[$pId];
                    $fSize = filesize($path);
                    if (isset($siteBreakdown[$sId])) {
                        $siteBreakdown[$sId]['lighthouse_size'] += $fSize;
                        $siteBreakdown[$sId]['lighthouse_count']++;
                    }
                    $globalLighthouseSize += $fSize;
                    $globalLighthouseCount++;
                }
            }
        }
    }

    // Calc totals
    foreach ($siteBreakdown as &$site) {
        $site['total_size'] = $site['journey_size'] + $site['page_size'] + $site['lighthouse_size'];
        $site['total_count'] = $site['journey_count'] + $site['page_count'] + $site['lighthouse_count'];
        $site['journey_size_fmt'] = formatSize($site['journey_size']);
        $site['page_size_fmt'] = formatSize($site['page_size']);
        $site['lighthouse_size_fmt'] = formatSize($site['lighthouse_size']);
        $site['total_size_fmt'] = formatSize($site['total_size']);
    }

    $free = disk_free_space($screenshotDir ?: sys_get_temp_dir());
    if ($free === false) $free = 0;
    
    $total = disk_total_space($screenshotDir ?: sys_get_temp_dir());
    if ($total === false || $total == 0) $total = 1; // Prevent division by zero

    $totalDeliverablesSize = $globalStats['size'] + $globalLighthouseSize;
    $totalDeliverablesCount = $globalStats['count'] + $globalLighthouseCount;

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'global' => [
            'size' => $totalDeliverablesSize,
            'size_fmt' => formatSize($totalDeliverablesSize),
            'count' => $totalDeliverablesCount,
            'screenshots_size' => $globalStats['size'],
            'screenshots_size_fmt' => formatSize($globalStats['size']),
            'screenshots_count' => $globalStats['count'],
            'lighthouse_size' => $globalLighthouseSize,
            'lighthouse_size_fmt' => formatSize($globalLighthouseSize),
            'lighthouse_count' => $globalLighthouseCount,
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
    if ($lighthouseDir && is_dir($lighthouseDir)) {
        $files = array_diff(scandir($lighthouseDir), array('.', '..'));
        foreach ($files as $file) {
            $path = "$lighthouseDir/$file";
            if (is_file($path)) unlink($path);
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'clear_lighthouse' && $siteId) {
    $pages = $pageRepo->getPageIdsBySite((int)$siteId);
    if ($lighthouseDir && is_dir($lighthouseDir)) {
        foreach ($pages as $pid) {
            $path = "$lighthouseDir/$pid.json.gz";
            if (file_exists($path)) {
                @unlink($path);
            }
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'clear_site' && $siteId) {
    $clearScreenshots = ($type === 'all' || $type === 'screenshots');
    $clearLighthouse = ($type === 'all' || $type === 'lighthouse');

    if ($clearScreenshots) {
        $journeys = $journeyRepo->getJourneyIdsBySite((int)$siteId);
        $pages = $pageRepo->getPageIdsBySite((int)$siteId);

        foreach ($journeys as $jid) {
            $path = "$screenshotDir/$jid";
            if (is_dir($path)) deleteDir($path);
        }
        foreach ($pages as $pid) {
            $path = "$screenshotDir/pages/$pid";
            if (is_dir($path)) deleteDir($path);
        }
    }

    if ($clearLighthouse) {
        $pages = $pageRepo->getPageIdsBySite((int)$siteId);
        if ($lighthouseDir && is_dir($lighthouseDir)) {
            foreach ($pages as $pid) {
                $path = "$lighthouseDir/$pid.json.gz";
                if (file_exists($path)) {
                    @unlink($path);
                }
            }
        }
    }

    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid action']);
