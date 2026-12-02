<?php
/**
 * @file SitemapParser.php
 * @description Fetches and parses XML sitemaps for page discovery.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */

namespace App;

use SimpleXMLElement;
use Exception;

/**
 * XML Sitemap Parser
 */
class SitemapParser {
    /** @var Database|null */
    private $db;
    /** @var array List of excluded extensions. */
    private $exclusions = [];
    /** @var string|null Last successfully resolved sitemap URL */
    private ?string $lastResolvedSitemapUrl = null;
    /** @var bool Whether target host could not be resolved by DNS */
    private bool $hostUnresolvable = false;

    public function __construct($db = null, $exclusions = null) {
        $this->db = $db;
        if ($exclusions !== null) {
            $this->setExclusions($exclusions);
        } elseif ($this->db) {
            $this->loadExclusions();
        }
    }

    public function getLastResolvedSitemapUrl(): ?string {
        return $this->lastResolvedSitemapUrl;
    }

    public function setExclusions($exclusions): self {
        $normalize = function($item) {
            return ltrim(trim(strtolower((string)$item)), '.');
        };

        if (is_array($exclusions)) {
            $this->exclusions = array_values(array_filter(array_map($normalize, $exclusions), function($item) {
                return $item !== '';
            }));
        } elseif (is_string($exclusions)) {
            $this->exclusions = array_values(array_filter(array_map($normalize, explode(',', $exclusions)), function($item) {
                return $item !== '';
            }));
        } else {
            $this->exclusions = [];
        }
        return $this;
    }

    public function getExclusions(): array {
        return $this->exclusions;
    }

    private function loadExclusions() {
        try {
            $stmt = $this->db->getPdo()->query("SELECT value FROM settings WHERE `key` = 'excluded_extensions'");
            $val = $stmt->fetchColumn();
            if ($val) {
                $this->setExclusions($val);
            }
        } catch (Exception $e) {
            // value might not exist yet
        }
    }

    /**
     * Check if string looks like sitemap XML.
     */
    public static function isXmlContent(?string $content): bool {
        if ($content === null || $content === false || $content === '') return false;
        $trimmed = ltrim($content);
        return str_starts_with($trimmed, '<?xml') || str_starts_with($trimmed, '<urlset') || str_starts_with($trimmed, '<sitemapindex');
    }

    /**
     * Fetch raw content using cURL, with fallback to file_get_contents and Puppeteer.
     */
    private function fetchContent(string $url, $customHeaders = [], ?string $authUsername = null, ?string $authPassword = null, $siteConfig = null): ?string {
        $headerList = [
            "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 AccessibilityAnalyser/3.0",
            "Accept: application/xml, text/xml, */*;q=0.8",
            "Cache-Control: no-cache, no-store, must-revalidate",
            "Pragma: no-cache"
        ];

        $authType = $siteConfig['auth_type'] ?? 'none';
        if (!empty($authUsername) && !empty($authPassword) && $authType !== 'form') {
            $headerList[] = "Authorization: Basic " . base64_encode("$authUsername:$authPassword");
        }

        if (is_array($customHeaders)) {
            foreach ($customHeaders as $k => $v) {
                $headerList[] = "$k: $v";
            }
        } elseif (is_string($customHeaders)) {
            $decoded = json_decode($customHeaders, true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    $headerList[] = "$k: $v";
                }
            }
        }

        $httpCode = 0;
        $needsPuppeteerFallback = false;

