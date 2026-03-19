<?php
/**
 * Visual Issue Highlighter.
 *
 * Proxies target pages and injects highlighting scripts to overlay 
 * accessibility violations in situ.
 * 
 * @package FourCore\UI
 * @author  FourCore
 */
// Simple proxy to show page content with injected highlighting script
$url = $_GET['url'] ?? null;
$selector = $_GET['selector'] ?? null;
$code = $_GET['code'] ?? null;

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
                background: rgba(255, 235, 59, 0.5) !important; /* Bright Yellow */
                border-top: 2px solid #fbc02d;
                border-bottom: 2px solid #fbc02d;
                mix-blend-mode: multiply;
                z-index: 100; /* Ensure on top */
                pointer-events: none; /* Let clicks pass through */
                position: absolute;
                left: 0;
                right: 0;
            }
        </style>
    </head>
    <body>
        <div style="background: #f8f9fa; padding: 5px 10px; border-bottom: 1px solid #ddd; font-family: sans-serif; font-size: 12px; color: #555; position: sticky; top: 0; z-index: 1000;">
            Source View | Target Line: <strong><?= $line > 0 ? $line : 'Auto-detected' ?></strong>
        </div>
        <pre class="line-numbers" data-line="<?= htmlspecialchars($line) ?>" style="position: relative; margin-top: 0;"><code class="language-html"><?= htmlspecialchars($html) ?></code></pre>

        <!-- PrismJS Scripts -->
        <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-numbers/prism-line-numbers.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-highlight/prism-line-highlight.min.js"></script>
        <script src="js/logger.js"></script>
        
        <script>
            // Force scroll to highlight
            window.addEventListener('load', function() {
                setTimeout(function() {
                    // 1. Convert PRE to variable
                    const pre = document.querySelector('pre.line-numbers');
                    
                    // 2. Main Highlighting Attempt
                    let highlight = document.querySelector('.line-highlight');
                    
                    // If not found, manually trigger Prism plugin if available
                    if (!highlight && Prism && Prism.plugins && Prism.plugins.lineHighlight) {
                        Logger.info("Manual trigger of Highlight...");
                        Prism.plugins.lineHighlight.highlightLines(pre);
                        highlight = document.querySelector('.line-highlight');
                    }

                    // 3. Scroll Logic
                    if (highlight) {
                        highlight.scrollIntoView({behavior: 'auto', block: 'center'});
                        Logger.info("Scrolled to highlight.");
                    } else {
                        Logger.debug("Unable to find or create highlight element.");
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
$selJson = json_encode($selector);
$codeJson = json_encode($code);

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
    /* Hide common cookie banners */
    #silktide-wrapper, .cookie-banner, [aria-label*="cookie"], #cookie-consent, .cc-window, #onetrust-banner-sdk, .qc-cmp2-container { 
        display: none !important; 
        visibility: hidden !important; 
        opacity: 0 !important; 
        pointer-events: none !important; 
    }
</style>
<script>
    (function() {
        const selector = $selJson;
        const code = $codeJson;
        if (!selector) return;

        // Wait for load in case content is dynamic
        window.addEventListener('load', function() {
            try {
                // Selector might need escaping if it comes from axe-core with weird chars
                const el = document.querySelector(selector);
                if (el) {
                    el.scrollIntoView({behavior: 'smooth', block: 'center'});
                    el.classList.add('a11y-highlight-box');
                    
                    // Add a tooltip/overlay
                    const isBrandValue = code && code.startsWith('brand-value');
                    const overlay = document.createElement('div');
                    overlay.innerText = isBrandValue ? "BRAND RESONANCE" : "ACCESSIBILITY ISSUE HERE";
                    overlay.style.position = 'absolute';
                    overlay.style.background = isBrandValue ? '#e83e8c' : '#dc3545';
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

                    // Special Overlays based on Code
                    if (code === 'target-size' || code === 'target-size-minimum') {
                        const size = (code === 'target-size') ? 44 : 24;
                        const circle = document.createElement('div');
                        circle.style.position = 'absolute';
                        circle.style.width = size + 'px';
                        circle.style.height = size + 'px';
                        circle.style.borderRadius = '50%';
                        circle.style.backgroundColor = 'rgba(220, 53, 69, 0.2)'; // Use Bootstrap danger color (lighter)
                        circle.style.border = '2px dashed #dc3545'; // Dashed border for visibility
                        circle.style.zIndex = '1000000';
                        circle.style.pointerEvents = 'none'; // Click through
                        circle.style.boxSizing = 'border-box'; // Ensure border is included in size
                        
                        // Center on element
                        // rect is already calculated
                        const centerX = rect.left + (rect.width / 2);
                        const centerY = rect.top + (rect.height / 2);
                        
                        circle.style.left = (window.scrollX + centerX - (size/2)) + 'px';
                        circle.style.top = (window.scrollY + centerY - (size/2)) + 'px';
                        
                        // Add Label
                        const label = document.createElement('div');
                        label.innerText = (code === 'target-size') ? "44px (AAA)" : "24px Min";
                        label.style.position = 'absolute';
                        label.style.top = '-20px';
                        label.style.left = '50%';
                        label.style.transform = 'translateX(-50%)';
                        label.style.fontSize = '10px';
                        label.style.color = '#dc3545';
                        label.style.fontWeight = 'bold';
                        label.style.whiteSpace = 'nowrap';
                        circle.appendChild(label);

                        document.body.appendChild(circle);
                    }
                    
                } else {
                    if (window.Logger) window.Logger.warn("Accessible Analyser: Element not found for selector", {selector: selector});
                    else console.warn("Accessible Analyser: Element not found for selector", selector);
                    
                    alert("Could not automatically locate the element on this page. It might be generated by JS or the layout changed.");
                }
            } catch (e) {
                if (window.Logger) window.Logger.error("Selector error", {error: e.toString()});
                else console.error("Selector error", e);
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
