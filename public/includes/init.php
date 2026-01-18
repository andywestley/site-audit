<?php
/**
 * Global Initialization Script
 * - Sets up error logging to central file
 * - Includes Composer autoloader
 * - Defines debug helper
 */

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

// 3. Debug Helper Function
if (!function_exists('debugLog')) {
    function debugLog($msg) {
        // Get caller filename for context
        $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
        $caller = isset($bt[0]['file']) ? basename($bt[0]['file']) : 'unknown';
        error_log("[$caller] " . $msg);
    }
}
