<?php

namespace App;

use GuzzleHttp\Client;
use P1ho\AccessibilityChecker\Handler;

class Scanner {
    private $db;
    private $checker;
    private $client;

    public function __construct(Database $db) {
        $this->db = $db;
        $this->checker = new Handler();
        $this->client = new Client(['timeout' => 10]);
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

            // Run Audit (Standard WCAG)
            $results = $this->checker->check($html);
            
            // Run Best Practice Audit
            $bpEvaluator = new BestPracticeEvaluator();
            $bpIssues = $bpEvaluator->evaluate($html);

            // Merge Results
            // Map BP issues to matching structure if needed
            // BP Evaluator already returns compatible structure
            // We need to clarify if 'notice' type is handled. 
            // The DB schema allows arbitrary strings for 'type' but UI might need update.
            
            $allErrors = $results['errors'];
            $allWarnings = $results['warnings'];
            
            foreach ($bpIssues as $bp) {
                if ($bp['type'] === 'warning' || $bp['type'] === 'error') {
                    $allWarnings[] = $bp; // Treat BP warnings as warnings
                } else {
                    // map notices to warnings for now, or ignore?
                    // Let's add them as warnings with specific code
                    $allWarnings[] = $bp;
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
            $message = $e->getMessage();
            if ($e->hasResponse()) {
                $statusCode = $e->getResponse()->getStatusCode();
            }
            $stmt = $this->db->getPdo()->prepare("UPDATE pages SET status = 'error' WHERE id = ?");
            $stmt->execute([$pageId]);
        } catch (\Exception $e) {
            $message = $e->getMessage();
            $stmt = $this->db->getPdo()->prepare("UPDATE pages SET status = 'error' WHERE id = ?");
            $stmt->execute([$pageId]);
        } finally {
            $duration = round((microtime(true) - $startTime) * 1000);
            $this->logHistory($pageId, $statusCode, $success, $message, $duration, $errorCount, $warningCount);
        }
    }

    private function logHistory($pageId, $statusCode, $success, $message, $duration, $errorCount, $warningCount) {
        $stmt = $this->db->getPdo()->prepare("INSERT INTO scan_history (page_id, status_code, success, message, duration_ms, error_count, warning_count) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$pageId, $statusCode, $success ? 1 : 0, $message, $duration, $errorCount, $warningCount]);
    }

    private function saveResults($pageId, $issues, $type) {
        $stmt = $this->db->getPdo()->prepare("INSERT INTO issues (page_id, code, message, selector, context, type) VALUES (?, ?, ?, ?, ?, ?)");

        foreach ($issues as $issue) {
            // p1ho structure might vary, adjusting for generic
            // Looking at generic structure: code, message, selector, context
            $code = $issue['code'] ?? 'UNKNOWN';
            $message = $issue['message'] ?? 'No description';
            $selector = $issue['selector'] ?? '';
            $context = $issue['context'] ?? '';

            $stmt->execute([$pageId, $code, $message, $selector, $context, $type]);
        }
    }
}
