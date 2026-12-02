<?php
/**
 * @file BestPracticeEvaluator.php
 * @description Custom engine for auditing accessibility best practices beyond WCAG.
 * 
 * @package Site Audit\Analytics
 * @author  Site Audit
 */

namespace App;

use DOMDocument;
use DOMXPath;

/**
 * Accessibility Best Practice Evaluator
 */
class BestPracticeEvaluator {
    
    /**
     * Evaluate an HTML string for best practice violations.
     * 
     * @param string $html
     * @return array List of issues found.
     */
    public function evaluate($html) {
        $issues = [];
        $dom = new DOMDocument();
        @$dom->loadHTML($html); // Suppress warnings for malformed HTML
        $xpath = new DOMXPath($dom);

        // 1. Broken ARIA References
        // Find all elements with aria-labelledby or aria-describedby
        $ariaNodes = $xpath->query('//*[@aria-labelledby] | //*[@aria-describedby]');
        foreach ($ariaNodes as $node) {
            foreach (['aria-labelledby', 'aria-describedby'] as $attr) {
                if ($node->hasAttribute($attr)) {
                    $ids = explode(' ', $node->getAttribute($attr));
                    foreach ($ids as $id) {
                        if (!$dom->getElementById($id)) {
                            $issues[] = [
                                'code' => 'BP.ARIA.BrokenRef',
                                'message' => "Broken ARIA reference: #$id does not exist.",
                                'selector' => $node->getNodePath(),
                                'context' => $dom->saveHTML($node),
                                'type' => 'warning'
                            ];
                        }
                    }
                }
            }
        }

        // 2. Suspicious Link Text
        $links = $xpath->query('//a');
        $suspiciousTexts = ['click here', 'read more', 'more', 'here', 'info'];
        foreach ($links as $link) {
            $text = trim(strtolower($link->textContent));
            if (in_array($text, $suspiciousTexts)) {
                $issues[] = [
                    'code' => 'BP.Link.SuspiciousText',
                    'message' => "Link text '$text' may not provide enough context.",
                    'selector' => $link->getNodePath(),
                    'context' => $dom->saveHTML($link),
                    'type' => 'warning'
                ];
            }
        }

        // 3. Skip Link Presence
        // Check if one of the first few links is a skip link
        $body = $dom->getElementsByTagName('body')->item(0);
        $hasSkipLink = false;
        if ($body) {
            $firstLinks = $xpath->query('//body//a[position() <= 3]');
            foreach ($firstLinks as $link) {
                $href = $link->getAttribute('href');
                if (strpos($href, '#') === 0 && (stripos($link->textContent, 'skip') !== false)) {
                    $hasSkipLink = true;
                    break;
                }
            }
        }
        if (!$hasSkipLink) {
            $issues[] = [
                'code' => 'BP.Nav.NoSkipLink',
                'message' => 'No "Skip to Content" link found among the first 3 links.',
                'selector' => 'body',
                'context' => 'N/A',
                'type' => 'notice' // Lower severity
            ];
        }

        // 4. Redundant ARIA Roles (Simplified check)
        // <nav role="navigation">, <header role="banner">, <footer role="contentinfo">
        $redundantChecks = [
            'nav' => 'navigation',
            'header' => 'banner',
            'footer' => 'contentinfo',
            'main' => 'main'
        ];
        foreach ($redundantChecks as $tag => $role) {
            $nodes = $xpath->query("//$tag" . "[@role='$role']");
            foreach ($nodes as $node) {
                $issues[] = [
                    'code' => 'BP.ARIA.RedundantRole',
                    'message' => "Redundant ARIA role '$role' on <$tag> element.",
                    'selector' => $node->getNodePath(),
                    'context' => $dom->saveHTML($node),
                    'type' => 'notice'
                ];
            }
        }

        return $issues;
    }
}
