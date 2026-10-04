<?php
/**
 * @file server_check.php
 * @description API for diagnostic checks of the server environment, including PHP extensions and write permissions.
 * 
 * @package Site Audit\API\Admin
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: text/plain');

echo "Server Capability Check: API MODE\n";
echo "=================================\n";

// 1. Check ../node_modules (Parent Dir)
echo "Checking for ../node_modules: ";
if (file_exists(__DIR__ . '/../../node_modules')) {
    echo "[FOUND]\n";
} else {
    echo "[NOT FOUND] in " . realpath(__DIR__ . '/../../') . "\n";
}
echo "Checking for ./node_modules: ";
if (file_exists(__DIR__ . '/node_modules')) {
    echo "[FOUND]\n";
} else {
    echo "[NOT FOUND] in " . __DIR__ . "\n";
}
echo "\n";

// 2. Direct Exec Attempts
$versions = ['22', '20', '18', '16', '14'];
$foundPath = null;

echo "Attempting direct execution of Plesk Node binaries:\n";

foreach ($versions as $v) {
    $path = "/opt/plesk/node/$v/bin/node";
    echo "Trying $path ... ";
    
    $output = [];
    $return_var = 127;
    exec("$path -v 2>&1", $output, $return_var);
    
    if ($return_var === 0) {
        echo "[SUCCESS] " . implode(" ", $output) . "\n";
        $foundPath = $path;
        break; 
    } else {
        echo "[FAIL] (Code: $return_var)\n";
    }
}

// 3. Try standard 'node' again
if (!$foundPath) {
    echo "Trying standard 'node' ... ";
    exec("node -v 2>&1", $output, $return_var);
    if ($return_var === 0) {
        echo "[SUCCESS] " . implode(" ", $output) . "\n";
        $foundPath = 'node';
    } else {
        echo "[FAIL]\n";
    }
}

echo "\n";
echo "=================================================\n";
if ($foundPath) {
    echo "SUCCESS: Node found at: $foundPath\n";
} else {
    echo "FAILURE: Could not execute any known node binary.\n";
}
