<?php
// API: Ad-hoc Cookie Detection
// Wrapper for worker/cli_detect_cookies.js

require_once __DIR__ . '/../../db/database.php';
header('Content-Type: application/json');
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Check Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// Get input
$input = json_decode(file_get_contents('php://input'), true);
$url = $input['url'] ?? '';

if (empty($url)) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing URL']);
    exit;
}

// Validate URL
if (!filter_var($url, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid URL']);
    exit;
}

// Ensure Node is available
$nodeBinary = 'node'; // Or absolute path if needed
$workerScript = realpath(__DIR__ . '/../../worker/cli_detect_cookies.js');

if (!$workerScript || !file_exists($workerScript)) {
    http_response_code(500);
    echo json_encode(['error' => 'Worker script not found']);
    exit;
}

// Setup Command
// Ensure URL is safely escaped for shell
$escapedUrl = escapeshellarg($url);
$cmd = "$nodeBinary \"$workerScript\" $escapedUrl 2>&1";

// Execute
$output = [];
$returnVar = 0;
exec($cmd, $output, $returnVar);

// Parse Output
$fullOutput = implode("\n", $output);

// Attempt to find JSON in output (Node might output other logs)
// We look for the last line that looks like JSON
$jsonResult = null;
foreach (array_reverse($output) as $line) {
    $decoded = json_decode($line, true);
    if (json_last_error() === JSON_ERROR_NONE && isset($decoded['success'])) {
        $jsonResult = $decoded;
        break;
    }
}

if ($jsonResult) {
    if ($jsonResult['success']) {
        echo json_encode([
            'success' => true,
            'platform' => $jsonResult['platform'],
            'selector' => $jsonResult['selector']
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => $jsonResult['message'] ?? 'Detection failed',
            'error' => $jsonResult['error'] ?? null
        ]);
    }
} else {
    // Fallback error
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal Server Error',
        'details' => 'No JSON output from script',
        'raw_output' => $fullOutput,
        'cmd' => $cmd
    ]);
}
