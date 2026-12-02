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

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$repo = new ReportRepository($db);
$journeyRepo = new JourneyRepository($db->getPdo());

$site_id = $_GET['id'] ?? $_GET['site_id'] ?? null;
if (!$site_id) {
    abort404("A site identifier is required to view this report.", "Site Not Specified", "bi-globe");
}

// Fetch Site
$site = $repo->getSite($site_id);
if (!$site) {
    abort404("The site with ID #{$site_id} does not exist in the database or may have been deleted.", "Site Not Found", "bi-globe");
}

// Auto-heal schema for export tool configuration & statement governance if missing
if (!array_key_exists('export_tools_enabled', $site) || !array_key_exists('statement_approved_by', $site) || !array_key_exists('statement_contact_name', $site) || !array_key_exists('statement_assess_automated', $site)) {
    $repo->ensureSitesSchema();
    $site = $repo->getSite($site_id);
}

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

// Custom Tags
$tagRepo = $repo->getTagRepository();
$siteCustomTags = $tagRepo->getTagsForSite((int)$site_id);
$customTagMap = $tagRepo->getTagMap((int)$site_id);
$customTagFilter = $_GET['custom_tag_filter'] ?? [];
if (is_string($customTagFilter)) {
    $customTagFilter = explode(',', $customTagFilter);
}
$customTagFilter = array_filter(array_map('trim', (array)$customTagFilter));
$issueTagBreakdown = $tagRepo->getSiteIssueTagBreakdown((int)$site_id);

$targetV = $site['target_version'] ?? '2.2';
$targetL = $site['target_level'] ?? 'AA';

// Helper to check if engine is enabled
$eStatic = ($site['engines_static'] ?? 1) == 1;
$eHeur = ($site['engines_heuristics'] ?? 1) == 1;
$eLight = ($site['engines_lighthouse'] ?? 1) == 1;
$eMeta = ($site['engines_metadata'] ?? 1) == 1;
$eContent = ($site['engines_content'] ?? 1) == 1;
$eJourney = ($site['engines_journey'] ?? 1) == 1;
$eValues = ($site['values_enabled'] ?? 1) == 1;
$eCoga = ($site['engines_coga'] ?? 1) == 1;
$eUx = ($site['engines_ux'] ?? 1) == 1;

$includeNeuroGlobal = $repo->getGlobalSetting('include_neurodivergence_checks') ?? 1;
$eNeuro = ($includeNeuroGlobal == 1) && (!isset($site['engines_neurodivergence']) || $site['engines_neurodivergence'] == 1);

// Live Snapshots
$staticSnapshot = $eStatic ? $repo->getLiveSnapshot($site_id) : [];
$heuristicSnapshot = $eHeur ? $repo->getLiveHeuristicSnapshot($site_id) : [];
$journeySnapshot = $eJourney ? $repo->getLiveJourneySnapshot($site_id) : [];
$metadataSnapshot = $eMeta ? $repo->getLiveMetadataSnapshot($site_id) : [];
$contentSnapshot = $eContent ? $repo->getLiveContentSnapshot($site_id) : [];
$insightSnapshot = $eLight ? $repo->getLiveSnapshot($site_id, 'insights') : [];
$neurodivergenceSnapshot = $eNeuro ? $repo->getLiveNeurodivergenceSnapshot($site_id) : [];
$cogaSnapshot = $eCoga ? $repo->getLiveSnapshot($site_id, 'coga') : [];
$uxSnapshot = $eUx ? $repo->getLiveSnapshot($site_id, 'ux') : [];

// Computed Stats
$defaultStats = ['score' => 'N/A', 'total_pages' => 0, 'unique_issues' => 0, 'total_issues' => 0];
$defaultValuesStats = ['score' => 'N/A', 'total_matches' => 0, 'resonance' => 0, 'resonating_pages' => 0];

$sRaw = $eStatic ? $repo->calculateScore($staticSnapshot) : [];
$staticStats = array_merge($defaultStats, is_array($sRaw) ? $sRaw : []);

$hRaw = $eHeur ? $repo->calculateScore($heuristicSnapshot) : [];
$heuristicStats = array_merge($defaultStats, is_array($hRaw) ? $hRaw : []);

$jRaw = $eJourney ? $repo->calculateScore($journeySnapshot) : [];
$journeyStats = array_merge($defaultStats, is_array($jRaw) ? $jRaw : []);

$mRaw = $eMeta ? $repo->calculateScore($metadataSnapshot) : [];
$metadataStats = array_merge($defaultStats, is_array($mRaw) ? $mRaw : []);

$cRaw = $eContent ? $repo->calculateScore($contentSnapshot) : [];
$contentStats = array_merge($defaultStats, is_array($cRaw) ? $cRaw : []);

$iRaw = $eLight ? $repo->calculateScore($insightSnapshot) : [];
$insightStats = array_merge($defaultStats, is_array($iRaw) ? $iRaw : []);

$nRaw = $eNeuro ? $repo->calculateScore($neurodivergenceSnapshot) : [];
$neurodivergenceStats = array_merge($defaultStats, is_array($nRaw) ? $nRaw : []);

$valuesSnapshot = $eValues ? $repo->getLiveValuesSnapshot($site_id) : [];
$vRaw = $eValues ? $repo->scoringService->calculateValuesScore($valuesSnapshot) : [];
$valuesStats = array_merge($defaultValuesStats, is_array($vRaw) ? $vRaw : []);

$cogaRaw = $eCoga ? $repo->calculateScore($cogaSnapshot) : [];
$cogaStats = array_merge($defaultStats, is_array($cogaRaw) ? $cogaRaw : []);

$uxRaw = $eUx ? $repo->calculateScore($uxSnapshot) : [];
$uxStats = array_merge($defaultStats, is_array($uxRaw) ? $uxRaw : []);

$unifiedResults = $repo->calculateUnifiedScore($staticStats, $heuristicStats, $journeyStats, $metadataStats, $contentStats, $insightStats, $valuesStats, $neurodivergenceStats, $cogaStats, $uxStats);
$dashUnified = $unifiedResults['score'];
$dashLabel = $unifiedResults['label'];

$accessibilityResults = $repo->calculateAccessibilityScore($staticStats, $heuristicStats, $journeyStats, $neurodivergenceStats, $cogaStats);
$dashAccessibilityScore = $accessibilityResults['score'];

$activeScanProgress = $repo->getActiveScanProgress((int)$site_id);

