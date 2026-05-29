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
                $this->exclusions = array_map('trim', explode(',', strtolower($val)));
            }
        } catch (Exception $e) {
            // value might not exist yet
        }
    }
    /**
     * Fetch and parse a sitemap URL.
     * 
     * @param string $url
     * @return array List of discovered absolute URLs.
     * @throws Exception If fetch fails.
     */
    public function parse($url) {
        $options = [
             "http" => [
                 "method" => "GET",
                 "header" => "User-Agent: Mozilla/5.0 (compatible; AccessibilityAnalyser/1.0; +https://accessibility.andrewwestley.co.uk/)\r\n" .
                             "Cache-Control: no-cache, no-store, must-revalidate\r\n" .
                             "Pragma: no-cache\r\n"
             ]
        ];
        $context = stream_context_create($options);
        $content = @file_get_contents($url, false, $context);
        if ($content === false) {
            throw new Exception("Could not fetch sitemap from URL: " . $url);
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
                $urls[] = (string)$urlElement->loc;
            }
        }
        // Check for sitemap index
        elseif (isset($xml->sitemap)) {
            foreach ($xml->sitemap as $sitemap) {
                // Recursively parse sub-sitemaps (basic implementation)
                // For MVP, we might just add them or throw a note, but let's try to fetch
                $subUrls = $this->parse((string)$sitemap->loc);
                $urls = array_merge($urls, $subUrls);
            }
        }

        return array_unique($urls);
    }

    public function isExcluded($url) {
        if (empty($this->exclusions)) return false;
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        return in_array($ext, $this->exclusions);
    }
}
