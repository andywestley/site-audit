<?php
// Simple proxy to show page content with injected highlighting script
$url = $_GET['url'] ?? null;
$selector = $_GET['selector'] ?? null;

if (!$url) die("URL required");

// Basic validation to prevent arbitrary URL fetching abuse (limit to http/s)
if (!filter_var($url, FILTER_VALIDATE_URL)) die("Invalid URL");

$mode = $_GET['mode'] ?? 'view';

// Fetch content
$opts = [
    "http" => [
        "method" => "GET",
        "header" => "User-Agent: AccessibilityAnalyser/1.0\r\n"
    ]
];
$context = stream_context_create($opts);

// Suppress errors for fetch failures
$html = @file_get_contents($url, false, $context);

if ($html === false) {
    die("Failed to fetch URL: $url. It might be blocked or unreachable.");
}

// Full Source View Mode
if ($mode === 'source') {
    $line = (int)($_GET['line'] ?? 0);
    $snippet = $_GET['snippet'] ?? '';

    // If no line number, try to find snippet
    if ($line <= 0 && $snippet) {
         // Naive search: find occurrence of snippet in HTML
         // Unescape snippet first as it might be HTML entity encoded from the URL
         // Actually, raw HTML fetch is raw, but snippet from GET might be urlencoded (handled by PHP)
         // Axe snippet is usually outerHTML.
         $pos = strpos($html, $snippet);
         if ($pos !== false) {
             // count newlines up to that position
             $preceding = substr($html, 0, $pos);
             $line = substr_count($preceding, "\n") + 1;
         }
    }

    header('Content-Type: text/html');
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Source View</title>
        <!-- PrismJS Themes (Coy is light and clean) -->
        <link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-coy.min.css" rel="stylesheet" />
        <!-- PrismJS Line Numbers -->
        <link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-numbers/prism-line-numbers.min.css" rel="stylesheet" />
        <!-- PrismJS Line Highlight -->
        <link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-highlight/prism-line-highlight.min.css" rel="stylesheet" />
        
        <style>
            body { margin: 0; background: #fff; } 
            /* Fix tiny font in Coy */
            code, pre { font-size: 14px !important; line-height: 1.5 !important; }
            /* Stronger highlight override */
            .line-highlight {
                background: linear-gradient(to right, rgba(255, 255, 0, 0.4) 70%, rgba(255, 255, 0, 0));
                border-bottom: 2px solid #ffcc00;
            }
        </style>
    </head>
    <body>
        <pre class="line-numbers" data-line="<?= htmlspecialchars($line) ?>"><code class="language-html"><?= htmlspecialchars($html) ?></code></pre>

        <!-- PrismJS Scripts -->
        <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-numbers/prism-line-numbers.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-highlight/prism-line-highlight.min.js"></script>
        
        <script>
            // Force scroll to highlight
            window.addEventListener('load', function() {
                setTimeout(function() {
                    const highlight = document.querySelector('.line-highlight');
                    if (highlight) {
                        highlight.scrollIntoView({behavior: 'auto', block: 'center'});
                    }
                }, 500); // Small delay to allow Prism to render
            });
        </script>
    </body>
    </html>
    <?php
    exit;
}

// Inject BASE tag to fix relative assets
// Find <head>
if (preg_match('/<head>/i', $html)) {
    $baseTag = '<base href="' . htmlspecialchars($url) . '">';
    $html = preg_replace('/<head>/i', '<head>' . $baseTag, $html, 1);
} else {
    // If no head, just prepend (browsers usually handle this)
    $html = '<base href="' . htmlspecialchars($url) . '">' . $html;
}

// Inject Highlighter Script
$script = <<<JS
<style>
    .a11y-highlight-box {
        outline: 4px solid #dc3545 !important;
        outline-offset: 4px !important;
        box-shadow: 0 0 0 6px rgba(255, 255, 255, 0.8), 0 0 20px rgba(220, 53, 69, 0.8) !important;
        background-color: rgba(220, 53, 69, 0.1) !important;
        transition: all 0.5s ease-in-out;
        z-index: 999999;
    }
</style>
<script>
    (function() {
        const selector = "$selector";
        if (!selector) return;

        // Wait for load in case content is dynamic
        window.addEventListener('load', function() {
            try {
                // Selector might need escaping if it comes from axe-core with weird chars
                const el = document.querySelector(selector);
                if (el) {
                    el.scrollIntoView({behavior: 'smooth', block: 'center'});
                    el.classList.add('a11y-highlight-box');
                    
                    // Add a tooltip/overlay?
                    const overlay = document.createElement('div');
                    overlay.innerText = "ACCESSIBILITY ISSUE HERE";
                    overlay.style.position = 'absolute';
                    overlay.style.background = '#dc3545';
                    overlay.style.color = '#fff';
                    overlay.style.padding = '5px 10px';
                    overlay.style.borderRadius = '4px';
                    overlay.style.fontSize = '12px';
                    overlay.style.fontWeight = 'bold';
                    overlay.style.zIndex = '1000000';
                    
                    // Position it above the element
                    const rect = el.getBoundingClientRect();
                    overlay.style.top = (window.scrollY + rect.top - 30) + 'px';
                    overlay.style.left = (window.scrollX + rect.left) + 'px';
                    
                    document.body.appendChild(overlay);
                    
                } else {
                    console.warn("Accessible Analyser: Element not found for selector", selector);
                    alert("Could not automatically locate the element on this page. It might be generated by JS or the layout changed.");
                }
            } catch (e) {
                console.error("Selector error", e);
            }
        });
    })();
</script>
JS;

// Inject script before body end
if (preg_match('/<\/body>/i', $html)) {
    $html = preg_replace('/<\/body>/i', $script . '</body>', $html, 1);
} else {
    $html .= $script;
}

echo $html;
