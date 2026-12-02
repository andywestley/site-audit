<?php
/**
 * @file inspect_in_context.php
 * @description Interactive Live Context Inspector. Provides a dedicated inspection workspace
 * with a responsive toolbar, viewport device switcher, and sandboxed live in-situ highlighting frame.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */

require_once __DIR__ . '/includes/init.php';

$auth = getAuth();
$auth->requireLogin();

$url = $_GET['url'] ?? '';
$selector = $_GET['selector'] ?? '';
$code = $_GET['code'] ?? '';
$message = $_GET['message'] ?? '';
$line = (int)($_GET['line'] ?? 0);
$pageId = (int)($_GET['page_id'] ?? 0);
$siteId = (int)($_GET['site_id'] ?? 0);

if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
    abort404("A valid URL parameter is required to inspect page context.", "Invalid URL", "bi-link-45deg");
}

$iframeSrc = '/view_in_context.php?url=' . urlencode($url) . '&selector=' . urlencode($selector) . '&code=' . urlencode($code);
if ($line > 0) {
    $iframeSrc .= '&line=' . $line;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Context Inspector | <?= htmlspecialchars($code ?: 'Issue') ?></title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow: hidden;
            background-color: #1a1d20;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        #inspector-toolbar {
            height: 60px;
            background-color: #212529;
            border-bottom: 1px solid #343a40;
            color: #f8f9fa;
            z-index: 1050;
            position: relative;
        }

        #viewport-wrapper {
            height: calc(100% - 60px);
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: stretch;
            background: #2b3035;
            overflow: hidden;
            position: relative;
            transition: all 0.3s ease;
        }

        .device-frame {
            height: 100%;
            width: 100%;
            background: #fff;
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.3s ease;
            position: relative;
        }

        .device-frame.tablet {
            width: 768px !important;
            box-shadow: 0 0 30px rgba(0, 0, 0, 0.6);
            border-left: 2px solid #495057;
            border-right: 2px solid #495057;
        }

        .device-frame.mobile {
            width: 375px !important;
            box-shadow: 0 0 30px rgba(0, 0, 0, 0.6);
            border-left: 2px solid #495057;
            border-right: 2px solid #495057;
        }

        #inspect-iframe {
            width: 100%;
            height: 100%;
            border: none;
            display: block;
            background: #fff;
        }

        #frame-loader {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(33, 37, 41, 0.85);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #fff;
            z-index: 20;
            transition: opacity 0.3s ease;
        }

        .selector-pill {
            max-width: 260px;
            font-size: 0.78rem;
            background: #343a40;
            color: #adb5bd;
            border: 1px solid #495057;
        }
    </style>
