<?php
header('Content-Type: text/plain');

echo "Server Capability Check for Axe-core Integration\n";
echo "=================================================\n\n";

// 1. Check if exec() is enabled
echo "1. PHP exec() Function:\n";
if (function_exists('exec')) {
    echo "   [PASS] Enabled\n";
} else {
    echo "   [FAIL] Disabled. You cannot run external tools like Axe-core.\n";
    die("   Stopping check.\n");
}
echo "\n";

// 2. Check Node.js
echo "2. Node.js Environment:\n";
$output = [];
$return_var = 0;
exec('node -v 2>&1', $output, $return_var);
if ($return_var === 0 && !empty($output)) {
    echo "   [PASS] Node.js is installed: " . implode(" ", $output) . "\n";
} else {
    echo "   [FAIL] Node.js not found (command 'node' failed).\n";
}

echo "\n";

// 3. Check NPM (Node Package Manager)
echo "3. NPM (Node Package Manager):\n";
$output = [];
$return_var = 0;
exec('npm -v 2>&1', $output, $return_var);
if ($return_var === 0 && !empty($output)) {
    echo "   [PASS] NPM is installed: " . implode(" ", $output) . "\n";
} else {
    echo "   [FAIL] NPM not found.\n";
}

echo "\n";

// 4. Check for Headless Browser (required for Axe-core)
echo "4. Headless Browser (Chrome/Chromium):\n";
$browsers = [
    'google-chrome', 
    'google-chrome-stable', 
    'chromium', 
    'chromium-browser', 
    '/usr/bin/google-chrome',
    '/usr/bin/chromium-browser'
];
$browserFound = false;

foreach ($browsers as $browser) {
    $output = [];
    $return_var = 0;
    exec("$browser --version 2>&1", $output, $return_var);
    if ($return_var === 0 && !empty($output)) {
        echo "   [PASS] Found '$browser': " . implode(" ", $output) . "\n";
        $browserFound = true;
        break; 
    }
}

if (!$browserFound) {
    echo "   [WARN] No standard Chrome/Chromium executable found in PATH.\n";
    echo "          (This is common on shared hosting. It might still be installable via custom paths.)\n";
}

echo "\n";
echo "=================================================\n";
echo "Summary:\n";

if ($browserFound && $return_var === 0) { // Checking last return var is risky if loop broke, but logic holds mostly
   // actually need to track node success
}

// Logic check
$nodeOk = false;
exec('node -v 2>&1', $o, $r);
if ($r === 0) $nodeOk = true;

if ($nodeOk && $browserFound) {
    echo "SUCCESS: Your server appears capable of running Axe-core!\n";
    echo "You can proceed with installing Puppeteer/Pa11y.\n";
} elseif ($nodeOk && !$browserFound) {
    echo "PARTIAL: Node.js is present, but no browser was found.\n";
    echo "You might need to install Puppeteer which includes a local Chromium.\n";
    echo "This often works if you have permission to install npm packages.\n";
} else {
    echo "FAILURE: Your server is likely NOT capable of running Axe-core directly.\n";
    echo "It assumes a standard shared hosting environment without Node.js.\n";
}
