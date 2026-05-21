<?php
/**
 * @file debug_runner.php
 * @description API endpoint for triggering specialized debug scripts or experiments.
 * 
 * @package Site Audit\API\Debug
 * @author  Site Audit
 */
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Mock Request
$_SERVER['HTTP_USER_AGENT'] = 'Antigravity-Debug-Agent';
$_GET['action'] = 'query';
$_GET['sql'] = "PRAGMA wal_checkpoint(TRUNCATE)";

// Fix PWD for includes
chdir(__DIR__);
echo "DEBUG: Starting require...\n";

// Run target
try {
    require 'debug_data.php';
} catch (Throwable $e) {
    echo "DEBUG: Error: " . $e->getMessage() . "\n";
}
echo "DEBUG: Finished require.\n";
