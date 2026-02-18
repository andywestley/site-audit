<?php
require_once __DIR__ . '/includes/init.php';

debugLog("Loading edit_site.php...");

use App\Database;

try {
    require_once __DIR__ . '/../vendor/autoload.php';
    
    $db = new Database(__DIR__ . '/../db/database.sqlite');
    $pdo = $db->getPdo();
    debugLog("DB connected.");

    $id = $_GET['id'] ?? null;
    $isNew = !$id;

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update') {
        $name = $_POST['name'] ?? '';
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        $frequency = $_POST['frequency'] ?? 'hourly';
        $scan_time = $_POST['scan_time'] ?? '00:00';
        $scan_day = (int)($_POST['scan_day'] ?? 1); // 1 = Monday
        
        $discovery_mode = $_POST['discovery_mode'] ?? 'sitemap';
        $max_pages = (int)($_POST['max_pages'] ?? 100);
        $crawl_throttle = (int)($_POST['crawl_throttle'] ?? 2000);
        $run_crawl_on_import = isset($_POST['run_crawl_on_import']) ? 1 : 0;
        
        // Statement Details
        $org_name = $_POST['org_name'] ?? '';
        $statement_contact_email = $_POST['statement_contact_email'] ?? '';
        $statement_contact_phone = $_POST['statement_contact_phone'] ?? '';
        $statement_response_days = $_POST['statement_response_days'] ?? '';
        $statement_feedback_contact = $_POST['statement_feedback_contact'] ?? '';
        $statement_fix_date = $_POST['statement_fix_date'] ?? '';
        
        $cookie_selector = $_POST['cookie_selector'] ?? null;
        $cookie_strategy = $_POST['cookie_strategy'] ?? 'default';
        $extra_css = $_POST['extra_css'] ?? null;
        
        $target_version = $_POST['target_version'] ?? '2.2';
        $target_level = $_POST['target_level'] ?? 'AA';
        
        $sql = "UPDATE sites SET 
                name = ?, enabled = ?, frequency = ?, scan_time = ?, scan_day = ?,
                org_name = ?, statement_contact_email = ?, statement_contact_phone = ?,
                statement_response_days = ?, statement_feedback_contact = ?, statement_fix_date = ?,
                cookie_selector = ?, cookie_strategy = ?, extra_css = ?,
                discovery_mode = ?, max_pages = ?, crawl_throttle = ?, run_crawl_on_import = ?,
                target_version = ?, target_level = ?
                WHERE id = ?";
                
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $name, $enabled, $frequency, $scan_time, $scan_day,
            $org_name, $statement_contact_email, $statement_contact_phone,
            $statement_response_days, $statement_feedback_contact, $statement_fix_date,
            $cookie_selector, $cookie_strategy, $extra_css,
            $discovery_mode, $max_pages, $crawl_throttle, $run_crawl_on_import,
            $target_version, $target_level,
            $id
        ]);
        
        $message = "Site updated successfully.";
    } elseif ($action === 'create') {
        $name = $_POST['name'] ?? '';
        $base_url = $_POST['base_url'] ?? '';
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        $frequency = $_POST['frequency'] ?? 'hourly';
        $scan_time = $_POST['scan_time'] ?? '00:00';
        $scan_day = (int)($_POST['scan_day'] ?? 1);
        
        $discovery_mode = $_POST['discovery_mode'] ?? 'sitemap';
        $max_pages = (int)($_POST['max_pages'] ?? 100);
        $crawl_throttle = (int)($_POST['crawl_throttle'] ?? 2000);
        $run_crawl_on_import = isset($_POST['run_crawl_on_import']) ? 1 : 0;
        
        $org_name = $_POST['org_name'] ?? '';
        $statement_contact_email = $_POST['statement_contact_email'] ?? '';
        $statement_contact_phone = $_POST['statement_contact_phone'] ?? '';
        $statement_response_days = $_POST['statement_response_days'] ?? '';
        $statement_feedback_contact = $_POST['statement_feedback_contact'] ?? '';
        $statement_fix_date = $_POST['statement_fix_date'] ?? '';
        
        $cookie_selector = $_POST['cookie_selector'] ?? null;
        $cookie_strategy = $_POST['cookie_strategy'] ?? 'default';
        $extra_css = $_POST['extra_css'] ?? null;
        
        $target_version = $_POST['target_version'] ?? '2.2';
        $target_level = $_POST['target_level'] ?? 'AA';

        $sql = "INSERT INTO sites (
                    name, base_url, enabled, frequency, scan_time, scan_day,
                    org_name, statement_contact_email, statement_contact_phone,
                    statement_response_days, statement_feedback_contact, statement_fix_date,
                    cookie_selector, cookie_strategy, extra_css,
                    discovery_mode, max_pages, crawl_throttle, run_crawl_on_import,
                    target_version, target_level
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $name, $base_url, $enabled, $frequency, $scan_time, $scan_day,
            $org_name, $statement_contact_email, $statement_contact_phone,
            $statement_response_days, $statement_feedback_contact, $statement_fix_date,
            $cookie_selector, $cookie_strategy, $extra_css,
            $discovery_mode, $max_pages, $crawl_throttle, $run_crawl_on_import,
            $target_version, $target_level
        ]);
        
        $id = $pdo->lastInsertId();
        
        // Handle Initial Scan
        if (isset($_POST['initial_scan']) && $_POST['initial_scan'] == '1') {
            $script = __DIR__ . '/cli_import.php';
            $logFile = __DIR__ . '/../logs/cli_debug.txt';
            
            // Re-use logic for finding PHP binary
            $phpBin = 'php';
            $pStmt = $pdo->query("SELECT value FROM settings WHERE key = 'php_binary_path'");
            $configPhp = $pStmt->fetchColumn();
            if ($configPhp && file_exists($configPhp) && is_executable($configPhp)) {
                $phpBin = $configPhp;
            } else if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                $possiblePaths = [PHP_BINARY, '/usr/bin/php', '/usr/local/bin/php', '/opt/plesk/php/8.3/bin/php', '/opt/plesk/php/8.2/bin/php'];
                foreach ($possiblePaths as $path) {
                    if ($path && file_exists($path) && is_executable($path)) {
                        $phpBin = $path;
                        break;
                    }
                }
            }

            $cmd = "\"$phpBin\" \"$script\" $id";
            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] Starting Initial Scan: $cmd\n", FILE_APPEND);

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                pclose(popen("start /B $cmd", "r")); 
            } else {
                exec("$cmd >> \"$logFile\" 2>&1 &");
            }
        }

        header("Location: site.php?id=$id&created=1");
        exit;
    } elseif ($action === 'rescan_sitemap') {
        // Run the import CLI script (which now handles both Sitemap and Crawler modes)
        // Background it if possible, or run it and show output?
        // For "Run Crawler Now", the user probably wants to see it start.
        // But a crawl takes a long time. 
        // If sitemap, it's fast.
        
        // Let's run it via exec, but we need to know if we should wait.
        // Ideally we background it.
        
        $script = __DIR__ . '/cli_import.php';
        $logFile = __DIR__ . '/../logs/cli_debug.txt';
        
        // Determine PHP Path
        $phpBin = 'php'; // Default fallback

        // 1. Check Settings
        $pStmt = $pdo->query("SELECT value FROM settings WHERE key = 'php_binary_path'");
        $configPhp = $pStmt->fetchColumn();
        if ($configPhp && file_exists($configPhp) && is_executable($configPhp)) {
            $phpBin = $configPhp;
        } 
        
        // 2. Auto-detect if not configured (and on Linux)
        if ($phpBin === 'php' && strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            $possiblePaths = [
                PHP_BINARY, // The PHP executing this script
                '/usr/bin/php',
                '/usr/local/bin/php',
                '/usr/bin/php8.1',
                '/usr/bin/php8.2',
                '/usr/bin/php8.3',
                // Plesk Paths
                '/opt/plesk/php/8.3/bin/php',
                '/opt/plesk/php/8.2/bin/php',
                '/opt/plesk/php/8.1/bin/php',
                '/opt/plesk/php/8.0/bin/php',
                // cPanel/Other
                '/usr/local/lsws/lsphp81/bin/php',
                '/usr/local/lsws/lsphp82/bin/php',
            ];

            foreach ($possiblePaths as $path) {
                if ($path && file_exists($path) && is_executable($path)) {
                    // Avoid FPM/CGI headers if possible
                    if (str_contains($path, 'fpm') || str_contains($path, 'cgi')) continue;
                    
                    $phpBin = $path;
                    break;
                }
            }
        }

        $cmd = "\"$phpBin\" \"$script\" $id";
        
        // Log start
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] Starting: $cmd\n", FILE_APPEND);

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            pclose(popen("start /B $cmd", "r")); 
            $message = "Process started in background.";
        } else {
            // redirect both stdout and stderr to log file for debugging
            exec("$cmd >> \"$logFile\" 2>&1 &");
            $message = "Process started in background. Check logs/cli_debug.txt for details.";
        }
    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM sites WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: index.php');
        exit;
    }
}

