<?php

namespace App;

use GuzzleHttp\Client;
use App\Logger;


class Scanner {
    private $db;
    private $checker;
    private $client;
    private $logger;

    public function __construct(Database $db, Logger $logger) {
        $this->db = $db;
        $this->logger = $logger;
        $this->client = new Client(['timeout' => 10, 'verify' => false]);
    }

    public function scanPage($pageId, $url) {
        $startTime = microtime(true);
        $statusCode = 0;
        $success = false;
        $message = '';
        $errorCount = 0;
        $warningCount = 0;

        try {
            // Fetch content
            $response = $this->client->get($url);
            $statusCode = $response->getStatusCode();
            $html = (string)$response->getBody();

            // Fetch settings
            $stmt = $this->db->getPdo()->query("SELECT * FROM settings");
            $settings = array_merge(
                ['wcag_level' => 'AA', 'include_best_practices' => 1], 
                $stmt->fetchAll(\PDO::FETCH_KEY_PAIR)
            );

            // Run Audit (Standard WCAG via p1ho)
            $results = $this->runP1hoCheck($html, $url, $settings['wcag_level']);
            
            $allErrors = $results['errors'];
            $allWarnings = $results['warnings'];

            // Run Best Practice Audit (Conditional)
            if ($settings['include_best_practices'] == 1) {
                $bpEvaluator = new BestPracticeEvaluator();
                $bpIssues = $bpEvaluator->evaluate($html);
                
                foreach ($bpIssues as $bp) {
                    if ($bp['type'] === 'warning') {
                        $allWarnings[] = $bp;
                    } else {
                        $allWarnings[] = $bp; 
                    }
                }
            }

            // Clear previous issues for this page to avoid duplicates
            $this->db->getPdo()->prepare("DELETE FROM issues WHERE page_id = ?")->execute([$pageId]);

            // Save results
            $this->saveResults($pageId, $allErrors, 'error');
            $this->saveResults($pageId, $allWarnings, 'warning');
            
            $errorCount = count($allErrors);
            $warningCount = count($allWarnings);

            // Update page status
            $stmt = $this->db->getPdo()->prepare("UPDATE pages SET status = 'scanned', last_checked = DATETIME('now') WHERE id = ?");
            $stmt->execute([$pageId]);

            $success = true;
            $message = 'Scan successful';


        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $statusCode = 0;
            $shortMsg = $e->getMessage();

            if ($e->hasResponse()) {
                $statusCode = $e->getResponse()->getStatusCode();
                $reason = $e->getResponse()->getReasonPhrase();
                // Use a concise message to avoid logging full HTML response bodies
                $shortMsg = "HTTP $statusCode $reason";
            }
            
            $message = "Network Error: " . $shortMsg;

            // Log concise error to file
            $this->logger->error("Network error scanning $url: $shortMsg");
            
            $stmt = $this->db->getPdo()->prepare("UPDATE pages SET status = 'error' WHERE id = ?");
            $stmt->execute([$pageId]);
        } catch (\Throwable $e) {
            $message = "System Error: " . $e->getMessage();
            
            // Log detailed error to file
            $this->logger->error("Critical error scanning $url: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);

            $stmt = $this->db->getPdo()->prepare("UPDATE pages SET status = 'error' WHERE id = ?");
            $stmt->execute([$pageId]);
        } finally {
            $duration = round((microtime(true) - $startTime) * 1000);
            $this->logHistory($pageId, $statusCode, $success, $message, $duration, $errorCount, $warningCount);
            $this->logger->info("Scan complete for $url", ['success' => $success, 'duration' => $duration]);
        }
    }

    private function runP1hoCheck($html, $url, $wcagLevel = 'AA') {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        @$dom->loadHTML($html);

        $colorChecker = new \P1ho\AccessibilityChecker\ColorContrast\Checker($wcagLevel);
        $headingChecker = new \P1ho\AccessibilityChecker\HeadingStructure\Checker();
        $imgChecker = new \P1ho\AccessibilityChecker\ImageAccessibility\Checker();
        $linkChecker = new \P1ho\AccessibilityChecker\LinkAccessibility\Checker();

        $res1 = (array) $colorChecker->evaluate($dom);
        $res2 = (array) $headingChecker->evaluate($dom);
        $res3 = (array) $imgChecker->evaluate($dom);
        $res4 = (array) $linkChecker->evaluate($dom, $url);

        // Debug logging for result types
        // $this->logger->info("Res1 type: " . gettype($res1));
        
        // Merge results (assuming they return arrays of errors/warnings or similar structure)
        // p1ho returns: ['passed' => bool, 'errors' => [], 'warnings' => []]
        
        $errors = array_merge(
            $res1['errors'] ?? [],
            $res2['errors'] ?? [],
            $res3['errors'] ?? [],
            $res4['errors'] ?? []
        );

        $warnings = array_merge(
            $res1['warnings'] ?? [],
            $res2['warnings'] ?? [],
            $res3['warnings'] ?? [],
            $res4['warnings'] ?? []
        );

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    private function logHistory($pageId, $statusCode, $success, $message, $duration, $errorCount, $warningCount) {
        $stmt = $this->db->getPdo()->prepare("INSERT INTO scan_history (page_id, status_code, success, message, duration_ms, error_count, warning_count) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$pageId, $statusCode, $success ? 1 : 0, $message, $duration, $errorCount, $warningCount]);
    }

    private function saveResults($pageId, $issues, $type) {
        $pdo = $this->db->getPdo();

        // Get site_id and url for rule matching
        $stmt = $pdo->prepare("SELECT site_id, url FROM pages WHERE id = ?");
        $stmt->execute([$pageId]);
        $page = $stmt->fetch(\PDO::FETCH_ASSOC);
        $siteId = $page['site_id'];
        $pageUrl = $page['url'];

        // Pre-fetch all rules for this site to avoid N+1 queries
        $rules = $this->getSiteRemediationRules($siteId);

        $stmt = $pdo->prepare("
            INSERT INTO issues (page_id, code, message, selector, context, type, wcag_criteria, status, match_hash) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($issues as $issue) {
            $issue = (array) $issue;

            $code = isset($issue['type']) ? str_replace(' ', '_', strtoupper($issue['type'])) : 'UNKNOWN';
            $msg = $issue['recommendation'] ?? ($issue['message'] ?? 'Accessibility Issue');
            $selector = $issue['tag'] ?? '';
            $context = $issue['html'] ?? ($issue['text'] ?? '');
            
            // Generate stable hash
            $hash = $this->generateMatchHash($code, $selector, $context);

            // Determine status based on remediation rules
            $status = 'active';
            
            // Priority: Instance > Page > Site
            if (isset($rules['instance'][$pageUrl][$hash])) {
                $status = $rules['instance'][$pageUrl][$hash];
            } elseif (isset($rules['page'][$pageUrl][$hash])) {
                $status = $rules['page'][$pageUrl][$hash];
            } elseif (isset($rules['site'][$hash])) {
                $status = $rules['site'][$hash];
            }

            $stmt->execute([
                $pageId, 
                $code, 
                $msg, 
                $selector, 
                $context, 
                $type, 
                $this->getWcagCriteria($code),
                $status,
                $hash
            ]);
        }
    }

    private function generateMatchHash($code, $selector, $context) {
        // Normalize context to be resilient to minor whitespace changes
        $normalizedContext = preg_replace('/\s+/', ' ', trim($context));
        // Use a combination of code, selector and normalized context
        return hash('sha256', $code . '|' . $selector . '|' . $normalizedContext);
    }

    private function getSiteRemediationRules($siteId) {
        $pdo = $this->db->getPdo();
        $stmt = $pdo->prepare("SELECT scope, match_hash, page_url, new_status FROM remediation_rules WHERE site_id = ?");
        $stmt->execute([$siteId]);
        
        $rules = ['instance' => [], 'page' => [], 'site' => []];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $scope = $row['scope'];
            $hash = $row['match_hash'];
            $url = $row['page_url'];
            $status = $row['new_status'];

            if ($scope === 'site') {
                $rules['site'][$hash] = $status;
            } else {
                $rules[$scope][$url][$hash] = $status;
            }
        }
        return $rules;
    }

    private function getWcagCriteria($code) {
        $mapping = [
            // Image Accessibility
            'NO_ALT' => '1.1.1 Non-text Content',
            'EMPTY_ALT' => '1.1.1 Non-text Content',
            'FILENAME_ALT' => '1.1.1 Non-text Content',
            
            // Color Contrast
            'LOW_CONTRAST' => '1.4.3 Contrast (Minimum)',
            'INVALID_COLOR' => '4.1.1 Parsing (CSS Syntax)',
            'INVALID_SIZE' => '4.1.1 Parsing (CSS Syntax)',
            
            // Link Accessibility - Text
            'EMPTY_LINK' => '2.4.4 Link Purpose (In Context)',
            'POOR_LINK_TEXT' => '2.4.4 Link Purpose (In Context)',
            'URL_LINK_TEXT' => '2.4.4 Link Purpose (In Context)',
            
            // Link Accessibility - Quality/Best Practice
            'DEAD' => 'Best Practice (Broken Link)',
            'SLOW_CONNECTION' => 'Best Practice (Performance)',
            'REDIRECT' => 'Best Practice (SEO)',
            'DOMAIN_OVERLAP' => 'Best Practice (SEO)',
            'BAD_TEXT_LENGTH' => 'Best Practice (Usability)',
            'UNCLEAR_PDF_LINK' => '3.2.4 Consistent Identification',
            'UNCLEAR_DOWNLOAD_LINK' => '3.2.4 Consistent Identification',
            
            // Heading Structure
            'HEADING_SKIPPED' => '1.3.1 Info and Relationships',
            'NO_HEADING' => '1.3.1 Info and Relationships',

            // Best Practices (Custom codes)
            'BP.ARIA.BROKENREF' => '1.3.1 Info and Relationships',
            'BP.LINK.SUSPICIOUSTEXT' => '2.4.4 Link Purpose (In Context)',
            'BP.NAV.NOSKIPLINK' => '2.4.1 Bypass Blocks',
            'BP.ARIA.REDUNDANTROLE' => '4.1.1 Parsing'
        ];

        return $mapping[$code] ?? 'Best Practice / Other';
    }
}
