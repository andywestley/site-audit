<?php
header('Content-Type: text/plain');

echo "Server Capability Check for Axe-core Integration (Dynamic Search)\n";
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

// 2. Dynamic Search for Node.js
echo "2. Node.js Environment (Searching...):\n";
$nodePath = null;

// Standard candidates
$candidates = [
    'node', 
    '/usr/bin/node',
    '/usr/local/bin/node'
];

// Add dynamic Plesk paths
$pleskDirs = glob('/opt/plesk/node/*/bin/node');
if ($pleskDirs) {
    $candidates = array_merge($candidates, $pleskDirs);
}

// Add user local bin if exists
if (file_exists($_SERVER['HOME'] . '/bin/node')) {
    $candidates[] = $_SERVER['HOME'] . '/bin/node';
}

echo "   Checking paths: \n";
foreach ($candidates as $path) {
    echo "   - $path ... ";
    
    $output = [];
    $return_var = 1;
    
    // Use 'which' for simple command, file_exists for absolute paths
    if ($path === 'node') {
        exec('node -v 2>&1', $output, $return_var);
    } elseif (file_exists($path)) {
        exec("$path -v 2>&1", $output, $return_var);
    } else {
        echo "not found.\n";
        continue;
    }

    if ($return_var === 0) {
        $nodePath = $path;
        echo "[FOUND] " . implode(" ", $output) . "\n";
        break; 
    } else {
        echo "failed execution.\n";
    }
}

if (!$nodePath) {
    echo "\n   [FAIL] Node.js not found despite deep search.\n";
    echo "   Debug Info: " . print_r(glob('/opt/plesk/node/*'), true) . "\n";
}

echo "\n";

// 3. Check for Puppeteer/Chrome existence locally
echo "3. Local Packages (node_modules):\n";
if (file_exists(__DIR__ . '/node_modules')) {
    echo "   [PASS] node_modules folder exists.\n";
    if (file_exists(__DIR__ . '/node_modules/puppeteer')) {
        echo "   [PASS] 'puppeteer' package found.\n";
    } else {
         echo "   [INFO] 'puppeteer' package NOT found.\n";
    }
    
    if (file_exists(__DIR__ . '/node_modules/axe-core')) {
        echo "   [PASS] 'axe-core' package found.\n";
    } else {
         echo "   [INFO] 'axe-core' package NOT found.\n";
    }
} else {
    echo "   [INFO] node_modules folder does not exist in " . __DIR__ . "\n";
}

echo "\n";
echo "=================================================\n";
echo "Summary:\n";

if ($nodePath) {
    echo "SUCCESS: Node.js is available at '$nodePath'.\n";
    echo "We can configure the scanner to use this path.\n";
} else {
    echo "FAILURE: Cannot find Node.js binary.\n";
}