// Fetch Site
// Fetch Site or Default
if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
    $stmt->execute([$id]);
    $site = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$site) {
        debugLog("Site not found in DB.");
        die("Site not found");
    }
} else {
    // Default for New Site
    $site = [
        'name' => '',
        'base_url' => '',
        'enabled' => 1,
        'frequency' => 'hourly',
        'scan_time' => '00:00',
        'scan_day' => 1,
        'cookie_strategy' => 'default',
        'discovery_mode' => 'sitemap',
        'max_pages' => 100,
        'crawl_throttle' => 2000,
        'run_crawl_on_import' => 1, 
        'target_version' => '2.2',
        'target_level' => 'AA',
        'org_name' => '',
        'statement_contact_email' => '',
        'statement_contact_phone' => '',
        'statement_response_days' => '',
        'statement_feedback_contact' => '',
        'statement_fix_date' => '',
        'cookie_selector' => '',
        'extra_css' => '',
    ];
}

} catch (Throwable $e) {
    debugLog("FATAL ERROR: " . $e->getMessage());
    echo "<h1>500 Internal Server Error</h1>";
    echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Check logs/application.log for details.</p>";
    exit;
}
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
];
if ($id) {
    $breadcrumbs[] = ['label' => $site['name'], 'url' => "site.php?id=$id"];
    $breadcrumbs[] = ['label' => 'Settings'];
} else {
    $breadcrumbs[] = ['label' => 'Add New Site'];
}

