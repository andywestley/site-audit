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
    /** @var array List of excluded extensions from settings. */
    private $exclusions = [];

    public function __construct($db = null) {
        $this->db = $db;
        if ($this->db) {
            $this->loadExclusions();
        }
    }

    private function loadExclusions() {
        try {
            $stmt = $this->db->getPdo()->query("SELECT value FROM settings WHERE `key` = 'excluded_extensions'");
            $val = $stmt->fetchColumn();
            if ($val) {
                $this->exclusions = array_values(array_filter(array_map('trim', explode(',', strtolower($val))), function($item) {
                    return $item !== '';
                }));
            }
        } catch (Exception $e) {
            // value might not exist yet
        }
    }
    /**
     * Fetch and parse a sitemap URL.
     * 
     * @param string $url
     * @param array|string|null $customHeaders
     * @param string|null $authUsername
     * @param string|null $authPassword
     * @return array List of discovered absolute URLs.
     * @throws Exception If fetch fails.
     */
    public function parse($url, $customHeaders = [], ?string $authUsername = null, ?string $authPassword = null) {
        $headers = [
            "User-Agent: Mozilla/5.0 (compatible; AccessibilityAnalyser/1.0; +https://accessibility.andrewwestley.co.uk/)",
            "Cache-Control: no-cache, no-store, must-revalidate",
            "Pragma: no-cache"
        ];

        if (!empty($authUsername) && !empty($authPassword)) {
            $headers[] = "Authorization: Basic " . base64_encode("$authUsername:$authPassword");
        }

        if (is_array($customHeaders)) {
            foreach ($customHeaders as $k => $v) {
                $headers[] = "$k: $v";
            }
        } elseif (is_string($customHeaders)) {
            $decoded = json_decode($customHeaders, true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    $headers[] = "$k: $v";
                }
            }
        }

        $options = [
             "http" => [
                 "method" => "GET",
                 "header" => implode("\r\n", $headers) . "\r\n"
             ]
        ];
        $context = stream_context_create($options);
        $content = @file_get_contents($url, false, $context);
        
        $useFallback = false;
        if ($content === false) {
            $useFallback = true;
        } else {
            $trimmed = ltrim($content);
            if (!str_starts_with($trimmed, '<?xml') && !str_starts_with($trimmed, '<urlset') && !str_starts_with($trimmed, '<sitemapindex')) {
                $useFallback = true;
            }
        }

        if ($useFallback) {
            $fallbackContent = $this->fetchViaPuppeteer($url, $customHeaders, $authUsername, $authPassword);
            if ($fallbackContent !== null) {
                $content = $fallbackContent;
            } elseif ($content === false) {
                throw new Exception("Could not fetch sitemap from URL (standard & fallback failed): " . $url);
            }
        }

        // Suppress XML errors
        libxml_use_internal_errors(true);

        try {
            // Basic check for XML content
            $trimmed = ltrim($content);
            if (!str_starts_with($trimmed, '<?xml') && !str_starts_with($trimmed, '<urlset') && !str_starts_with($trimmed, '<sitemapindex')) {
                return [];
            }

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
                    $urls[] = self::resolveUrl($rawLoc, $url);
                }
            }
        }
        // Check for sitemap index
        elseif (isset($xml->sitemap)) {
            foreach ($xml->sitemap as $sitemap) {
                $rawLoc = trim((string)$sitemap->loc);
                if ($rawLoc !== '') {
                    $subSitemapUrl = self::resolveUrl($rawLoc, $url);
                    $subUrls = $this->parse($subSitemapUrl, $customHeaders, $authUsername, $authPassword);
                    $urls = array_merge($urls, $subUrls);
                }
            }
        }

        return array_unique($urls);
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

    private function fetchViaPuppeteer($url, $customHeaders = null, $authUsername = null, $authPassword = null) {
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

        $opts = [];
        if (!empty($authUsername) && !empty($authPassword)) {
            $opts['username'] = $authUsername;
            $opts['password'] = $authPassword;
        }
        if (!empty($customHeaders)) {
            $opts['headers'] = is_string($customHeaders) ? json_decode($customHeaders, true) : $customHeaders;
        }

        $optsJson = escapeshellarg(json_encode($opts));
        $nodeScript = str_replace('\\', '/', realpath($nodeScript));
        $escapedUrl = escapeshellarg($url);
        $cmd = "\"$nodeBin\" \"$nodeScript\" $escapedUrl $optsJson";
        
        $output = @shell_exec($cmd);
        if ($output && (str_starts_with(ltrim($output), '<?xml') || str_starts_with(ltrim($output), '<urlset') || str_starts_with(ltrim($output), '<sitemapindex'))) {
            return $output;
        }
        return null;
    }

    public function isExcluded($url) {
        if (empty($this->exclusions)) return false;
        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) return false;
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === '') return false;
        return in_array($ext, $this->exclusions);
    }
}