        // 1. Try cURL (most reliable on PHP servers / Plesk, bypasses allow_url_fopen restrictions)
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headerList);

            if (!empty($authUsername) && !empty($authPassword) && $authType !== 'form') {
                curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
                curl_setopt($ch, CURLOPT_USERPWD, "$authUsername:$authPassword");
            }

            $curlResult = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErrNo = curl_errno($ch);
            curl_close($ch);

            if ($curlErrNo === 6 /* CURLE_COULDNT_RESOLVE_HOST */) {
                $this->hostUnresolvable = true;
                return null;
            }

            if ($curlResult !== false && $httpCode >= 200 && $httpCode < 400 && self::isXmlContent($curlResult)) {
                return $curlResult;
            }

            if ($curlResult === false || $httpCode === 403 || $httpCode === 401 || $httpCode === 503 ||
                (!empty($authType) && $authType === 'form' && is_string($curlResult) && str_contains(strtolower($curlResult), 'login'))) {
                $needsPuppeteerFallback = true;
            }
        } else {
            // 2. Try file_get_contents if cURL is not compiled into PHP
            $options = [
                "http" => [
                    "method" => "GET",
                    "header" => implode("\r\n", $headerList) . "\r\n",
                    "follow_location" => 1,
                    "timeout" => 15,
                    "ignore_errors" => true
                ],
                "ssl" => [
                    "verify_peer" => false,
                    "verify_peer_name" => false
                ]
            ];
            $context = stream_context_create($options);
            $fgcContent = @file_get_contents($url, false, $context);
            if ($fgcContent !== false && self::isXmlContent($fgcContent)) {
                return $fgcContent;
            }
            $needsPuppeteerFallback = true;
        }

        // 3. Fallback to Puppeteer (for Cloudflare challenges or authenticated sessions)
        if ($needsPuppeteerFallback && !$this->hostUnresolvable) {
            $fallbackContent = $this->fetchViaPuppeteer($url, $customHeaders, $authUsername, $authPassword, $siteConfig);
            if ($fallbackContent !== null && self::isXmlContent($fallbackContent)) {
                return $fallbackContent;
            }
        }

        return null;
    }

    /** @var int Internal recursion depth for sitemap index parsing */
    private int $parseDepth = 0;

    /**
     * Fetch and parse a sitemap URL.
     * 
     * @param string $url
     * @param array|string|null $customHeaders
     * @param string|null $authUsername
     * @param string|null $authPassword
     * @param array|null $siteConfig
     * @return array List of discovered absolute URLs.
     * @throws Exception If fetch fails.
     */
    public function parse($url, $customHeaders = [], ?string $authUsername = null, ?string $authPassword = null, $siteConfig = null) {
        $this->parseDepth++;
        try {
            $this->hostUnresolvable = false;
            $baseUrl = $siteConfig['base_url'] ?? $url;
            $resolvedUrl = self::resolveUrl($url, $baseUrl);

            $content = $this->fetchContent($resolvedUrl, $customHeaders, $authUsername, $authPassword, $siteConfig);

            // Auto-discovery fallback if the primary URL did not return valid XML and host is resolvable
            if ($content === null && !empty($baseUrl) && !$this->hostUnresolvable) {
                $candidates = [
                    self::resolveUrl('/audit-sitemap.xml', $baseUrl),
                    self::resolveUrl('/sitemap.xml', $baseUrl),
                    self::resolveUrl('/sitemap_index.xml', $baseUrl)
                ];

                // Also check robots.txt for Sitemap declaration
                $robotsUrl = self::resolveUrl('/robots.txt', $baseUrl);
                $robotsTxt = @file_get_contents($robotsUrl);
                if ($robotsTxt && preg_match_all('/^\s*Sitemap:\s*(https?:\/\/\S+)/mi', $robotsTxt, $matches)) {
                    foreach ($matches[1] as $robotSitemap) {
                        $robotSitemap = trim($robotSitemap);
                        if (!in_array($robotSitemap, $candidates)) {
                            array_unshift($candidates, $robotSitemap);
                        }
                    }
                }

                foreach ($candidates as $cand) {
                    if ($cand === $resolvedUrl) continue;
                    $candContent = $this->fetchContent($cand, $customHeaders, $authUsername, $authPassword, $siteConfig);
                    if ($candContent !== null) {
                        $content = $candContent;
                        $resolvedUrl = $cand;
                        break;
                    }
                }
            }

            if ($content === null) {
                return [];
            }

            // Only store the top-level parent sitemap URL so child sitemaps in an index do not overwrite it
            if ($this->parseDepth === 1) {
                $this->lastResolvedSitemapUrl = $resolvedUrl;
            }

            // Suppress XML errors
            libxml_use_internal_errors(true);

            try {
                $xml = new SimpleXMLElement($content);
            } catch (\Exception $e) {
                libxml_clear_errors();
                return [];
            }
            $urls = [];

            // Check for standard sitemap
            if (isset($xml->url)) {
                foreach ($xml->url as $urlElement) {
                    $rawLoc = trim((string)$urlElement->loc);
                    if ($rawLoc !== '') {
                        $urls[] = self::resolveUrl($rawLoc, $resolvedUrl);
                    }
                }
            }
            // Check for sitemap index
            elseif (isset($xml->sitemap)) {
                foreach ($xml->sitemap as $sitemap) {
                    $rawLoc = trim((string)$sitemap->loc);
                    if ($rawLoc !== '') {
                        $subSitemapUrl = self::resolveUrl($rawLoc, $resolvedUrl);
                        $subUrls = $this->parse($subSitemapUrl, $customHeaders, $authUsername, $authPassword, $siteConfig);
                        $urls = array_merge($urls, $subUrls);
                    }
                }
            }

            return array_values(array_unique($urls));
        } finally {
            $this->parseDepth--;
        }
    }

    /**
     * Resolves a potentially relative URL against a base URL.
     *
     * @param string $loc
     * @param string $baseUrl
     * @return string
     */
    public static function resolveUrl(string $loc, string $baseUrl): string {
        $loc = trim($loc);
        if ($loc === '') return '';
        if (preg_match('#^https?://#i', $loc)) {
            return $loc;
        }
        if (str_starts_with($loc, '//')) {
            $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';
            return $scheme . ':' . $loc;
        }

        $baseParts = parse_url($baseUrl);
        $scheme = $baseParts['scheme'] ?? 'https';
        $host = $baseParts['host'] ?? '';
        $port = isset($baseParts['port']) ? ':' . $baseParts['port'] : '';

        if (str_starts_with($loc, '/')) {
            return "{$scheme}://{$host}{$port}{$loc}";
        }

        $path = $baseParts['path'] ?? '/';
        $dir = preg_replace('#/[^/]*$#', '/', $path);
        if (!str_ends_with($dir, '/')) $dir .= '/';

        return "{$scheme}://{$host}{$port}{$dir}{$loc}";
    }

    private function fetchViaPuppeteer($url, $customHeaders = null, $authUsername = null, $authPassword = null, $siteConfig = null) {
        $nodeScript = __DIR__ . '/../worker/fetch_sitemap.js';
        if (!file_exists($nodeScript)) {
            return null;
        }

        $nodeBin = 'node';
        if ($this->db) {
            try {
                $stmt = $this->db->getPdo()->prepare("SELECT value FROM settings WHERE `key` = 'node_binary_path'");
                $stmt->execute();
                $configNode = $stmt->fetchColumn();
                if ($configNode && strlen($configNode) > 1) {
                    $isWin = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');
                    $isLinuxPath = str_starts_with($configNode, '/');
                    if ($isWin && $isLinuxPath) {
                        $nodeBin = 'node';
                    } else {
                        $nodeBin = $configNode;
                    }
                }
            } catch (\Exception $e) {
                // Ignore db issues
            }
        }

        // Auto-detect node binary on Linux if not explicitly configured in DB
        if ($nodeBin === 'node' && strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            $detected = @exec("which node");
            if ($detected && strlen(trim($detected)) > 0) {
                $nodeBin = trim($detected);
            } else {
                $possibleNodes = [
                    '/usr/bin/node',
                    '/usr/local/bin/node',
                    '/opt/plesk/node/24/bin/node',
                    '/opt/plesk/node/22/bin/node',
                    '/opt/plesk/node/20/bin/node',
                    '/opt/plesk/node/18/bin/node'
                ];
                foreach ($possibleNodes as $candNode) {
                    $ver = @shell_exec("$candNode -v 2>/dev/null");
                    if ($ver) {
                        $nodeBin = $candNode;
                        break;
                    }
                }
            }
        }

        $opts = [];
        if (!empty($siteConfig) && is_array($siteConfig)) {
            $opts['authType'] = $siteConfig['auth_type'] ?? ((!empty($siteConfig['auth_login_url']) || !empty($siteConfig['auth_user_selector'])) ? 'form' : 'none');
            $opts['baseUrl'] = $siteConfig['base_url'] ?? $url;
            $opts['authUsername'] = $siteConfig['auth_username'] ?? $authUsername;
            $opts['authPassword'] = $siteConfig['auth_password'] ?? $authPassword;
            $opts['authLoginUrl'] = $siteConfig['auth_login_url'] ?? null;
            $opts['authUserSelector'] = $siteConfig['auth_user_selector'] ?? null;
            $opts['authPassSelector'] = $siteConfig['auth_pass_selector'] ?? null;
            $opts['authSubmitSelector'] = $siteConfig['auth_submit_selector'] ?? null;
            $opts['cookieSelector'] = $siteConfig['cookie_selector'] ?? null;
            $opts['cookieStrategy'] = $siteConfig['cookie_strategy'] ?? 'default';
        } else {
            if (!empty($authUsername) && !empty($authPassword)) {
                $opts['username'] = $authUsername;
                $opts['password'] = $authPassword;
            }
        }
        if (!empty($customHeaders)) {
            $opts['headers'] = is_string($customHeaders) ? json_decode($customHeaders, true) : $customHeaders;
        }

        $optsJson = escapeshellarg(json_encode($opts));
        $nodeScript = str_replace('\\', '/', realpath($nodeScript));
        $escapedUrl = escapeshellarg($url);
        $cmd = "\"$nodeBin\" \"$nodeScript\" $escapedUrl $optsJson";
        
        $output = @shell_exec($cmd);
        if ($output && self::isXmlContent($output)) {
            return $output;
        }
        return null;
    }

    public function isExcluded($url) {
        if (empty($this->exclusions)) return false;
        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) return false;
        $ext = ltrim(strtolower(pathinfo($path, PATHINFO_EXTENSION)), '.');
        if ($ext === '') return false;
        return in_array($ext, $this->exclusions, true);
    }
}
