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

// 1. Error Reporting & Logging & Memory Limit
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);
@ini_set('memory_limit', '512M');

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
if (!function_exists('getDatabase')) {
    function getDatabase(): \App\Database {
        static $db = null;
        if ($db === null) {
            $db = new \App\Database(__DIR__ . '/../../db/database.sqlite');
        }
        return $db;
    }
}

if (!function_exists('getAuth')) {
    function getAuth(): \App\Auth {
        static $auth = null;
        if ($auth === null) {
            $auth = new \App\Auth(getDatabase());
        }
        return $auth;
    }
}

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

if (!function_exists('isPageQueued')) {
    /**
     * Determine whether a page status represents a queued or in-progress scan.
     *
     * @param string|null $status Page status string.
     * @return bool
     */
    function isPageQueued(?string $status): bool {
        return !empty($status) && in_array($status, ['queued', 'new', 'processing'], true);
    }
}

if (!function_exists('renderPageQueueBadge')) {
    /**
     * Render an accessible badge flag indicating if a page is currently queued or processing a scan.
     *
     * @param string|null $status Page status (e.g. 'queued', 'new', 'processing').
     * @param string $extraClass Optional CSS classes to append.
     * @return string HTML badge markup or empty string if not queued/processing.
     */
    function renderPageQueueBadge(?string $status, string $extraClass = 'ms-2 align-middle'): string {
        if ($status === 'error' || $status === 'unscannable') {
            return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-semibold ' . htmlspecialchars($extraClass) . '" title="Scan error occurred on last check" aria-label="Scan error">'
                 . '<i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>'
                 . 'Error'
                 . '</span>';
        }

        if ($status === 'new') {
            return '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle fw-semibold ' . htmlspecialchars($extraClass) . '" title="New page pending first scan" aria-label="New page">'
                 . '<i class="bi bi-plus-circle me-1" aria-hidden="true"></i>'
                 . 'New'
                 . '</span>';
        }

        if (!isPageQueued($status)) {
            return '';
        }
        
        $isProcessing = ($status === 'processing');
        $label = $isProcessing ? 'Scanning' : 'Queued';
        $title = $isProcessing ? 'Page scan is currently in progress' : 'Page is queued for scan (pending updated results)';
        $ariaDescription = $isProcessing ? 'Scan in progress' : 'Queued for scan';
        
        $spinnerOrIcon = $isProcessing 
            ? '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" style="width: 0.65rem; height: 0.65rem;"></span>'
            : '<i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>';

        return '<span class="badge bg-warning text-dark fw-semibold ' . htmlspecialchars($extraClass) . '" title="' . htmlspecialchars($title) . '" aria-label="' . htmlspecialchars($ariaDescription) . '">'
             . $spinnerOrIcon
             . htmlspecialchars($label)
             . '<span class="visually-hidden"> (pending updated scan)</span>'
             . '</span>';
    }
}

if (!function_exists('getCmsEditInfo')) {
    function getCmsEditInfo(array $page): ?array {
        return \App\PageRepository::getCmsEditInfo($page);
    }
}

if (!function_exists('renderFormattedFailureDetails')) {
    /**
     * Format scanner/Axe-core failure summaries with plain HTML headings, paragraphs, and bulleted lists.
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

        $formatInline = function(string $raw): string {
            $escaped = htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');
            // Parse Markdown links [text](https://url)
            $withLinks = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s\)\"\'<>]+)\)/i', function($m) {
                return '<a href="' . $m[2] . '" target="_blank" rel="noopener noreferrer" class="text-primary text-decoration-underline">' . $m[1] . '</a>';
            }, $escaped);
            // Parse inline backtick code `code`
            return preg_replace('/`([^`]+)`/', '<code class="bg-light px-1.5 py-0.5 rounded text-dark border small">$1</code>', $withLinks);
        };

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
                        $html .= '</ul>';
                        $inList = false;
                    }

                    $type = strtolower($matches[1]);
                    $headerLabel = 'Fix ' . $type . ' of the following:';

                    $html .= '<p class="fw-semibold mb-2">' . htmlspecialchars($headerLabel) . '</p>';
                    $html .= '<ul class="mb-3 ps-3">';
                    $inList = true;
                } else {
                    $itemText = ltrim($lineTrim, "-* \t");
                    if ($inList) {
                        $html .= '<li class="mb-1">' . $formatInline($itemText) . '</li>';
                    } else {
                        $html .= '<p class="mb-2">' . $formatInline($itemText) . '</p>';
                    }
                }
            }

            if ($inList) {
                $html .= '</ul>';
            }

            return $html;
        }

        // Default formatting for standard messages (Content, Values, Lighthouse, etc.)
        return '<p class="mb-2">' . nl2br($formatInline($trimmed)) . '</p>';
    }
}

if (!function_exists('abort404')) {
    /**
     * Terminate the request with an HTTP 404 response code and render the standard 404 error page.
     * Supports both HTML requests and API / JSON requests.
     *
     * @param string|null $message Descriptive error message.
     * @param string|null $title Page title / heading.
     * @param string|null $icon Bootstrap icon class (e.g. 'bi-globe-americas', 'bi-file-earmark-x').
     * @return never
     */
    function abort404(?string $message = null, ?string $title = null, ?string $icon = null): void {
        http_response_code(404);

        $isApi = (
            str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/') ||
            (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) ||
            (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        );

        if ($isApi) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => $message ?? 'Resource not found',
                'code' => 404
            ], JSON_PRETTY_PRINT);
            exit;
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        $customTitle = $title ?? 'Resource Not Found';
        $customMessage = $message ?? 'The page or resource you are looking for might have been removed, had its name changed, or is temporarily unavailable.';
        $customIcon = $icon ?? 'bi-signpost-split';

        require __DIR__ . '/../404.php';
        exit;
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
