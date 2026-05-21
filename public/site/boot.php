<?php
/**
 * @file boot.php
 * @description Site context bootstrapper. Resolves site ID from the URL and initializes common site-specific variables.
 * 
 * @package Site Audit\Site
 * @author  Site Audit
 */

require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ReportRepository;
use App\JourneyRepository;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$repo = new ReportRepository($db);
$journeyRepo = new JourneyRepository($db->getPdo());

$site_id = $_GET['id'] ?? $_GET['site_id'] ?? null;
if (!$site_id) die("ID required");

// Fetch Site
$site = $repo->getSite($site_id);
if (!$site) die("Site not found");

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/" . $site['id'] . "/"]
];

$wcagFilter = $_GET['wcag_filter'] ?? [];

// Helper: Map WCAG Filter to Tags
$wcagTags = [
    ['value' => 'wcag2a', 'label' => 'WCAG A'],
    ['value' => 'wcag2aa', 'label' => 'WCAG AA'],
    ['value' => 'wcag2aaa', 'label' => 'WCAG AAA'],
    ['value' => 'section508', 'label' => 'Section 508'],
    ['value' => 'best-practice', 'label' => 'Best Practice'],
    ['value' => 'brand-value', 'label' => 'Brand Values']
];
$tagLabelMap = [];
foreach ($wcagTags as $tag) $tagLabelMap[$tag['value']] = $tag['label'];

$targetV = $site['target_version'] ?? '2.2';
$targetL = $site['target_level'] ?? 'AA';

// Live Snapshots
$staticSnapshot = $repo->getLiveSnapshot($site_id);
$heuristicSnapshot = $repo->getLiveHeuristicSnapshot($site_id);
$journeySnapshot = $repo->getLiveJourneySnapshot($site_id);
$metadataSnapshot = $repo->getLiveMetadataSnapshot($site_id);
$contentSnapshot = $repo->getLiveContentSnapshot($site_id);
$insightSnapshot = $repo->getLiveSnapshot($site_id, 'insights');

// Computed Stats
$staticStats = $repo->calculateScore($staticSnapshot);
$heuristicStats = $repo->calculateScore($heuristicSnapshot);
$journeyStats = $repo->calculateScore($journeySnapshot);
$metadataStats = $repo->calculateScore($metadataSnapshot);
$contentStats = $repo->calculateScore($contentSnapshot);
$insightStats = $repo->calculateScore($insightSnapshot);
$valuesSnapshot = $repo->getLiveValuesSnapshot($site_id);
$valuesStats = $repo->scoringService->calculateValuesScore($valuesSnapshot);

$unifiedResults = $repo->calculateUnifiedScore($staticStats, $heuristicStats, $journeyStats, $metadataStats, $contentStats, $insightStats, $valuesStats);
$dashUnified = $unifiedResults['score'];
$dashLabel = $unifiedResults['label'];
