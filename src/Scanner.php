<?php
/**
 * @file Scanner.php
 * @description Core scanning engine for standard static analysis.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */

namespace App;

use GuzzleHttp\Client;
use App\Logger;

/**
 * Static Analysis Scanner
 */
class Scanner {
    /** @var Database */
    private $db;
    /** @var mixed Placeholder for checker logic. */
    private $checker;
    /** @var \GuzzleHttp\Client */
    private $client;
    /** @var Logger */
    private $logger;

    public function __construct(Database $db, Logger $logger) {
        $this->db = $db;
        $this->logger = $logger;
        $this->client = new Client(['timeout' => 10, 'verify' => false]);
    }

    /**
     * Perform a static scan on a single page.
     * 
     * @param int $pageId
     * @param string $url
     * @return void
     */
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
            $results = $this->runStaticAudit($html, $url, $settings['wcag_level']);
            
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

            // Tag Sophisticated Static Checks as 'heuristic' for Interaction Stability score
            foreach ($results['errors'] as &$e) $e['source_type'] = 'heuristic';
            foreach ($results['warnings'] as &$w) $w['source_type'] = 'heuristic';
            foreach ($bpIssues as &$bp) $bp['source_type'] = 'heuristic';

            // Save results
            $this->saveResults($pageId, $allErrors, 'error', 'static');
            $this->saveResults($pageId, $allWarnings, 'warning', 'static');
            $this->saveResults($pageId, $results['errors'], 'error', 'heuristic');
            $this->saveResults($pageId, $results['warnings'], 'warning', 'heuristic');
            $this->saveResults($pageId, $bpIssues, 'warning', 'heuristic');
            
            $errorCount = count($allErrors);
            $warningCount = count($allWarnings);

// Placeholder - Aborting to search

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

