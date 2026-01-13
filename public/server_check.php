<?php
header('Content-Type: text/plain');

echo "Server Capability Check for Axe-core Integration (Plesk Enhanced)\n";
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

// 2. Check Node.js (Standard + Plesk Paths)
echo "2. Node.js Environment:\n";
$nodePath = null;
$pleskPaths = [
    'node', // Global
    '/opt/plesk/node/22/bin/node',
    '/opt/plesk/node/20/bin/node',
    '/opt/plesk/node/18/bin/node',
    '/opt/plesk/node/16/bin/node',
    '/usr/bin/node',
    '/usr/local/bin/node'
];

foreach ($pleskPaths as $path) {
    if ($path === 'node') {
        exec('node -v 2>&1', $output, $return_var);
        if ($return_var === 0) {
            $nodePath = 'node';
            echo "   [PASS] Found in PATH: " . implode(" ", $output) . "\n";
            break;
        }
    } else {
        if (file_exists($path)) {
            $output = [];
            exec("$path -v 2>&1", $output, $return_var);
            if ($return_var === 0) {
                $nodePath = $path;
                echo "   [PASS] Found at $path: " . implode(" ", $output) . "\n";
                break;
            }
        }
    }
}

if (!$nodePath) {
    echo "   [FAIL] Node.js not found in standard or Plesk paths.\n";
}

echo "\n";

// 3. Check NPM
echo "3. NPM (Node Package Manager):\n";
$npmPath = null;
if ($nodePath) {
    // Guess npm path based on node path
    $guessNpm = ($nodePath === 'node') ? 'npm' : str_replace('node', 'npm', $nodePath);
    
    $output = [];
    exec("$guessNpm -v 2>&1", $output, $return_var);
    if ($return_var === 0) { 
        $npmPath = $guessNpm;
        echo "   [PASS] Found NPM at $guessNpm: " . implode(" ", $output) . "\n";
    } else {
        echo "   [WARN] NPM binary not found at checked location ($guessNpm).\n";
    }
} else {
    echo "   [SKIP] Node not found, skipping NPM check.\n";
}

echo "\n";

// 4. Check for Headless Browser (Chrome/Chromium)
echo "4. Headless Browser (Chrome/Chromium):\n";
$browsers = [
    'google-chrome', 
    'chromium', 
    'chromium-browser', 
    '/usr/bin/google-chrome',
    '/usr/bin/chromium-browser',
    'chrome',
    // Check local node_modules if puppeteer was installed
    './node_modules/puppeteer/.local-chromium/*/chrome-linux/chrome',
    './node_modules/puppeteer/.local-chromium/*/chrome-linux/chrome_sandbox'
];
$browserFound = false;

foreach ($browsers as $browser) {
    // Wildcard expansion for local paths
    if (strpos($browser, '*') !== false) {
        $files = glob($browser);
        if ($files) $browser = $files[0];
        else continue;
    }

    $output = [];
    $return_var = 0;
    // Simple version check
    exec("$browser --version 2>&1", $output, $return_var);
    if ($return_var === 0 && !empty($output)) {
        echo "   [PASS] Found '$browser': " . implode(" ", $output) . "\n";
        $browserFound = true;
        break; 
    }
}

if (!$browserFound && $npmPath) {
    echo "   [INFO] No global Chrome found. Checking if we can install Puppeteer locally...\n";
    // Check if node_modules exists in current dir
    if (is_dir(__DIR__ . '/node_modules')) {
         echo "   [INFO] node_modules exists. Checking for local puppeteer chrome...\n";
         // Recursive search for chrome binary in node_modules could go here but kept simple above
    } else {
         echo "   [INFO] node_modules NOT found. run `npm install puppeteer` to get a local Chrome.\n";
    }
}

echo "\n";
echo "=================================================\n";
echo "Summary:\n";

if ($nodePath) {
    echo "SUCCESS (Partial): Node.js is available at '$nodePath'.\n";
    if ($browserFound) {
        echo "PERFECT: Node and Chrome are both ready. We can switch to Axe-core.\n";
    } else {
        echo "NEXT STEP: Node is ready, but Chrome is missing.\n";
        echo "Recommended: Install 'puppeteer' in this folder via Plesk 'Run Script' or SSH:\n";
        echo "Command: $npmPath install puppeteer\n";
        echo "puppeteer will download a local Chrome binary that we can use.\n";
    }
} else {
    echo "FAILURE: Node.js still not found. Please check 'Websites & Domains' -> 'Node.js' and ensure it's ACTIVE.\n";
}
