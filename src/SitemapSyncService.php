<?php
/**
 * @file SitemapSyncService.php
 * @description Centralized service for discovering, parsing, and synchronizing sitemap inventory across all application flows.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */

namespace App;

use Exception;

class SitemapSyncService {
    /** @var Database */
    private Database $db;
    /** @var ReportRepository */
    private ReportRepository $reportRepo;
    /** @var PageRepository */
    private PageRepository $pageRepo;
    /** @var SitemapParser|null */
    private ?SitemapParser $parser;

    public function __construct(Database $db, ?SitemapParser $parser = null) {
        $this->db = $db;
        $this->reportRepo = new ReportRepository($db);
        $this->pageRepo = new PageRepository($db);
        $this->parser = $parser;
    }

    /**
     * Synchronize a site's page inventory against its sitemap.
     *
     * @param int $siteId
     * @param string|null $customSitemapUrl Optional custom sitemap URL (e.g. from UI form)
     * @param array|null $site Optional pre-fetched site record
     * @return array Detailed sync results with stats, steps, and delta previews.
     */
    public function sync(int $siteId, ?string $customSitemapUrl = null, ?array $site = null): array {
        if ($site === null) {
            $site = $this->reportRepo->getSite($siteId);
        }

        if (!$site) {
            return [
                'success' => false,
                'error' => "Site #{$siteId} not found.",
                'steps' => [],
                'stats' => []
            ];
        }

        $steps = [];

        // 1. Endpoint Resolution
        $baseUrl = $site['base_url'];
        $rawSitemap = $customSitemapUrl ?: (!empty($site['sitemap_url']) ? $site['sitemap_url'] : $baseUrl);
        $initialTargetUrl = SitemapParser::resolveUrl($rawSitemap, $baseUrl);

        $steps[] = [
            'name' => 'Resolve Target Endpoint',
            'status' => 'ok',
            'detail' => 'Configured target endpoint: ' . htmlspecialchars($initialTargetUrl)
        ];

        // 2. Fetch & Parse XML Sitemap
        $startTime = microtime(true);
        $parser = $this->parser ?? new SitemapParser($this->db, $site['excluded_extensions'] ?? null);

        $urls = [];
        try {
            $urls = $parser->parse(
                $initialTargetUrl,
                $site['crawler_headers'] ?? null,
                $site['auth_username'] ?? null,
                $site['auth_password'] ?? null,
                $site
            );
        } catch (Exception $e) {
            error_log("SitemapSyncService error for site #{$siteId}: " . $e->getMessage());
        }

        $durationMs = (int)round((microtime(true) - $startTime) * 1000);
        $finalSitemapUrl = $parser->getLastResolvedSitemapUrl() ?: $initialTargetUrl;

        // If no URLs discovered, ensure root base_url is present if table is empty
        $existingPages = $this->pageRepo->getExistingNonJourneyPages($siteId);
        $existingUrls = array_keys($existingPages);

        if (empty($urls)) {
            if (empty($existingUrls)) {
                $this->pageRepo->insertNewPage($siteId, $baseUrl, 'new');
            }

            $steps[] = [
                'name' => 'Fetch & Parse Sitemap',
                'status' => 'error',
                'detail' => "Could not discover or parse valid XML sitemap at {$initialTargetUrl} (elapsed: {$durationMs}ms)."
            ];

            return [
                'success' => false,
                'error' => "No valid URLs discovered from sitemap at {$initialTargetUrl}.",
                'resolved_sitemap_url' => $finalSitemapUrl,
                'steps' => $steps,
                'stats' => [
                    'total_parsed' => 0,
                    'new_added' => empty($existingUrls) ? 1 : 0,
                    'restored' => 0,
                    'stale_removed' => 0,
                    'existing_kept' => count($existingUrls),
                    'excluded_by_extension' => 0
                ],
                'delta_preview' => [
                    'added' => empty($existingUrls) ? [$baseUrl] : [],
                    'total_added' => empty($existingUrls) ? 1 : 0,
                    'removed' => [],
                    'total_removed' => 0
                ]
            ];
        }

        $steps[] = [
            'name' => 'Fetch & Parse Sitemap',
            'status' => 'ok',
            'detail' => "Successfully retrieved and parsed " . count($urls) . " URL(s) from " . htmlspecialchars($finalSitemapUrl) . " in {$durationMs}ms."
        ];

        // 3. Calculate Delta Against Existing Database Inventory
        $sitemapUrlMap = array_flip($urls);

        $toAdd = [];
        $toRemove = [];
        $toRestore = [];
        $toExclude = [];
        $kept = [];
        $excludedCount = 0;

        foreach ($urls as $url) {
            $isExcluded = $parser->isExcluded($url);
            if ($isExcluded) {
                $excludedCount++;
            }

            if (!isset($existingPages[$url])) {
                $toAdd[] = [
                    'url' => $url,
                    'excluded' => $isExcluded
                ];
            } else {
                $currentStatus = $existingPages[$url];
                if ($isExcluded && $currentStatus !== 'excluded') {
                    $toExclude[] = $url;
                } elseif (!$isExcluded && $currentStatus === 'excluded') {
                    $toRestore[] = $url;
                }
                $kept[] = $url;
            }
        }

        foreach ($existingUrls as $existing) {
            if (!isset($sitemapUrlMap[$existing])) {
                $toRemove[] = $existing;
            }
        }

        $deltaDetail = count($toAdd) . " new URL(s) to add, " . count($toRemove) . " stale URL(s) to prune, " . count($kept) . " existing unchanged";
        if (!empty($toRestore)) {
            $deltaDetail .= " (" . count($toRestore) . " restored from excluded)";
        }
        if (!empty($toExclude)) {
            $deltaDetail .= " (" . count($toExclude) . " marked excluded)";
        }
        $deltaDetail .= ".";

        $steps[] = [
            'name' => 'Calculate Inventory Delta',
            'status' => 'ok',
            'detail' => $deltaDetail
        ];

        // 4. Apply Database Updates
        // Safety Guardrail: Do not prune if an established inventory (>20 pages) would lose >70% of its pages
        // down to very few pages (e.g. accidental single sub-sitemap or transient empty response).
        $isMassiveDrop = count($existingUrls) >= 20 && count($toRemove) > (count($existingUrls) * 0.7) && count($urls) < 15;
        if ($isMassiveDrop) {
            $steps[] = [
                'name' => 'Pruning Guardrail Triggered',
                'status' => 'warning',
                'detail' => 'Pruning suspended: sitemap returned ' . count($urls) . ' URL(s), which would delete ' . count($toRemove) . ' of ' . count($existingUrls) . ' pages (>70%). Verify that a root sitemap index is configured.'
            ];
            $toRemove = [];
        }

        if (!empty($toRemove)) {
            $this->pageRepo->deletePagesByUrls($siteId, $toRemove);
        }

        foreach ($toAdd as $item) {
            $status = $item['excluded'] ? 'excluded' : 'new';
            $this->pageRepo->insertNewPage($siteId, $item['url'], $status);
        }

        if (!empty($toRestore)) {
            $this->pageRepo->restorePagesToNew($siteId, $toRestore);
        }

        if (!empty($toExclude)) {
            $this->pageRepo->excludePagesByUrls($siteId, $toExclude);
        }

        // Persist discovered working sitemap URL if not set or changed.
        // Never persist a leaf/child sitemap pattern (e.g. sitemap_pages_1.xml, sitemap_metaobject_pages_1.xml).
        $isLeafChildSitemap = (bool)preg_match('/sitemap_[a-z0-9_-]+_\d+\.xml/i', $finalSitemapUrl);
        if ($finalSitemapUrl && !$isLeafChildSitemap && ($finalSitemapUrl !== ($site['sitemap_url'] ?? ''))) {
            try {
                $this->reportRepo->updateSite($siteId, ['sitemap_url' => $finalSitemapUrl]);
            } catch (Exception $ue) {
                // Non-critical if site settings update fails
            }
        }

        $commitDetail = "Committed changes to database: +" . count($toAdd) . " inserted, -" . count($toRemove) . " pruned";
        if (!empty($toRestore)) {
            $commitDetail .= ", " . count($toRestore) . " restored to active";
        }
        if (!empty($toExclude)) {
            $commitDetail .= ", " . count($toExclude) . " set to excluded";
        }
        $commitDetail .= ".";

        $steps[] = [
            'name' => 'Commit Database Updates',
            'status' => 'ok',
            'detail' => $commitDetail
        ];

        return [
            'success' => true,
            'message' => 'Sitemap inventory synchronized successfully.',
            'site_id' => $siteId,
            'resolved_sitemap_url' => $finalSitemapUrl,
            'urls' => $urls,
            'stats' => [
                'total_parsed' => count($urls),
                'new_added' => count($toAdd),
                'restored' => count($toRestore),
                'stale_removed' => count($toRemove),
                'existing_kept' => count($kept),
                'excluded_by_extension' => $excludedCount
            ],
            'steps' => $steps,
            'delta_preview' => [
                'added' => array_slice(array_column($toAdd, 'url'), 0, 50),
                'total_added' => count($toAdd),
                'removed' => array_slice($toRemove, 0, 50),
                'total_removed' => count($toRemove)
            ]
        ];
    }
}
