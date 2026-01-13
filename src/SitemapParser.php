<?php

namespace App;

use SimpleXMLElement;
use Exception;

class SitemapParser {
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

        return array_unique($urls);
    }
}
