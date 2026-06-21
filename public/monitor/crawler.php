<?php
/**
 * Discovery Crawler Monitoring Dashboard.
 *
 * Tracks active crawler processes, crawl history, sitemap imports,
 * and page discovery breakdowns.
 * 
 * @package Site Audit\UI\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$message = null;

// POST trigger handling
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $siteId = isset($_POST['site_id']) ? (int)$_POST['site_id'] : 0;

    if ($action === 'trigger_crawl' && $siteId > 0) {
        $script = __DIR__ . '/../cli_import.php';
        
        // Find PHP Bin
        $phpBin = 'php';
        try {
            $stmt = $pdo->prepare("SELECT value FROM settings WHERE `key` = 'php_binary_path'");
            $stmt->execute();
            $configPhp = $stmt->fetchColumn();
            if ($configPhp && file_exists($configPhp) && is_executable($configPhp)) {
                $phpBin = $configPhp;
            }
        } catch (Exception $e) {}

        // Construct background command
        // On Windows popen("start /B ...") runs in background, on Linux we append " > /dev/null 2>&1 &"
        $escapedScript = escapeshellarg($script);
        $cmd = "\"$phpBin\" $escapedScript $siteId";

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            pclose(popen("start /B $cmd", "r"));
            $message = "Crawler process started in background.";
        } else {
            exec("$cmd > /dev/null 2>&1 &");
            $message = "Crawler process started in background.";
        }
    }
}

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Scan queue monitor', 'url' => '/monitor/index.php'],
    ['label' => 'Crawler Monitor']
];

require_once __DIR__ . '/../includes/header.php'; ?>

    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-dark text-white">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3 flex-shrink-0">
                            <i class="bi bi-robot fs-3"></i>
                        </div>
                        <div>
                            <h2 class="h3 mb-0">Discovery Crawler Monitor</h2>
                            <p class="mb-0 opacity-75">Watch site crawls, sitemap discovery, and page indexing in real-time.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
             <?= htmlspecialchars($message) ?>
             <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row mb-4">
        <!-- 1. Active Crawler Run -->
        <div class="col-12 col-lg-7 mb-4">
            <div class="card text-white bg-dark h-100 shadow-sm" id="activeRunCard">
                <div class="card-header d-flex justify-content-between align-items-center border-secondary">
                    <span class="fw-bold"><i class="bi bi-play-circle-fill text-success me-2"></i>Active Crawler Process</span>
                    <span class="badge bg-secondary" id="activeStatus">Idle</span>
                </div>
                <div class="card-body d-flex flex-column justify-content-center py-4">
                    <div id="activeRunDetails" class="text-center" style="display:none;">
                        <h4 class="text-info mb-1" id="activeSiteName">-</h4>
                        <div class="text-muted small mb-3" id="activeSiteUrl">-</div>
                        
                        <div class="spinner-border text-success my-3" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Crawling...</span>
                        </div>

                        <div class="row mt-4">
                            <div class="col-6 border-end border-secondary">
                                <div class="text-muted small mb-1">Pages Found</div>
                                <h2 class="mb-0 text-success" id="activePagesFound">0</h2>
                            </div>
                            <div class="col-6">
                                <div class="text-muted small mb-1">Elapsed Time</div>
                                <h2 class="mb-0" id="activeDuration">0s</h2>
                            </div>
                        </div>

                        <div class="mt-4 p-3 bg-black bg-opacity-25 rounded text-start">
                            <div class="text-muted small mb-1">Currently Fetching:</div>
                            <code class="text-light text-break" id="activeCurrentUrl">-</code>
                        </div>
                    </div>
                    <div id="noActiveRun" class="text-center py-5 text-white-50">
                        <i class="bi bi-cloud-check fs-1 mb-2"></i>
                        <p class="mb-0">No active crawl processes running right now.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Manual Trigger / Configured Sites -->
        <div class="col-12 col-lg-5 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-lightning-charge-fill text-warning me-2"></i>Trigger Discovery</h5>
                </div>
                <div class="card-body">
                    <p class="small text-muted mb-3">Manually trigger the web crawler for sites configured with <strong>Web Crawler</strong> discovery mode.</p>
                    
                    <div id="crawlSitesList" class="list-group list-group-flush">
                        <div class="text-center py-4 text-muted">Loading sites...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Real-Time Log Console -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-dark text-white border-0 shadow-sm">
                <div class="card-header border-secondary py-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="bi bi-terminal me-2"></i>Crawler Log Stream (Live Tailing)</span>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="autoScrollLog" checked>
                        <label class="form-check-label small text-white-50" for="autoScrollLog">Auto-scroll</label>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div style="height: 300px; overflow-y: auto; padding: 15px; font-family: monospace; font-size: 0.85rem; background-color: #1e1e1e; color: #d4d4d4; white-space: pre-wrap;" id="logConsole">Waiting for logs...</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <!-- 4. Page Discovery Statistics -->
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-pie-chart-fill text-primary me-2"></i>Page Indexed Statuses</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Site</th>
                                    <th class="text-center" style="width: 100px;">New</th>
                                    <th class="text-center" style="width: 100px;">Queued</th>
                                    <th class="text-center" style="width: 100px;">Processing</th>
                                    <th class="text-center" style="width: 100px;">Scanned</th>
                                    <th class="text-center" style="width: 100px;">Excluded</th>
                                    <th class="text-center" style="width: 100px;">Discovered</th>
                                    <th class="text-end pe-4" style="width: 120px;">Total Pages</th>
                                </tr>
                            </thead>
                            <tbody id="pageStatsTable">
                                <tr><td colspan="8" class="text-center py-4 text-muted">Loading statistics...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 5. Historical Crawls -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-clock-history me-2"></i>Crawler Run History</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Site</th>
                                    <th>Status</th>
                                    <th>Pages Discovered</th>
                                    <th>Started</th>
                                    <th>Duration</th>
                                    <th class="pe-4 text-end">Details</th>
                                </tr>
                            </thead>
                            <tbody id="historyTable">
                                <tr><td colspan="6" class="text-center py-4 text-muted">Loading history...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let isActiveCrawl = false;

        function formatTime(secs) {
            if (secs < 60) return secs + 's';
            const mins = Math.floor(secs / 60);
            const remainSecs = secs % 60;
            return mins + 'm ' + remainSecs + 's';
        }

        function formatTimestamp(dtString) {
            if (!dtString) return '-';
            try {
                // Parse SQL Datetime
                const d = new Date(dtString.replace(' ', 'T') + 'Z');
                return d.toLocaleDateString([], {month: 'short', day: 'numeric'}) + ' ' + 
                       d.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
            } catch(e) {
                return dtString;
            }
        }

        function colorizeLogLine(line) {
            let color = '#d4d4d4'; // Default
            if (line.includes('[ERROR]')) color = '#f8d7da';
            else if (line.includes('Crawler Error')) color = '#f8d7da';
            else if (line.includes('[WARN]')) color = '#fff3cd';
            else if (line.includes('Crawler Result') || line.includes('Crawler Update') || line.includes('completed successfully')) color = '#d1e7dd';
            else if (line.includes('Crawling:')) color = '#81a1c1';
            else if (line.includes('Starting Crawl')) color = '#b48ead';
            return `<span style="display: block; color: ${color}; font-family: monospace;">${line}</span>`;
        }

        function updateCrawlerStats() {
            fetch('/api/crawler_stats.php')
                .then(response => response.json())
                .then(data => {
                    if (!data.success) return;

                    // 1. Active Run Status
                    const cardEl = document.getElementById('activeRunCard');
                    const badgeEl = document.getElementById('activeStatus');
                    const detailsEl = document.getElementById('activeRunDetails');
                    const emptyEl = document.getElementById('noActiveRun');

                    if (data.active_run) {
                        isActiveCrawl = true;
                        badgeEl.innerText = 'Running';
                        badgeEl.className = 'badge bg-success';
                        cardEl.className = 'card text-white bg-dark h-100 shadow-sm border-success border-2';

                        document.getElementById('activeSiteName').innerText = data.active_run.site_name;
                        document.getElementById('activeSiteUrl').innerText = data.active_run.site_url;
                        document.getElementById('activePagesFound').innerText = data.active_run.pages_found;
                        document.getElementById('activeDuration').innerText = formatTime(data.active_run.elapsed);
                        document.getElementById('activeCurrentUrl').innerText = data.active_run.current_page || 'Initializing...';

                        detailsEl.style.display = 'block';
                        emptyEl.style.display = 'none';
                    } else {
                        isActiveCrawl = false;
                        badgeEl.innerText = 'Idle';
                        badgeEl.className = 'badge bg-secondary';
                        cardEl.className = 'card text-white bg-dark h-100 shadow-sm';
                        
                        detailsEl.style.display = 'none';
                        emptyEl.style.display = 'block';
                    }

                    // 2. Crawler Sites (Trigger list)
                    const sitesList = document.getElementById('crawlSitesList');
                    if (data.crawl_sites.length === 0) {
                        sitesList.innerHTML = '<div class="text-center py-4 text-muted">No sites configured in "Crawl" mode.</div>';
                    } else {
                        sitesList.innerHTML = data.crawl_sites.map(site => {
                            const isRunningThis = data.active_run && data.active_run.site_id == site.id;
                            return `
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0 py-3">
                                    <div class="text-wrap" style="max-width: 70%;">
                                        <h6 class="mb-0 fw-bold">${site.name}</h6>
                                        <small class="text-muted text-break">${site.base_url}</small>
                                        <div class="mt-1" style="font-size: 0.75rem;">
                                            <span class="badge bg-light text-dark border me-1">Max: ${site.max_pages}</span>
                                            <span class="badge bg-light text-dark border">Delay: ${site.crawl_throttle}ms</span>
                                        </div>
                                    </div>
                                    <form method="post">
                                        <input type="hidden" name="site_id" value="${site.id}">
                                        <input type="hidden" name="action" value="trigger_crawl">
                                        <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill px-3" 
                                                ${(isActiveCrawl || isRunningThis) ? 'disabled' : ''}>
                                            ${isRunningThis ? 'Crawling...' : 'Crawl Now'}
                                        </button>
                                    </form>
                                </div>
                            `;
                        }).join('');
                    }

                    // 3. Log tail console
                    const consoleEl = document.getElementById('logConsole');
                    const autoScroll = document.getElementById('autoScrollLog').checked;
                    
                    if (data.log_tail && data.log_tail.trim()) {
                        const formattedLines = data.log_tail.split('\n')
                            .filter(l => l.trim().length > 0)
                            .map(colorizeLogLine)
                            .join('');
                        consoleEl.innerHTML = formattedLines;
                        
                        if (autoScroll) {
                            consoleEl.scrollTop = consoleEl.scrollHeight;
                        }
                    } else {
                        consoleEl.innerHTML = '<span class="text-muted">No logs recorded yet.</span>';
                    }

                    // 4. Page stats breakdown
                    const statsTable = document.getElementById('pageStatsTable');
                    if (data.site_stats.length === 0) {
                        statsTable.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">No discovery statistics found.</td></tr>';
                    } else {
                        statsTable.innerHTML = data.site_stats.map(row => `
                            <tr>
                                <td class="ps-4 fw-bold small">${row.site_name}</td>
                                <td class="text-center small">${row.new}</td>
                                <td class="text-center small">${row.queued}</td>
                                <td class="text-center small text-warning">${row.processing}</td>
                                <td class="text-center small text-success">${row.scanned}</td>
                                <td class="text-center small text-muted">${row.excluded}</td>
                                <td class="text-center small text-info">${row.discovered}</td>
                                <td class="text-end pe-4 fw-bold text-primary">${row.total}</td>
                            </tr>
                        `).join('');
                    }

                    // 5. History table
                    const historyTable = document.getElementById('historyTable');
                    if (data.history.length === 0) {
                        historyTable.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No crawl history found.</td></tr>';
                    } else {
                        historyTable.innerHTML = data.history.map(row => {
                            let statusBadge = '<span class="badge bg-success">Success</span>';
                            if (row.status === 'failed') {
                                statusBadge = `<span class="badge bg-danger" title="${row.error_message || 'Unknown Error'}">Failed</span>`;
                            }
                            return `
                                <tr>
                                    <td class="ps-4">
                                        <small class="fw-bold d-block">${row.site_name}</small>
                                        <small class="text-muted text-break">${row.site_url}</small>
                                    </td>
                                    <td>${statusBadge}</td>
                                    <td><strong>${row.pages_found}</strong> pages</td>
                                    <td><small>${formatTimestamp(row.started_at)}</small></td>
                                    <td><small class="text-muted">${formatTime(row.duration)}</small></td>
                                    <td class="pe-4 text-end">
                                        ${row.error_message ? `<button class="btn btn-sm btn-outline-danger" onclick="alert('${row.error_message.replace(/'/g, "\\'")}')">View Error</button>` : '<span class="text-muted">-</span>'}
                                    </td>
                                </tr>
                            `;
                        }).join('');
                    }
                })
                .catch(err => {
                    console.error("Error polling crawler stats:", err);
                });
        }

        // Poll every 2 seconds
        updateCrawlerStats();
        setInterval(updateCrawlerStats, 2000);
    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
