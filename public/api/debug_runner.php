<?php
/**
 * @file debug_runner.php
 * @description API endpoint for triggering specialized debug scripts or experiments.
 * 
 * @package Site Audit\API\Debug
 * @author  Site Audit
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("Forbidden: CLI execution only.");
}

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