require_once __DIR__ . '/includes/header.php';
?>
    <div class="row">
        <div class="col-md-10 mx-auto">
            <div class="card shadow-sm">
                <div class="card-header bg-white p-0">
                    <ul class="nav nav-tabs card-header-tabs m-0 p-2 bg-light border-bottom-0" id="siteTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active fw-bold" data-bs-toggle="tab" data-bs-target="#general" type="button">General</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#discovery" type="button">Discovery</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#scanner" type="button">Scanner</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#statement" type="button">Statement</button>
                        </li>
                        <?php if ($id): ?>
                        <li class="nav-item ms-auto">
                            <button class="nav-link text-danger fw-bold" data-bs-toggle="tab" data-bs-target="#danger" type="button">Danger Zone</button>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <div class="card-body p-4">
                    <?php if (isset($message)): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                             <?= htmlspecialchars($message) ?>
                             <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="edit_site.php<?= $id ? '?id=' . $id : '' ?>" id="siteForm">
                        <div class="tab-content">
                            
                            <!-- TAB: GENERAL -->
                            <div class="tab-pane fade show active" id="general">
                                <h5 class="mb-3 text-secondary"><?= $id ? 'Edit Site Settings' : 'Add New Site' ?></h5>
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label for="name" class="form-label">Site Name</label>
                                        <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($site['name']) ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Status</label>
                                        <div class="form-check form-switch mt-2">
                                            <input class="form-check-input" type="checkbox" id="enabled" name="enabled" <?= $site['enabled'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="enabled">Enable Scanning</label>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label for="base_url" class="form-label">Base URL / Sitemap</label>
                                        <input type="text" class="form-control <?= $id ? 'bg-light' : '' ?>" id="base_url" name="base_url" value="<?= htmlspecialchars($site['base_url']) ?>" <?= $id ? 'readonly' : '' ?> placeholder="https://example.com/sitemap.xml">
                                        <?php if ($id): ?>
                                            <div class="form-text">To change the URL, verify a new site and delete this one.</div>
                                        <?php else: ?>
                                            <div class="form-text">Enter the homepage URL or full sitemap XML URL.</div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="col-12"><hr class="my-2"></div>
                                    
                                    <div class="col-md-4">
                                        <label class="form-label">Scan Frequency</label>
                                        <select name="frequency" id="freqSelect" class="form-select">
                                            <option value="hourly" <?= ($site['frequency'] ?? '') === 'hourly' ? 'selected' : '' ?>>Hourly</option>
                                            <option value="daily" <?= ($site['frequency'] ?? '') === 'daily' ? 'selected' : '' ?>>Nightly (Daily)</option>
                                            <option value="weekly" <?= ($site['frequency'] ?? '') === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                                            <option value="cron" <?= ($site['frequency'] ?? '') === 'cron' ? 'selected' : '' ?>>Continuous (Every CRON)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4" id="daySelectGroup" style="display:none;">
                                        <label class="form-label">Day of Week</label>
                                        <select name="scan_day" class="form-select">
                                            <option value="1" <?= ($site['scan_day'] ?? 1) == 1 ? 'selected' : '' ?>>Monday</option>
                                            <option value="2" <?= ($site['scan_day'] ?? 1) == 2 ? 'selected' : '' ?>>Tuesday</option>
                                            <option value="3" <?= ($site['scan_day'] ?? 1) == 3 ? 'selected' : '' ?>>Wednesday</option>
                                            <option value="4" <?= ($site['scan_day'] ?? 1) == 4 ? 'selected' : '' ?>>Thursday</option>
                                            <option value="5" <?= ($site['scan_day'] ?? 1) == 5 ? 'selected' : '' ?>>Friday</option>
                                            <option value="6" <?= ($site['scan_day'] ?? 1) == 6 ? 'selected' : '' ?>>Saturday</option>
                                            <option value="0" <?= ($site['scan_day'] ?? 1) == 0 ? 'selected' : '' ?>>Sunday</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4" id="timeSelectGroup">
                                        <label class="form-label">Preferred Scan Time</label>
                                        <input type="time" name="scan_time" class="form-control" value="<?= htmlspecialchars($site['scan_time'] ?? '00:00') ?>">
                                    </div>

                                    <div class="col-12 mt-2 text-end">
                                        <a href="#" id="toggleVisualizer" class="small text-decoration-none text-muted border-bottom border-secondary"> Show Schedule Heatmap</a>
                                    </div>

                                    <div class="col-12 mt-2" id="scheduleVisualizer" style="display:none;">
                                        <div class="border rounded p-2 bg-white">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <label class="form-label small fw-bold text-muted mb-0">Weekly Schedule Heatmap (24h x 7d)</label>
                                                <div class="small d-flex align-items-center flex-wrap">
                                                    <strong class="me-2 text-muted">Legend:</strong>
                                                    <span class="badge bg-light text-dark border me-1">0 Jobs</span>
                                                    <span class="badge bg-success-subtle text-dark border me-1">1-2 Jobs</span>
                                                    <span class="badge bg-warning text-dark border me-1">3-5 Jobs</span>
                                                    <span class="badge bg-danger text-white border me-1">6+ Jobs</span>
                                                    <span class="badge bg-transparent text-dark border border-primary border-2">Your Selection</span>
                                                </div>
                                            </div>
                                            
                                            <div id="scheduleGrid" style="display: grid; grid-template-columns: 50px repeat(7, 1fr); gap: 2px; font-size: 0.75rem;">
                                                <!-- Grid Generated by JS -->
                                                <div class="text-muted p-3" style="grid-column: 1 / -1;">Loading schedule...</div>
                                            </div>
                                            <div class="mt-2 text-end">
                                                <small class="text-muted fst-italic" id="scheduleMeta">Select a day/time to see conflicts.</small>
                                            </div>
                                        </div>
                                    </div>

                                    <script>
                                        const freqSelect = document.getElementById('freqSelect');
                                        const dayGroup = document.getElementById('daySelectGroup');
                                        const timeGroup = document.getElementById('timeSelectGroup');
                                        const visualizer = document.getElementById('scheduleVisualizer');
                                        const toggleBtn = document.getElementById('toggleVisualizer');
                                        const grid = document.getElementById('scheduleGrid');
                                        
                                        function updateFreqUI() {
                                            const val = freqSelect.value;
                                            
                                            // Input Visibility
                                            if (val === 'weekly') {
                                                dayGroup.style.display = 'block';
                                                timeGroup.style.display = 'block';
                                                if (visualizer.style.display === 'none') toggleVisualizer(true);
                                            } else if (val === 'daily') {
                                                dayGroup.style.display = 'none';
                                                timeGroup.style.display = 'block';
                                            } else {
                                                dayGroup.style.display = 'none';
                                                timeGroup.style.display = 'none';
                                            }
                                        }

                                        function toggleVisualizer(forceShow = null) {
                                            const isHidden = visualizer.style.display === 'none';
                                            const shouldShow = forceShow !== null ? forceShow : isHidden;

                                            if (shouldShow) {
                                                visualizer.style.display = 'block';
                                                toggleBtn.innerText = 'Hide Schedule Heatmap';
                                                loadSchedules();
                                            } else {
                                                visualizer.style.display = 'none';
                                                toggleBtn.innerText = 'Show Schedule Heatmap';
                                            }
                                        }

                                        toggleBtn.addEventListener('click', (e) => { e.preventDefault(); toggleVisualizer(); });
                                        freqSelect.addEventListener('change', updateFreqUI);
                                        setTimeout(updateFreqUI, 100);

                                        // Click Handler for Grid Cells
                                        function selectSlot(day, hour) {
                                            const daySelect = document.querySelector('select[name="scan_day"]');
                                            const timeInput = document.querySelector('input[name="scan_time"]');
                                            
                                            if (daySelect) {
                                                daySelect.value = day;
                                                daySelect.dispatchEvent(new Event('change'));
                                            }
                                            
                                            if (timeInput) {
                                                timeInput.value = `${hour.toString().padStart(2, '0')}:00`;
                                                timeInput.dispatchEvent(new Event('change'));
                                            }
                                            
                                            // Ensure Frequency is Weekly if they click a specific day slot so it makes sense?
                                            // The user might be in Daily mode. Clicking a slot in Daily mode implies...
                                            // If they click, they probably expect that specific day/time.
                                            // But if they are in Daily mode, the Day doesn't matter (hidden).
                                            // Let's just update the values. If they switch to Weekly later, the Day is set.
                                        }

                                        function loadSchedules() {
                                            fetch('api/schedules.php')
                                                .then(r => r.json())
                                                .then(data => {
                                                    if(data.success) renderGrid(data.schedules);
                                                });
                                        }

                                        function renderGrid(schedules) {
                                            const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                                            let html = '';

                                            // Header Row: Timer + Days
                                            html += '<div class="text-muted text-center fw-bold"></div>'; // Corner
                                            days.forEach(d => html += `<div class="text-center fw-bold pb-1 border-bottom">${d}</div>`);

                                            // Rows: 00:00 to 23:00
                                            for (let h = 0; h < 24; h++) {
                                                const timeLabel = `${h.toString().padStart(2, '0')}:00`;
                                                html += `<div class="text-end pe-2 text-muted align-self-center" style="font-size:0.7em;">${timeLabel}</div>`;

                                                for (let d = 0; d < 7; d++) {
                                                    // Filter jobs for this specific Day + Hour
                                                    const jobs = schedules.filter(s => {
                                                        const sHour = parseInt(s.time.split(':')[0]);
                                                        if (s.frequency === 'daily') return sHour === h;
                                                        if (s.frequency === 'weekly') return s.day === d && sHour === h;
                                                        return false;
                                                    });

                                                    const count = jobs.length;
                                                    let bgClass = 'bg-light';
                                                    if (count > 0) bgClass = 'bg-success-subtle';
                                                    if (count > 2) bgClass = 'bg-warning';
                                                    if (count > 5) bgClass = 'bg-danger text-white';

                                                    // Highlight User Selection
                                                    const selDayStart = parseInt(document.querySelector('select[name="scan_day"]').value);
                                                    const selTime = document.querySelector('input[name="scan_time"]').value; // HH:MM
                                                    const selHour = selTime ? parseInt(selTime.split(':')[0]) : 0;
                                                    
                                                    let borderClass = 'border-light';
                                                    const isWeekly = freqSelect.value === 'weekly';
                                                    const isDaily = freqSelect.value === 'daily';

                                                    let isSelected = false;
                                                    if (isWeekly && d === selDayStart && h === selHour) isSelected = true;
                                                    if (isDaily && h === selHour) isSelected = true;

                                                    if (isSelected) borderClass = 'border-primary border-2';

                                                    // Tooltip Content
                                                    const title = jobs.length > 0 ? 
                                                        `${count} Jobs:\n` + jobs.map(j => `- ${j.name} (${j.mode})`).join('\n') : 
                                                        'No jobs scheduled';

                                                    html += `
                                                        <div class="rounded border ${bgClass} ${borderClass} text-center" 
                                                             style="height: 20px; cursor: pointer;" 
                                                             title="${title}"
                                                             onclick="selectSlot(${d}, ${h})"
                                                             data-bs-toggle="tooltip">
                                                             ${count > 0 ? count : ''}
                                                        </div>
                                                    `;
                                                }
                                            }
                                            
                                            grid.innerHTML = html;
                                            
                                            // Re-init tooltips
                                            var tooltips = [].slice.call(document.querySelectorAll('#scheduleGrid [data-bs-toggle="tooltip"]'));
                                            tooltips.map(function (t) { return new bootstrap.Tooltip(t); });

                                            // Meta
                                            const total = schedules.length;
                                            document.getElementById('scheduleMeta').innerText = `${total} schedules found. Click a cell to set time.`;
                                        }
                                        
                                        // Re-render listeners
                                        const daySelect = document.querySelector('select[name="scan_day"]');
                                        const timeInput = document.querySelector('input[name="scan_time"]');
                                        if(daySelect) daySelect.addEventListener('change', () => loadSchedules());
                                        if(timeInput) timeInput.addEventListener('change', () => loadSchedules());
                                    </script>

                                    <div class="col-12"><hr class="my-2"></div>

                                    <div class="col-12 mt-4">
                                        <div class="card border-warning-subtle shadow-sm">
                                            <div class="card-header bg-light py-2">
                                                <h6 class="mb-0 small fw-bold text-muted text-uppercase"><i class="bi bi-bullseye me-2"></i>Audit Mandate & Compliance Target</h6>
                                            </div>
                                            <div class="card-body">
                                                <p class="small text-muted mb-3">Select the WCAG version and level you are legally or contractually required to meet. Failing criteria within this target will penalize your <strong>primary compliance score</strong>. Issues outside this target are tracked as recommended enhancements.</p>
                                                
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label fw-bold small">Target WCAG Version</label>
                                                        <select name="target_version" class="form-select">
                                                            <option value="2.2" selected>WCAG 2.2 (Current Standard)</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label fw-bold small">Target Compliance Level</label>
                                                        <select name="target_level" class="form-select">
                                                            <option value="A" <?= ($site['target_level'] ?? '') === 'A' ? 'selected' : '' ?>>Level A (Minimum)</option>
                                                            <option value="AA" <?= ($site['target_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>Level AA (Standard)</option>
                                                            <option value="AAA" <?= ($site['target_level'] ?? '') === 'AAA' ? 'selected' : '' ?>>Level AAA (Optimal)</option>
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB: DISCOVERY -->
                            <div class="tab-pane fade" id="discovery">
                                <h5 class="mb-3 text-secondary">Discovery & Crawling</h5>
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-4">
                                        <label class="form-label">Discovery Method</label>
                                        <select name="discovery_mode" class="form-select" id="discoveryModeSelect">
                                            <option value="sitemap" <?= ($site['discovery_mode'] ?? 'sitemap') === 'sitemap' ? 'selected' : '' ?>>Sitemap XML</option>
                                            <option value="crawl" <?= ($site['discovery_mode'] ?? 'sitemap') === 'crawl' ? 'selected' : '' ?>>Web Crawler</option>
                                        </select>
                                    </div>
                                     <div class="col-md-4 crawl-settings" style="display:none;">
                                        <label class="form-label">Max Pages</label>
                                        <input type="number" class="form-control" name="max_pages" value="<?= $site['max_pages'] ?? 100 ?>">
                                    </div>
                                    <div class="col-md-4 crawl-settings" style="display:none;">
                                        <label class="form-label">Throttle (ms)</label>
                                        <input type="number" class="form-control" name="crawl_throttle" value="<?= $site['crawl_throttle'] ?? 2000 ?>">
                                    </div>
                                </div>
                                <div class="row g-3 mb-4 crawl-settings" style="display:none;">
                                    <div class="col-12">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="run_crawl_on_import" name="run_crawl_on_import" <?= ($site['run_crawl_on_import'] ?? 0) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="run_crawl_on_import"><strong>Auto-Run Discovery on Import</strong></label>
                                            <div class="form-text">If enabled, the crawler will run automatically during scheduled imports/scans. If disabled, new pages will only be found via Manual Crawl.</div>
                                        </div>
                                    </div>
                                </div>
                                
                                <script>
                                    document.getElementById('discoveryModeSelect').addEventListener('change', function() {
                                        const mode = this.value;
                                        document.querySelectorAll('.crawl-settings').forEach(el => {
                                            el.style.display = (mode === 'crawl') ? 'block' : 'none';
                                        });
                                        
                                        // Update Action UI
                                        const sitemapInfo = document.getElementById('sitemapActionInfo');
                                        const crawlInfo = document.getElementById('crawlActionInfo');
                                        if(mode === 'crawl') {
                                            sitemapInfo.style.display = 'none';
                                            crawlInfo.style.display = 'block';
                                        } else {
                                            sitemapInfo.style.display = 'block';
                                            crawlInfo.style.display = 'none';
                                        }
                                    });
                                </script>

                                <div class="card bg-light border-0">
                                    <div class="card-body">
                                        <div id="crawlActionInfo" style="display:none;">
                                            <h6 class="fw-bold"><i class="bi bi-robot"></i> Manual Crawl</h6>
                                            <p class="small text-muted mb-2">Manually trigger the crawler to discover pages immediately.</p>
                                            <button type="submit" name="action" value="rescan_sitemap" class="btn btn-primary btn-sm" onclick="return confirm('Start a manual crawl? This may take some time.');">
                                                Run Crawler Now
                                            </button>
                                        </div>
                                        
                                        <div id="sitemapActionInfo">
                                            <h6 class="fw-bold"><i class="bi bi-diagram-3"></i> Sync Sitemap</h6>
                                            <p class="small text-muted mb-2">Sync the database with the current sitemap.xml. Adds new pages and removes missing ones.</p>
                                            <button type="submit" name="action" value="rescan_sitemap" class="btn btn-primary btn-sm" onclick="return confirm('Sync with sitemap?');">
                                                Import & Sync Pages
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <script>document.getElementById('discoveryModeSelect').dispatchEvent(new Event('change'));</script>
                            </div>

                            <!-- TAB: SCANNER -->
                            <div class="tab-pane fade" id="scanner">
                                <h5 class="mb-3 text-secondary">Scanner Configuration</h5>
                                
                                <div class="mb-3">
                                    <div class="input-group">
                                        <input type="text" class="form-control" name="cookie_selector" id="cookie_selector_input" value="<?= htmlspecialchars($site['cookie_selector'] ?? '') ?>" placeholder="e.g. #accept-cookies-btn">
                                        <button class="btn btn-outline-secondary" type="button" id="btnDetectCookie">
                                            <i class="bi bi-magic"></i> Detect
                                        </button>
                                    </div>
                                    <div class="form-text">CSS selector for the "Accept" button.</div>
                                    <div id="detectStatus" class="small mt-1"></div>
                                    
                                    <?php if (!empty($site['detected_cookie_platform'])): ?>
                                        <div class="alert alert-info d-flex align-items-center mt-2 py-2">
                                            <i class="bi bi-robot me-2 fs-4"></i>
                                            <div class="flex-grow-1 small">
                                                <strong>Auto-Detected:</strong> <?= htmlspecialchars($site['detected_cookie_platform']) ?>
                                                <div class="text-muted">Selector: <code><?= htmlspecialchars($site['detected_cookie_selector'] ?? 'N/A') ?></code></div>
                                            </div>
                                            <?php if (!empty($site['detected_cookie_selector']) && ($site['cookie_selector'] ?? '') !== $site['detected_cookie_selector']): ?>
                                                <button type="button" class="btn btn-sm btn-primary" onclick="document.getElementById('cookie_selector_input').value = '<?= htmlspecialchars($site['detected_cookie_selector']) ?>';">
                                                    Use This
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Cookie Strategy</label>
                                    <select name="cookie_strategy" class="form-select">
                                        <option value="default" <?= ($site['cookie_strategy'] ?? 'default') === 'default' ? 'selected' : '' ?>>Default (Click + Safety Hide)</option>
                                        <option value="hide" <?= ($site['cookie_strategy'] ?? '') === 'hide' ? 'selected' : '' ?>>Force Hide (CSS injection only)</option>
                                        <option value="none" <?= ($site['cookie_strategy'] ?? '') === 'none' ? 'selected' : '' ?>>None (Leave visible)</option>
                                    </select>
                                    <div class="form-text">How the scanner should handle cookie banners.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Extra CSS (Hide Elements)</label>
                                    <textarea class="form-control font-monospace" name="extra_css" rows="4" placeholder="#cookie-banner { display: none !important; }"><?= htmlspecialchars($site['extra_css'] ?? '') ?></textarea>
                                </div>
                            </div>

                            <!-- TAB: STATEMENT -->
                            <div class="tab-pane fade" id="statement">
                                <h5 class="mb-3 text-secondary">Accessibility Statement Defaults</h5>
                                <div class="mb-3">
                                    <label class="form-label">Organisation Name</label>
                                    <input type="text" class="form-control" name="org_name" value="<?= htmlspecialchars($site['org_name'] ?? '') ?>">
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Status Contact Email</label>
                                        <input type="email" class="form-control" name="statement_contact_email" value="<?= htmlspecialchars($site['statement_contact_email'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Status Contact Phone</label>
                                        <input type="text" class="form-control" name="statement_contact_phone" value="<?= htmlspecialchars($site['statement_contact_phone'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                         <label class="form-label">Response Time (Days)</label>
                                         <input type="text" class="form-control" name="statement_response_days" value="<?= htmlspecialchars($site['statement_response_days'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                         <label class="form-label">Planned Fix Date</label>
                                         <input type="text" class="form-control" name="statement_fix_date" value="<?= htmlspecialchars($site['statement_fix_date'] ?? '') ?>">
                                    </div>
                                    <div class="col-12">
                                         <label class="form-label">Feedback Contact (Dept/Role)</label>
                                         <input type="text" class="form-control" name="statement_feedback_contact" value="<?= htmlspecialchars($site['statement_feedback_contact'] ?? '') ?>">
                                    </div>
                                </div>
                            </div>

                            <!-- TAB: DANGER ZONE -->
                            <?php if ($id): ?>
                            <div class="tab-pane fade" id="danger">
                                <h5 class="mb-3 text-danger">Actions & Danger Zone</h5>
                                
                                <div class="card border-warning mb-4">
                                    <div class="card-body">
                                        <h6 class="fw-bold text-warning-emphasis"><i class="bi bi-tools"></i> Maintenance</h6>
                                        <p class="text-muted small">Remove duplicate pages and fix inconsistencies.</p>
                                        <a href="cleanup_duplicates.php?site_id=<?= $id ?>" class="btn btn-outline-warning text-dark btn-sm" onclick="return confirm('Run cleanup?');">
                                            Fix Duplicates
                                        </a>
                                    </div>
                                </div>

                                <div class="card border-danger">
                                    <div class="card-body">
                                        <h6 class="fw-bold text-danger"><i class="bi bi-trash"></i> Delete Site</h6>
                                        <p class="text-muted small">Permanently delete this site, all pages, and scan history.</p>
                                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                            Delete Site...
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                        </div>
                        
                        <div class="border-top mt-4 pt-3 d-flex justify-content-end align-items-center gap-2">
                             <?php if (!$id): ?>
                                <div class="form-check form-switch me-3">
                                    <input class="form-check-input" type="checkbox" name="initial_scan" id="initial_scan" value="1" checked>
                                    <label class="form-check-label" for="initial_scan">Run Initial Scan Successfully</label>
                                </div>
                             <?php endif; ?>
                            <a href="index.php" class="btn btn-light">Cancel</a>
                            <button type="submit" name="action" value="<?= $id ? 'update' : 'create' ?>" class="btn btn-success px-4"><?= $id ? 'Save Changes' : 'Create Site' ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <?php if ($id): ?>
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-danger"><strong>Warning:</strong> This will permanently delete the site <strong><?= htmlspecialchars($site['name']) ?></strong> and all its pages, issues, and scan history.</p>
                    <p>Are you sure you want to proceed?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <form method="post" action="edit_site.php?id=<?= $id ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="btn btn-danger">Yes, Delete Everything</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

<script>
    // Cookie Detection
    const btnDetect = document.getElementById('btnDetectCookie');
    if (btnDetect) {
        btnDetect.addEventListener('click', function() {
            const btn = this;
            const input = document.getElementById('cookie_selector_input');
            const status = document.getElementById('detectStatus');
            const urlInput = document.getElementById('base_url');
            let url = urlInput ? urlInput.value.trim() : '';

            if (!url) {
                alert('Please enter a Base URL or Sitemap URL first.');
                return;
            }

            // Strip sitemap.xml or other XML files
            // Simple heuristic: if it ends in .xml, strip the filename
            if (url.toLowerCase().endsWith('.xml')) {
                const lastSlash = url.lastIndexOf('/');
                if (lastSlash > 8) { 
                    url = url.substring(0, lastSlash + 1);
                }
            }

            // Reset
            status.innerHTML = '<span class="text-muted"><i class="spinner-border spinner-border-sm"></i> Detecting... this may take 10-20 seconds.</span>';
            btn.disabled = true;

            fetch('api/detect_cookies.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ url: url })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    status.innerHTML = `<span class="text-success"><i class="bi bi-check-circle"></i> Detected: <strong>${data.platform}</strong></span>`;
                    if (data.selector) {
                        input.value = data.selector;
                        // Flash effect
                        input.classList.add('bg-success', 'text-white');
                        setTimeout(() => input.classList.remove('bg-success', 'text-white'), 1000);
                    }
                } else {
                    // Show specific error if available
                    const errorMsg = data.error || data.message || 'No platform detected.';
                    status.innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> ${errorMsg}</span>`;
                }
            })
            .catch(err => {
                console.error(err);
                status.innerHTML = `<span class="text-danger"><i class="bi bi-x-circle"></i> Connection Error: ${err.message}</span>`;
            })
            .finally(() => {
                btn.disabled = false;
            });
        });
    }
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
