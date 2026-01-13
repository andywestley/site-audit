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

        try {
            // Updated status to processing (optional, but good for UI)
            
            // Fetch content
            $response = $this->client->get($url);
            $statusCode = $response->getStatusCode();
            $html = (string)$response->getBody();

            // Run Audit
            $results = $this->checker->check($html);
            // $results is likely an array of errors/warnings

            // Save results
            $this->saveResults($pageId, $results['errors'], 'error');
            $this->saveResults($pageId, $results['warnings'], 'warning');
            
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
            $this->logHistory($pageId, $statusCode, $success, $message, $duration);
        }
    }

    private function logHistory($pageId, $statusCode, $success, $message, $duration) {
        $stmt = $this->db->getPdo()->prepare("INSERT INTO scan_history (page_id, status_code, success, message, duration_ms) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$pageId, $statusCode, $success ? 1 : 0, $message, $duration]);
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