</head>
<body class="d-flex flex-column">

    <!-- Top Inspector Control Bar -->
    <header id="inspector-toolbar" class="d-flex align-items-center justify-content-between px-3">
        <!-- Left: Issue Details -->
        <div class="d-flex align-items-center gap-2 overflow-hidden me-2">
            <span class="badge bg-danger text-uppercase px-2 py-1 fw-bold flex-shrink-0" style="font-size: 0.75rem;">
                <i class="bi bi-shield-exclamation me-1"></i><?= htmlspecialchars($code ?: 'ISSUE') ?>
            </span>
            <div class="text-truncate" style="max-width: 380px;" title="<?= htmlspecialchars($message ?: $code) ?>">
                <span class="fw-semibold text-white small"><?= htmlspecialchars($message ?: $code) ?></span>
            </div>
            <?php if ($selector): ?>
            <div class="d-none d-xl-flex align-items-center selector-pill rounded px-2 py-1 flex-shrink-0 text-truncate" title="<?= htmlspecialchars($selector) ?>">
                <i class="bi bi-code me-1 text-warning"></i>
                <span class="text-truncate font-monospace"><?= htmlspecialchars($selector) ?></span>
                <button type="button" class="btn btn-link btn-sm text-secondary p-0 ms-1" onclick="copySelectorText('<?= addslashes($selector) ?>', this)" title="Copy Selector">
                    <i class="bi bi-clipboard"></i>
                </button>
            </div>
            <?php endif; ?>
        </div>

        <!-- Center: Viewport Mode Switcher -->
        <div class="btn-group btn-group-sm bg-dark p-1 rounded border border-secondary d-none d-md-inline-flex flex-shrink-0" role="group">
            <button type="button" class="btn btn-outline-light active py-1 px-2 btn-viewport" data-mode="desktop" title="Desktop View (Full Width)">
                <i class="bi bi-display me-1"></i>Desktop
            </button>
            <button type="button" class="btn btn-outline-light py-1 px-2 btn-viewport" data-mode="tablet" title="Tablet View (768px)">
                <i class="bi bi-tablet me-1"></i>Tablet
            </button>
            <button type="button" class="btn btn-outline-light py-1 px-2 btn-viewport" data-mode="mobile" title="Mobile View (375px)">
                <i class="bi bi-phone me-1"></i>Mobile
            </button>
        </div>

        <!-- Right: Actions -->
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <button type="button" class="btn btn-sm btn-outline-warning" id="btn-refocus" title="Scroll directly to element and pulse highlight">
                <i class="bi bi-bullseye me-1"></i><span class="d-none d-sm-inline">Re-Focus</span>
            </button>

            <?php if ($selector): ?>
            <button type="button" class="btn btn-sm btn-outline-light" onclick="copyDevToolsSnippet('<?= addslashes($selector) ?>', this)" title="Copy DevTools console script to clipboard">
                <i class="bi bi-terminal me-1"></i><span class="d-none d-lg-inline">DevTools Script</span>
            </button>
            <?php endif; ?>

            <a href="<?= htmlspecialchars($url) ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Open live page in a new window">
                <i class="bi bi-box-arrow-up-right me-1"></i><span class="d-none d-sm-inline">Raw URL</span>
            </a>

            <button type="button" class="btn btn-sm btn-secondary" onclick="window.close()" title="Close Inspector Tab">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </header>

    <!-- Main Viewport Canvas -->
    <main id="viewport-wrapper">
        <!-- Loading Spinner Overlay -->
        <div id="frame-loader">
            <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;"></div>
            <h6 class="fw-bold mb-1">Rendering Live In-Situ Context...</h6>
            <p class="text-secondary small mb-0">Injecting DOM spotlight and accessibility highlighter</p>
        </div>

        <div id="device-container" class="device-frame">
            <iframe id="inspect-iframe" 
                    src="<?= htmlspecialchars($iframeSrc) ?>" 
                    title="Live Inspector View"
                    sandbox="allow-same-origin allow-scripts allow-forms allow-popups"
                    allow="clipboard-write"></iframe>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const iframe = document.getElementById('inspect-iframe');
        const loader = document.getElementById('frame-loader');
        const container = document.getElementById('device-container');

        // Hide loader once iframe has fully loaded and executed
        iframe.addEventListener('load', function() {
            setTimeout(() => {
                loader.style.opacity = '0';
                setTimeout(() => { loader.style.display = 'none'; }, 300);
            }, 400);
        });

        // Viewport Switcher Controls
        document.querySelectorAll('.btn-viewport').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.btn-viewport').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                const mode = this.dataset.mode;
                container.className = 'device-frame ' + (mode === 'desktop' ? '' : mode);
                
                // Trigger re-focus in iframe after resize transition
                setTimeout(() => {
                    sendIframeMessage('pulse');
                }, 350);
            });
        });

        // Re-focus / Pulse Element
        document.getElementById('btn-refocus').addEventListener('click', function() {
            sendIframeMessage('pulse');
            const orig = this.innerHTML;
            this.innerHTML = '<i class="bi bi-check2 text-success me-1"></i>Target Focused';
            setTimeout(() => { this.innerHTML = orig; }, 1500);
        });

        function sendIframeMessage(action) {
            try {
                if (iframe && iframe.contentWindow) {
                    iframe.contentWindow.postMessage({ action: action, selector: <?= json_encode($selector) ?> }, '*');
                }
            } catch (e) {
                console.error('PostMessage error:', e);
            }
        }

        function copySelectorText(sel, btn) {
            navigator.clipboard.writeText(sel).then(() => {
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check2 text-success"></i>';
                setTimeout(() => { btn.innerHTML = orig; }, 1500);
            });
        }

        function copyDevToolsSnippet(sel, btn) {
            const script = `(() => { const el = document.querySelector(${JSON.stringify(sel)}); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.style.outline = '4px solid #dc3545'; el.style.outlineOffset = '3px'; el.style.boxShadow = '0 0 25px rgba(220,53,69,0.85)'; console.log('%c[Site Audit] Found target element:', 'color:#dc3545;font-weight:bold;', el); } else { console.warn('[Site Audit] Element not found for selector:', ${JSON.stringify(sel)}); } })();`;
            navigator.clipboard.writeText(script).then(() => {
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check2 text-success me-1"></i>Copied!';
                setTimeout(() => { btn.innerHTML = orig; }, 2000);
            });
        }
    </script>
</body>
</html>
