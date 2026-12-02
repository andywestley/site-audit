<?php
/**
 * Visual Issue Highlighter.
 *
 * Proxies target pages and injects highlighting scripts to overlay 
 * accessibility violations in situ.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
require_once __DIR__ . '/includes/init.php';

$auth = getAuth();
$auth->requireLogin();

// Simple proxy to show page content with injected highlighting script
$url = $_GET['url'] ?? null;
$selector = $_GET['selector'] ?? null;
$code = $_GET['code'] ?? null;

if (!$url) {
    abort404("A valid target URL is required to inspect page elements.", "URL Not Specified", "bi-link-45deg");
}

// Basic validation to prevent arbitrary URL fetching abuse (limit to http/s)
if (!filter_var($url, FILTER_VALIDATE_URL)) {
    abort404("The provided URL '{$url}' is invalid or malformed.", "Invalid URL", "bi-link-45deg");
}

$parsed = parse_url($url);
if (!$parsed || !in_array(strtolower($parsed['scheme'] ?? ''), ['http', 'https'], true)) {
    abort404("Invalid URL scheme. Only HTTP and HTTPS protocols are allowed.", "Invalid URL Scheme", "bi-shield-slash");
}

$host = $parsed['host'] ?? '';
$ip = gethostbyname($host);
$isLocalDev = (getenv('DISABLE_LOGIN') === 'true' || (isset($_ENV['DISABLE_LOGIN']) && $_ENV['DISABLE_LOGIN'] === 'true'));
if ($ip && !$isLocalDev) {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        die("Access to private or restricted network addresses is blocked.");
    }
}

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
    @keyframes a11y-pulse-glow {
        0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.8), 0 0 0 4px #dc3545; }
        50% { box-shadow: 0 0 0 14px rgba(220, 53, 69, 0), 0 0 0 4px #dc3545; }
        100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0), 0 0 0 4px #dc3545; }
    }
    .a11y-highlight-box {
        outline: 3px solid #dc3545 !important;
        outline-offset: 3px !important;
        animation: a11y-pulse-glow 2s infinite !important;
        background-color: rgba(220, 53, 69, 0.15) !important;
        transition: all 0.3s ease !important;
        position: relative !important;
        z-index: 999999 !important;
    }
    .a11y-badge-pointer {
        position: absolute;
        background: #dc3545;
        color: #fff;
        padding: 4px 10px;
        border-radius: 4px;
        font-size: 11px;
        font-weight: 700;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        z-index: 1000000;
        pointer-events: none;
        white-space: nowrap;
        line-height: 1.4;
    }
    .a11y-badge-pointer::after {
        content: '';
        position: absolute;
        bottom: -6px;
        left: 12px;
        border-width: 6px 6px 0;
        border-style: solid;
        border-color: #dc3545 transparent;
        display: block;
        width: 0;
    }
    /* Hide common cookie banners */
    #stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, [id^="stcm-"], #silktide-wrapper, .cookie-banner, [aria-label*="cookie"], #cookie-consent, .cc-window, #onetrust-banner-sdk, .qc-cmp2-container { 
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

        function highlightTarget() {
            try {
                const el = document.querySelector(selector);
                if (!el) {
                    console.warn('[Site Audit] Element not found for selector:', selector);
                    return;
                }

                // 1. Auto-Reveal hidden or dormant parents (e.g. modals, drawers, tabs, aria-hidden)
                let parent = el.parentElement;
                let depth = 0;
                while (parent && depth < 10 && parent !== document.body) {
                    const style = window.getComputedStyle(parent);
                    if (style.display === 'none') {
                        parent.style.display = 'block';
                    }
                    if (style.visibility === 'hidden') {
                        parent.style.visibility = 'visible';
                    }
                    if (style.opacity === '0') {
                        parent.style.opacity = '1';
                    }
                    if (parent.hasAttribute('aria-hidden') && parent.getAttribute('aria-hidden') === 'true') {
                        parent.setAttribute('aria-hidden', 'false');
                    }
                    parent = parent.parentElement;
                    depth++;
                }

                // 2. Check if element itself is visually off-screen (e.g. skip-link top: -9999px)
                const rect = el.getBoundingClientRect();
                const isOffscreen = (rect.top < -50 || rect.left < -50 || rect.width <= 0 || rect.height <= 0);
                if (isOffscreen) {
                    el.style.position = 'fixed';
                    el.style.top = '80px';
                    el.style.left = '30px';
                    el.style.display = 'inline-block';
                    el.style.visibility = 'visible';
                    el.style.opacity = '1';
                    el.style.zIndex = '999999';
                }

                // 3. Apply spotlight class and scroll
                el.classList.add('a11y-highlight-box');
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });

                // 4. Remove previous badges if any
                document.querySelectorAll('.a11y-badge-pointer').forEach(b => b.remove());

                // 5. Create and attach floating pointer badge
                const isBrandValue = code && code.startsWith('brand-value');
                const badge = document.createElement('div');
                badge.className = 'a11y-badge-pointer';
                if (isBrandValue) {
                    badge.style.background = '#e83e8c';
                    badge.innerText = 'BRAND RESONANCE: ' + (code || 'ISSUE');
                } else if (isOffscreen) {
                    badge.innerText = 'OFF-SCREEN ELEMENT (Brought into View): ' + (code || 'ISSUE');
                } else {
                    badge.innerText = 'ACCESSIBILITY VIOLATION: ' + (code || 'ISSUE');
                }

                const updatedRect = el.getBoundingClientRect();
                badge.style.top = Math.max(10, window.scrollY + updatedRect.top - 34) + 'px';
                badge.style.left = Math.max(10, window.scrollX + updatedRect.left) + 'px';
                document.body.appendChild(badge);

                // 6. Special Overlays for touch targets
                if (code === 'target-size' || code === 'target-size-minimum') {
                    const size = (code === 'target-size') ? 44 : 24;
                    const circle = document.createElement('div');
                    circle.style.position = 'absolute';
                    circle.style.width = size + 'px';
                    circle.style.height = size + 'px';
                    circle.style.borderRadius = '50%';
                    circle.style.backgroundColor = 'rgba(220, 53, 69, 0.2)';
                    circle.style.border = '2px dashed #dc3545';
                    circle.style.zIndex = '1000000';
                    circle.style.pointerEvents = 'none';
                    circle.style.boxSizing = 'border-box';

                    const centerX = updatedRect.left + (updatedRect.width / 2);
                    const centerY = updatedRect.top + (updatedRect.height / 2);
                    circle.style.left = (window.scrollX + centerX - (size / 2)) + 'px';
                    circle.style.top = (window.scrollY + centerY - (size / 2)) + 'px';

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
            } catch (e) {
                console.error('[Site Audit] Highlighter error:', e);
            }
        }

        // Run on initial load
        if (document.readyState === 'complete') {
            setTimeout(highlightTarget, 300);
        } else {
            window.addEventListener('load', () => setTimeout(highlightTarget, 300));
        }

        // Listen for postMessage commands from parent inspector toolbar
        window.addEventListener('message', function(event) {
            if (event.data && (event.data.action === 'pulse' || event.data.action === 'focus')) {
                highlightTarget();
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
