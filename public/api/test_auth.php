<?php
/**
 * @file test_auth.php
 * @description API endpoint for testing and diagnosing authentication configurations (Basic Auth, Form Login, Custom Headers).
 * 
 * @package Site Audit\API\Auth
 * @author  Site Audit
 */

header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$auth = new Auth($db);

// Authorization Check
$auth->requireLogin();

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);
if (empty($data) || !is_array($data)) {
    $data = !empty($_POST) ? $_POST : $_GET;
}

$authType = $data['auth_type'] ?? 'none';
$baseUrl = trim($data['base_url'] ?? '');
$testUrl = trim($data['test_url'] ?? '');
$username = trim($data['auth_username'] ?? '');
$password = trim($data['auth_password'] ?? '');
$loginUrl = trim($data['auth_login_url'] ?? '');
$userSelector = trim($data['auth_user_selector'] ?? '');
$passSelector = trim($data['auth_pass_selector'] ?? '');
$submitSelector = trim($data['auth_submit_selector'] ?? '');
$crawlerHeaders = $data['crawler_headers'] ?? null;
$siteId = !empty($data['site_id']) ? (int)$data['site_id'] : null;
if (!$siteId && !empty($baseUrl)) {
    try {
        $stmt = $db->getPdo()->prepare("SELECT id FROM sites WHERE base_url = ? OR ? LIKE (base_url || '%') LIMIT 1");
        $stmt->execute([rtrim($baseUrl, '/'), rtrim($baseUrl, '/') . '/']);
        $fetched = $stmt->fetchColumn();
        if ($fetched) {
            $siteId = (int)$fetched;
        }
    } catch (Exception $e) {}
}

// Fallback to database stored credentials if not supplied in test payload
if ($siteId && (empty($password) || empty($username) || empty($testUrl) || empty($loginUrl))) {
    try {
        $stmt = $db->getPdo()->prepare("SELECT auth_type, auth_username, auth_password, auth_login_url, auth_user_selector, auth_pass_selector, auth_submit_selector, auth_test_url FROM sites WHERE id = ?");
        $stmt->execute([$siteId]);
        $dbSite = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($dbSite) {
            if (empty($password) && !empty($dbSite['auth_password'])) {
                $password = $dbSite['auth_password'];
            }
            if (empty($username) && !empty($dbSite['auth_username'])) {
                $username = $dbSite['auth_username'];
            }
            if (empty($testUrl) && !empty($dbSite['auth_test_url'])) {
                $testUrl = $dbSite['auth_test_url'];
            }
            if (empty($loginUrl) && !empty($dbSite['auth_login_url'])) {
                $loginUrl = $dbSite['auth_login_url'];
            }
            if (empty($userSelector) && !empty($dbSite['auth_user_selector'])) {
                $userSelector = $dbSite['auth_user_selector'];
            }
            if (empty($passSelector) && !empty($dbSite['auth_pass_selector'])) {
                $passSelector = $dbSite['auth_pass_selector'];
            }
            if (empty($submitSelector) && !empty($dbSite['auth_submit_selector'])) {
                $submitSelector = $dbSite['auth_submit_selector'];
            }
        }
    } catch (Exception $e) {}
}

// Parse custom headers
$headers = [];
if (!empty($crawlerHeaders)) {
    if (is_string($crawlerHeaders)) {
        $decoded = json_decode($crawlerHeaders, true);
        if (is_array($decoded)) $headers = $decoded;
    } elseif (is_array($crawlerHeaders)) {
        $headers = $crawlerHeaders;
    }
}

// Robust URL resolution helper
function resolveAuthTestUrl(string $base, string $relative): string {
    if (empty($relative)) return $base;
    if (str_starts_with($relative, 'http://') || str_starts_with($relative, 'https://')) {
        return $relative;
    }
    $parsed = parse_url($base);
    if (!isset($parsed['scheme']) || !isset($parsed['host'])) {
        return rtrim($base, '/') . '/' . ltrim($relative, '/');
    }
    $origin = $parsed['scheme'] . '://' . $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
    if (str_starts_with($relative, '/')) {
        return $origin . $relative;
    }
    $path = $parsed['path'] ?? '/';
    if (!str_ends_with($path, '/')) {
        $path = dirname($path);
        if ($path === '\\' || $path === '.') $path = '/';
    }
    return $origin . rtrim($path, '/') . '/' . $relative;
}

