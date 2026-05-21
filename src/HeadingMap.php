<?php
/**
 * @file HeadingMap.php
 * @description Extracts and visualizes the heading hierarchy for accessibility auditing.
 * 
 * @package Site Audit\Analytics
 * @author  Site Audit
 */

namespace App;

use DOMDocument;
use DOMXPath;

/**
 * Heading Hierarchy Visualizer
 */
class HeadingMap
{
    /**
     * Extracts the heading hierarchy from a URL and identifies the target heading based on a snippet.
     *
     * @param string $url The URL to fetch.
     * @param string $targetSnippet The HTML snippet of the specific issue element.
     * @return array|null Returns an array of heading objects or null on failure.
     */
    public static function getHierarchy(string $url, string $targetSnippet): ?array
    {
        // 1. Fetch HTML
        // Use a stream context with a user agent to mimic a browser
        $opts = [
            "http" => [
                "method" => "GET",
                "header" => "User-Agent: AccessibilityAnalyser/1.0 (HierarchyMapper)\r\n"
            ]
        ];
        $context = stream_context_create($opts);
        $html = @file_get_contents($url, false, $context);

        if ($html === false) {
            return null;
        }

        // 2. Parse HTML
        $dom = new DOMDocument();
        // Suppress warnings for malformed HTML (common in the wild)
        libxml_use_internal_errors(true);
        // Load HTML with options to handle encoding better if possible, but loadHTML is standard
        $dom->loadHTML($html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        // 3. Find all Headings and the Target
        // We want all h1-h6 elements in document order
        $headings = $xpath->query('//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]');
        
        if ($headings->length === 0) {
            return null;
        }

        $map = [];
        $targetIndex = -1;

        // Clean the target snippet for comparison (sometimes attributes order differs, 
        // so maybe we rely on text content or a fuzzy match if exact fails)
        // For now, let's try to match the snippet somewhat loosely or exact.
        // Axe usually gives the opening tag or outerHTML.
        // Let's normalize spaces.
        $normSnippet = self::normalizeString($targetSnippet);

        foreach ($headings as $index => $node) {
            $tagName = strtolower($node->nodeName);
            $level = (int)substr($tagName, 1);
            $text = trim($node->textContent);
            // Limit text length for display
            $shortText = mb_strlen($text) > 40 ? mb_substr($text, 0, 37) . '...' : $text;

            // Check if this node matches the target
            // Comparison strategy: 
            // 1. Try checking if node outerHTML matches snippet.
            // DOMNode doesn't have outerHTML directly in PHP < 8.1 without a helper, 
            // but saveHTML($node) works.
            $nodeHtml = $dom->saveHTML($node);
            $normNodeHtml = self::normalizeString($nodeHtml);

            $isTarget = false;
            
            // Exact match of normalized HTML
            if (strpos($normNodeHtml, $normSnippet) !== false || strpos($normSnippet, $normNodeHtml) !== false) {
                $isTarget = true;
            } 
            // Fallback: if snippet is just the opening tag (often true for axe), check that.
            // But axe snippet is usually full element for headers.
            
            if ($isTarget) {
                $targetIndex = $index;
            }

            $map[] = [
                'level' => $level,
                'text' => $shortText,
                'is_target' => $isTarget
            ];
        }

        // 4. Return the relevant slice
        // If target found, show context (e.g., 2 before, 2 after, plus the target)
        // Or maybe show the whole path up to the target?
        // "Visualize skipped heading levels" implies showing the gap.
        // E.g. H2 -> H4. We should show the H2 and the H4.
        
        if ($targetIndex !== -1) {
            // Logic to prune the list if it's too long?
            // For now, let's return a "smart slice". 
            // We definitely want the target and its immediate anomalies.
            // But a simple window around the target is safer for general context.
            
            // Let's get 3 items before and 3 items after
            $start = max(0, $targetIndex - 3);
            $end = min(count($map) - 1, $targetIndex + 3);
            
            // Extract slice
            $result = [];
            for ($i = $start; $i <= $end; $i++) {
                $result[] = $map[$i];
            }
            return $result;
        }

        // If specific target not found (maybe snippet mismatch), return null or maybe just the headings?
        // Better to return null to avoid confusion.
        return null;
    }

    private static function normalizeString($str) {
        // Remove newlines and extra spaces
        return trim(preg_replace('/\s+/', ' ', $str));
    }
}