    private function runStaticAudit($html, $url, $wcagLevel = 'AA') {
        $phpAlly = new \CidiLabs\PhpAlly\PhpAlly();
        $rules = $phpAlly->getRuleIds();
        
        // Filter rules if needed (e.g. by WCAG level if the library supported it natively, 
        // but PhpAlly runs all rules and we filter/map later)
        $report = $phpAlly->checkMany($html, $rules);
        
        $errors = [];
        $warnings = [];

        foreach ($report->getIssues() as $issue) {
            /** @var \CidiLabs\PhpAlly\PhpAllyIssue $issue */
            $ruleId = $issue->getRuleId();
            $baseRuleName = basename(str_replace('\\', '/', $ruleId));
            
            $issueData = [
                'type' => $baseRuleName,
                'message' => $baseRuleName, // Will be mapped to a readable string if possible
                'tag' => $issue->getElement() ? $issue->getElement()->tagName : '',
                'html' => $issue->getHtml(),
                'source_type' => 'static'
            ];

            // Mapping to error/warning
            // Simple logic: most are errors, some are warnings.
            // In a real app we'd have a mapping table.
            if (strpos($baseRuleName, 'Has') !== false || strpos($baseRuleName, 'Must') !== false) {
                $errors[] = $issueData;
            } else {
                $warnings[] = $issueData;
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    private function logHistory($pageId, $statusCode, $success, $message, $duration, $errorCount, $warningCount) {
        $stmt = $this->db->getPdo()->prepare("INSERT INTO scan_history (page_id, status_code, success, message, duration_ms, error_count, warning_count) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$pageId, $statusCode, $success ? 1 : 0, $message, $duration, $errorCount, $warningCount]);
    }

    /**
     * Save scan results to the database.
     * 
     * @param int $pageId
     * @param array $issues
     * @param string $type Violation type (error/warning).
     * @param string $sourceType Analysis engine source.
     * @return void
     */
    private function saveResults($pageId, $issues, $type, $sourceType = 'static') {
        $pdo = $this->db->getPdo();

        // Get site_id and url for rule matching
        $stmt = $pdo->prepare("SELECT site_id, url FROM pages WHERE id = ?");
        $stmt->execute([$pageId]);
        $page = $stmt->fetch(\PDO::FETCH_ASSOC);
        $siteId = $page['site_id'];
        $pageUrl = $page['url'];

        // Pre-fetch all rules for this site to avoid N+1 queries
        $rules = $this->getSiteRemediationRules($siteId);
        $tagRepo = new TagRepository($this->db);
        $tagRules = $tagRepo->getSiteTagRules($siteId);

        $stmt = $pdo->prepare("
            INSERT INTO issues (page_id, code, message, selector, context, type, wcag_criteria, status, match_hash, source_type, tags) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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
            
            // Priority: Instance > Page > Site (by Hash), then Instance > Page > Site (by CSS Selector)
            if (isset($rules['instance'][$pageUrl][$hash])) {
                $status = $rules['instance'][$pageUrl][$hash];
            } elseif (isset($rules['page'][$pageUrl][$hash])) {
                $status = $rules['page'][$pageUrl][$hash];
            } elseif (isset($rules['site'][$hash])) {
                $status = $rules['site'][$hash];
            } else {
                // Check CSS selector rules using hierarchical matching
                $matchedSelectorStatus = null;
                
                // 1. Instance-level selector rules
                if (isset($rules['selector']['instance'][$pageUrl])) {
                    foreach ($rules['selector']['instance'][$pageUrl] as $ruleSelector => $ruleStatus) {
                        if (ViolationRepository::matchSelector($selector, $ruleSelector)) {
                            $matchedSelectorStatus = $ruleStatus;
                            break;
                        }
                    }
                }
                
                // 2. Page-level selector rules
                if ($matchedSelectorStatus === null && isset($rules['selector']['page'][$pageUrl])) {
                    foreach ($rules['selector']['page'][$pageUrl] as $ruleSelector => $ruleStatus) {
                        if (ViolationRepository::matchSelector($selector, $ruleSelector)) {
                            $matchedSelectorStatus = $ruleStatus;
                            break;
                        }
                    }
                }
                
                // 3. Site-level selector rules
                if ($matchedSelectorStatus === null && isset($rules['selector']['site'])) {
                    foreach ($rules['selector']['site'] as $ruleSelector => $ruleStatus) {
                        if (ViolationRepository::matchSelector($selector, $ruleSelector)) {
                            $matchedSelectorStatus = $ruleStatus;
                            break;
                        }
                    }
                }
                
                if ($matchedSelectorStatus !== null) {
                    $status = $matchedSelectorStatus;
                }
            }

            // Resolve persistent tags based on tag rules
            $assignedTags = TagRepository::resolveTagsForOccurrence($tagRules, $pageUrl, $hash, $selector, $code);
            $tagsStr = !empty($assignedTags) ? implode(',', $assignedTags) : null;

            $stmt->execute([
                $pageId, 
                $code, 
                $msg, 
                $selector, 
                $context, 
                $type, 
                $this->getWcagCriteria($code),
                $status,
                $hash,
                $issue['source_type'] ?? $sourceType,
                $tagsStr
            ]);
        }
    }

    private function generateMatchHash($code, $selector, $context) {
        $stableContext = trim($context ?? '');
        if (str_contains($stableContext, '|||')) {
            $parts = explode('|||', $stableContext);
            $snippet = trim($parts[0] ?? '');
            $message = trim($parts[1] ?? '');
            $metaHtml = '';
            if (!empty($parts[2])) {
                $meta = json_decode($parts[2], true);
                if (!empty($meta['html'])) {
                    $metaHtml = trim($meta['html']);
                }
            }
            $stableContext = "{$snippet}|{$message}" . ($metaHtml ? "|{$metaHtml}" : "");
        }
        $normalizedContext = preg_replace('/\s+/', ' ', $stableContext);
        return hash('sha256', ($code ?? '') . '|' . ($selector ?? '') . '|' . $normalizedContext);
    }

    private function getSiteRemediationRules($siteId) {
        $pdo = $this->db->getPdo();
        $stmt = $pdo->prepare("SELECT scope, match_hash, page_url, new_status, css_selector FROM remediation_rules WHERE site_id = ?");
        $stmt->execute([$siteId]);
        
        $rules = ['instance' => [], 'page' => [], 'site' => [], 'selector' => ['instance' => [], 'page' => [], 'site' => []]];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $scope = $row['scope'];
            $hash = $row['match_hash'];
            $url = $row['page_url'];
            $status = $row['new_status'];
            $cssSelector = $row['css_selector'];

            if (!empty($cssSelector)) {
                if ($scope === 'site') {
                    $rules['selector']['site'][$cssSelector] = $status;
                } else {
                    $rules['selector'][$scope][$url][$cssSelector] = $status;
                }
            } else {
                if ($scope === 'site') {
                    $rules['site'][$hash] = $status;
                } else {
                    $rules[$scope][$url][$hash] = $status;
                }
            }
        }
        return $rules;
    }

    private function getWcagCriteria($code) {
        $mapping = [
            // Standard internal codes (normalized)
            'NO_ALT' => 'wcag2a,wcag111',
            'EMPTY_ALT' => 'wcag2a,wcag111',
            'FILENAME_ALT' => 'wcag2a,wcag111',
            'LOW_CONTRAST' => 'wcag2aa,wcag143',
            'EMPTY_LINK' => 'wcag2a,wcag244',
            'POOR_LINK_TEXT' => 'wcag2a,wcag244',
            'URL_LINK_TEXT' => 'wcag2a,wcag244',
            'HEADING_SKIPPED' => 'wcag2a,wcag131',
            'NO_HEADING' => 'wcag2a,wcag131',
            'BP.ARIA.BROKENREF' => 'wcag2a,wcag131',
            'BP.LINK.SUSPICIOUSTEXT' => 'wcag2a,wcag244',
            'BP.NAV.NOSKIPLINK' => 'wcag2a,wcag241',
            'BP.ARIA.REDUNDANTROLE' => 'wcag2a,wcag411',

            // Axe-core style codes (as seen in user diagnostics)
            'color-contrast' => 'wcag2aa,wcag143',
            'color-contrast-image-overlay' => 'wcag2aa,wcag143',
            'region' => 'wcag2a,wcag131',
            'color-contrast-enhanced' => 'wcag2aaa,wcag146',
            'landmark-one-main' => 'wcag2a,wcag131',
            'tabindex' => 'wcag2a,wcag211',
            'label' => 'wcag2a,wcag412',
            'frame-title' => 'wcag2a,wcag241',
            'image-alt' => 'wcag2a,wcag111',
            // PhpAlly rule mappings
            'AnchorMustContainText' => 'wcag2a,wcag244',
            'AnchorSuspiciousLinkText' => 'wcag2a,wcag244',
            'HeadingsInOrder' => 'wcag2a,wcag131',
            'ImageHasAlt' => 'wcag2a,wcag111',
            'CssTextHasContrast' => 'wcag2aa,wcag143',
            'NoHeadings' => 'wcag2a,wcag131',
            'TableDataShouldHaveTableHeader' => 'wcag2a,wcag131',
            'TableHeaderShouldHaveScope' => 'wcag2a,wcag131',
            'VideoProvidesCaptions' => 'wcag2a,wcag122',
            // Neurodivergence scanner mappings
            'COG.NO_ZOOM' => 'wcag2aa,wcag144',
            'COG.JUSTIFIED_TEXT' => 'wcag2aaa,wcag148',
            'COG.ABS_FONT_SIZE' => 'wcag2aa,wcag144',
            'COG.TARGET_SIZE' => 'wcag22aa,wcag258',
            'COG.WALL_OF_TEXT' => 'wcag2aaa,wcag148',
            'COG.BLOCKED_PASTE' => 'wcag22aa,wcag338',
            'COG.COMPLEX_WORDING' => 'wcag2aaa,wcag315',
            'COG.RAPID_FLASHING' => 'wcag2a,wcag231',
            'COG.COLOR_DEPENDENCY' => 'wcag2a,wcag141',
        ];

        return $mapping[$code] ?? 'best-practice';
    }
}
