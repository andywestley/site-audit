<?php
require_once __DIR__ . '/../vendor/autoload.php';

use App\HeadingMap;

// Use absolute path to the test file
$file = __DIR__ . '/test_headers.html';
$url = str_replace('\\', '/', $file); // Normalize slashes for consistency

echo "Testing HeadingMap with file: $url\n";

// Target snippet matches the h4 in the HTML
$targetSnippet = '<h4 id="target">Subsection 2.1 (Skipped H3)</h4>';

$hierarchy = HeadingMap::getHierarchy($file, $targetSnippet);

if ($hierarchy) {
    echo "Hierarchy found!\n";
    foreach ($hierarchy as $h) {
        $marker = $h['is_target'] ? " [TARGET]" : "";
        echo str_repeat("  ", $h['level'] - 1) . "H{$h['level']}: {$h['text']}{$marker}\n";
    }
} else {
    echo "No hierarchy found or error occurred.\n";
}
