<?php
/**
 * Global Initialization.
 *
 * Shared initialization script that sets up error logging, 
 * the Composer autoloader, and project-wide utility functions.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */
/**
 * Global Initialization Script
 * - Sets up error logging to central file
 * - Includes Composer autoloader
 * - Defines debug helper
 */

// 1. Environment & Logic
require_once __DIR__ . '/env_loader.php';

// 1. Error Reporting & Logging
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Resolve log file path ensuring we hit the root 'logs' directory
// __DIR__ is public/includes. root is ../../
$logPath = __DIR__ . '/../../logs';
if (!is_dir($logPath)) {
    @mkdir($logPath, 0755, true);
}
$logFile = $logPath . '/application.log';
ini_set('error_log', $logFile);

// 2. Autoload Dependencies
require_once __DIR__ . '/../../vendor/autoload.php';

// 3. Helper Functions
if (!function_exists('debugLog')) {
    function debugLog($msg) {
        $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
        $caller = isset($bt[0]['file']) ? basename($bt[0]['file']) : 'unknown';
        error_log("[$caller] " . $msg);
    }
}

if (!function_exists('getDisplayHostname')) {
    function getDisplayHostname($url) {
        if (empty($url)) return '';
        // Remove protocol
        $host = preg_replace('/^https?:\/\//', '', $url);
        // Remove /sitemap.xml (case insensitive)
        $host = preg_replace('/\/sitemap\.xml$/i', '', $host);
        // Strip trailing slash
        return rtrim($host, '/');
    }
}

if (!function_exists('formatUrlPath')) {
    function formatUrlPath($url, $baseUrl = '') {
        if (empty($url) || str_starts_with($url, 'JOURNEY:')) return $url;
        
        // If we have a base URL, we want to strip the "root" part of it from the URL
        if (!empty($baseUrl)) {
            $root = getDisplayHostname($baseUrl);
            $cleanUrl = preg_replace('/^https?:\/\//', '', $url);
            
            $path = str_replace($root, '', $cleanUrl);
            return $path ?: '/';
        }
        
        return $url;
    }
}

if (!function_exists('getCmsEditInfo')) {
    function getCmsEditInfo(array $page): ?array {
        return \App\PageRepository::getCmsEditInfo($page);
    }
}

if (!function_exists('renderFormattedFailureDetails')) {
    /**
     * Format scanner/Axe-core failure summaries with proper line breaks, headers, and bulleted lists.
     * Prevents multi-line instructions from collapsing into unpunctuated run-on sentences.
     *
     * @param string|null $text Raw failure summary text.
     * @return string Sanitized and structured HTML.
     */
    function renderFormattedFailureDetails(?string $text): string {
        if (empty($text)) {
            return '';
        }

        $trimmed = trim($text);

        // Check if it's an Axe-core failure summary with "Fix any/all/none of the following:"
        if (preg_match('/Fix\s+(any|all|none)\s+of\s+the\s+following/i', $trimmed)) {
            $lines = preg_split('/\r\n|\r|\n/', $trimmed);
            $html = '';
            $inList = false;

            foreach ($lines as $line) {
                $lineTrim = trim($line);
                if ($lineTrim === '') continue;

                if (preg_match('/^Fix\s+(any|all|none)\s+of\s+the\s+following:?/i', $lineTrim, $matches)) {
                    if ($inList) {
                        $html .= '</ul></div>';
                        $inList = false;
                    }

                    $type = strtolower($matches[1]);
                    $badgeClass = 'bg-primary';
                    $iconClass = 'bi-list-check';
                    $headerLabel = 'Fix any of the following:';

                    if ($type === 'all') {
                        $badgeClass = 'bg-danger';
                        $iconClass = 'bi-exclamation-octagon-fill';
                        $headerLabel = 'Fix all of the following:';
                    } elseif ($type === 'none') {
                        $badgeClass = 'bg-warning text-dark';
                        $iconClass = 'bi-slash-circle-fill';
                        $headerLabel = 'Fix none of the following:';
                    } else {
                        $badgeClass = 'bg-info text-dark';
                        $iconClass = 'bi-check2-circle';
                        $headerLabel = 'Fix at least one of the following:';
                    }

                    $html .= '<div class="mb-2">';
                    $html .= '<div class="d-flex align-items-center gap-2 mb-2">';
                    $html .= '<span class="badge ' . $badgeClass . ' rounded-pill px-2.5 py-1.5 small fw-semibold"><i class="bi ' . $iconClass . ' me-1"></i>' . htmlspecialchars($headerLabel) . '</span>';
                    $html .= '</div>';
                    $html .= '<ul class="list-unstyled mb-0 d-flex flex-column gap-1.5 ps-1">';
                    $inList = true;
                } else {
                    $itemText = ltrim($lineTrim, "-* \t");
                    if ($inList) {
                        $html .= '<li class="d-flex align-items-start text-dark fs-6">';
                        $html .= '<i class="bi bi-arrow-right-circle text-primary me-2 mt-1 flex-shrink-0"></i>';
                        $html .= '<span>' . htmlspecialchars($itemText) . '</span>';
                        $html .= '</li>';
                    } else {
                        $html .= '<p class="mb-2 text-dark fs-6 fw-medium">' . htmlspecialchars($itemText) . '</p>';
                    }
                }
            }

            if ($inList) {
                $html .= '</ul></div>';
            }

            return $html;
        }

        // Default formatting for standard messages (Content, Values, Lighthouse, etc.)
        return '<p class="mb-2 text-dark fs-6 fw-medium">' . nl2br(htmlspecialchars($trimmed)) . '</p>';
    }
}

// 4. Global Error Handling
set_exception_handler(function ($e) {
    error_log("Uncaught Exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    $GLOBALS['last_exception_message'] = $e->getMessage();
    
    if (!headers_sent()) {
        http_response_code(500);
        // Clean output buffer to ensure we don't mix half-rendered content with error page
        while (ob_get_level()) ob_end_clean();
        include __DIR__ . '/../500.php';
        exit(1);
    } else {
        echo "<h1>500 Internal Server Error</h1><p>An error occurred.</p>";
    }
});

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    // Convert critical errors to exceptions
    if ($errno === E_USER_ERROR || $errno === E_RECOVERABLE_ERROR) {
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    }
    // Log others
    error_log("PHP Error [$errno]: $errstr in $errfile:$errline");
    return true;
});