$effectiveBase = !empty($baseUrl) ? $baseUrl : (!empty($loginUrl) ? $loginUrl : '');
$targetUrl = !empty($testUrl) ? resolveAuthTestUrl($effectiveBase, $testUrl) : $effectiveBase;
if (empty($targetUrl) && empty($loginUrl)) {
    echo json_encode([
        'success' => false,
        'message' => 'Please provide a Site URL or Login URL to test.',
        'steps' => [
            ['name' => 'Configuration Check', 'status' => 'error', 'detail' => 'Missing target URL or Base URL.']
        ]
    ]);
    exit;
}

try {
    if ($authType === 'basic') {
        // ==========================================
        // 1. TEST HTTP BASIC AUTHENTICATION
        // ==========================================
        $steps = [];
        $steps[] = [
            'name' => 'Prepare Request',
            'status' => 'ok',
            'detail' => 'Configured HTTP Basic Authentication headers for user: ' . htmlspecialchars($username)
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $targetUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'AccessibilityAnalyser/3.0 (AuthTester)');

        if (!empty($username) || !empty($password)) {
            curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_USERPWD, "$username:$password");
        }

        $httpHeaders = [];
        foreach ($headers as $k => $v) {
            $httpHeaders[] = "$k: $v";
        }
        if (!empty($httpHeaders)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $httpHeaders);
        }

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            $steps[] = [
                'name' => 'Execute Connection',
                'status' => 'error',
                'detail' => 'Network error: ' . htmlspecialchars($curlError)
            ];
            echo json_encode([
                'success' => false,
                'auth_type' => 'basic',
                'target_status' => 0,
                'target_url' => $effectiveUrl,
                'message' => 'Connection failed: ' . $curlError,
                'steps' => $steps
            ]);
            exit;
        }

        if ($httpCode === 401) {
            $steps[] = [
                'name' => 'Server Response',
                'status' => 'error',
                'detail' => 'HTTP 401 Unauthorized: Server rejected the username or password.'
            ];
            echo json_encode([
                'success' => false,
                'auth_type' => 'basic',
                'target_status' => 401,
                'target_url' => $effectiveUrl,
                'message' => 'HTTP 401 Unauthorized: Invalid credentials.',
                'steps' => $steps
            ]);
            exit;
        }

        if ($httpCode === 403) {
            $steps[] = [
                'name' => 'Server Response',
                'status' => 'error',
                'detail' => 'HTTP 403 Forbidden: Access denied.'
            ];
            echo json_encode([
                'success' => false,
                'auth_type' => 'basic',
                'target_status' => 403,
                'target_url' => $effectiveUrl,
                'message' => 'HTTP 403 Forbidden.',
                'steps' => $steps
            ]);
            exit;
        }

        $steps[] = [
            'name' => 'Server Response',
            'status' => 'ok',
            'detail' => "HTTP {$httpCode} OK - Successfully accessed " . htmlspecialchars($effectiveUrl)
        ];

        echo json_encode([
            'success' => true,
            'auth_type' => 'basic',
            'target_status' => $httpCode,
            'target_url' => $effectiveUrl,
            'message' => 'HTTP Basic Authentication verified successfully (HTTP ' . $httpCode . ')',
            'steps' => $steps
        ]);
        exit;

    } elseif ($authType === 'form') {
        // ==========================================
        // 2. TEST FORM-BASED AUTHENTICATION
        // ==========================================
        $nodeBin = 'node';
        try {
            $stmt = $db->getPdo()->query("SELECT value FROM settings WHERE `key` = 'node_binary_path'");
            $val = $stmt->fetchColumn();
            if ($val && strlen($val) > 1) {
                $isWin = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');
                $isLinuxPath = str_starts_with($val, '/');
                if (!($isWin && $isLinuxPath)) {
                    $nodeBin = $val;
                }
            }
        } catch (Exception $e) {}

        // Auto-detect Plesk node path on Linux
        if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN' && $nodeBin === 'node') {
            foreach (['/opt/plesk/node/24/bin/node', '/opt/plesk/node/22/bin/node', '/opt/plesk/node/20/bin/node', '/usr/bin/node', '/usr/local/bin/node'] as $candidate) {
                if (file_exists($candidate) && is_executable($candidate)) {
                    $nodeBin = $candidate;
                    break;
                }
            }
        }

        $scriptPath = __DIR__ . '/../../worker/test_form_auth.js';
        if (!file_exists($scriptPath)) {
            echo json_encode([
                'success' => false,
                'error' => 'Diagnostic script test_form_auth.js not found.'
            ]);
            exit;
        }

        $payload = [
            'siteId' => $siteId,
            'authType' => 'form',
            'baseUrl' => $baseUrl,
            'testUrl' => $targetUrl,
            'authUsername' => $username,
            'authPassword' => $password,
            'authLoginUrl' => $loginUrl,
            'authUserSelector' => $userSelector ?: null,
            'authPassSelector' => $passSelector ?: null,
            'authSubmitSelector' => $submitSelector ?: null,
            'headers' => $headers
        ];

        $encodedPayload = base64_encode(json_encode($payload));
        $escapedNodeBin = escapeshellcmd($nodeBin);
        $escapedScript = escapeshellarg(realpath($scriptPath));
        $escapedArg = escapeshellarg("base64:$encodedPayload");

        $cmd = "$escapedNodeBin $escapedScript $escapedArg 2>&1";
        $output = shell_exec($cmd);

        $parsed = json_decode($output, true);
        if (!$parsed && ($start = strpos($output, '{')) !== false && ($end = strrpos($output, '}')) !== false) {
            $parsed = json_decode(substr($output, $start, $end - $start + 1), true);
        }
        if ($parsed && isset($parsed['steps'])) {
            echo json_encode($parsed);
            exit;
        }

        // Fallback error
        echo json_encode([
            'success' => false,
            'auth_type' => 'form',
            'message' => 'Failed to parse diagnostic output.',
            'raw_output' => $output,
            'steps' => [
                ['name' => 'Process Execution', 'status' => 'error', 'detail' => 'Output: ' . substr($output ?? '', 0, 300)]
            ]
        ]);
        exit;

    } else {
        // ==========================================
        // 3. NONE / PUBLIC SITE / CUSTOM HEADERS
        // ==========================================
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $targetUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'AccessibilityAnalyser/3.0 (AuthTester)');

        $httpHeaders = [];
        foreach ($headers as $k => $v) {
            $httpHeaders[] = "$k: $v";
        }
        if (!empty($httpHeaders)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $httpHeaders);
        }

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $curlError = curl_error($ch);
        curl_close($ch);

        $steps = [];
        if ($curlError) {
            $steps[] = ['name' => 'HTTP Request', 'status' => 'error', 'detail' => 'Network error: ' . htmlspecialchars($curlError)];
            echo json_encode([
                'success' => false,
                'auth_type' => 'none',
                'target_status' => 0,
                'message' => 'Request failed: ' . $curlError,
                'steps' => $steps
            ]);
            exit;
        }

        $statusOk = ($httpCode >= 200 && $httpCode < 400);
        $steps[] = [
            'name' => 'HTTP Request',
            'status' => $statusOk ? 'ok' : 'error',
            'detail' => "HTTP {$httpCode} - " . htmlspecialchars($effectiveUrl)
        ];

        echo json_encode([
            'success' => $statusOk,
            'auth_type' => 'none',
            'target_status' => $httpCode,
            'target_url' => $effectiveUrl,
            'message' => $statusOk ? "Target page is publicly accessible (HTTP {$httpCode})" : "Target page returned HTTP {$httpCode}",
            'steps' => $steps
        ]);
        exit;
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
