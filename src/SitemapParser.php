<?php

namespace App;

use SimpleXMLElement;
use Exception;

class SitemapParser {
    private $db;
    private $exclusions = [];

    public function __construct($db = null) {
        $this->db = $db;
        if ($this->db) {
            $this->loadExclusions();
        }
    }

    private function loadExclusions() {
        try {
            $stmt = $this->db->getPdo()->query("SELECT value FROM settings WHERE key = 'excluded_extensions'");
            $val = $stmt->fetchColumn();
            if ($val) {
                $this->exclusions = array_map('trim', explode(',', strtolower($val)));
            }
        } catch (Exception $e) {
            // value might not exist yet
        }
    }
    public function parse($url) {
        $content = @file_get_contents($url);
        if ($content === false) {
            throw new Exception("Could not fetch sitemap from URL: " . $url);
        }

        $xml = new SimpleXMLElement($content);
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

        // Filter Exclusions
        if (!empty($this->exclusions)) {
            $urls = array_filter($urls, function($u) {
                $ext = strtolower(pathinfo(parse_url($u, PHP_URL_PATH), PATHINFO_EXTENSION));
                return !in_array($ext, $this->exclusions);
            });
        }

        return array_unique($urls);
    }
}
