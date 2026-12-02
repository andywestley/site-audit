<?php
// public/admin/tabs/maintenance.php
?>
<div class="tab-pane fade" id="maintenance" role="tabpanel">
    
    <!-- DIAGNOSTICS -->
    <div class="card card-body bg-light mb-4 border shadow-sm">
        <h6 class="card-title text-primary"><i class="bi bi-activity me-2"></i>System Diagnostics</h6>
        
        <div class="row" style="font-size: 0.9em;">
            <div class="col-md-7">
                <strong>Database Path:</strong><br>
                <code class="text-dark bg-white border px-1"><?= htmlspecialchars($dbPathReal) ?></code>
            </div>
            <div class="col-md-5">
                <strong>Page Status Breakdown:</strong>
                <ul class="list-unstyled mb-0 mt-1">
                    <?php if(empty($pageStats)): ?>
                        <li class="text-muted fst-italic">No pages found.</li>
                    <?php else: ?>
                        <?php foreach($pageStats as $st => $cnt): ?>
                            <li>
                                <span class="badge bg-secondary" style="width: 80px;"><?= htmlspecialchars($st) ?></span>
                                <span class="fw-bold ms-2"><?= $cnt ?></span>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
        <?php if(!empty($queueSample)): ?>
            <div class="mt-2 pt-2 border-top small">
                <strong>Next in Queue:</strong>
                <?php foreach($queueSample as $qs) echo "<span class='d-block text-truncate text-muted'>- " . htmlspecialchars($qs['url']) . "</span>"; ?>
            </div>
        <?php endif; ?>
    </div>

    <h5>Database Tools</h5>
    <div class="d-grid gap-2 d-md-flex mb-4">
        <a href="/admin_logs.php" class="btn btn-outline-dark"><i class="bi bi-journal-text me-2"></i> View Logs</a>
        <a href="/verify_db.php" class="btn btn-outline-info"><i class="bi bi-shield-check me-2"></i> Verify DB Schema</a>
        <a href="/admin/tidy_remediation.php" class="btn btn-outline-success"><i class="bi bi-shield-check me-2"></i> Review Remediation Rules</a>
        <form method="post" style="display:inline;" onsubmit="return confirm('Remove all orphaned issues (Ghost Data)?');">
            <input type="hidden" name="action" value="prune_orphans">
            <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-2"></i> Prune Ghost Data</button>
        </form>
        <form method="post" style="display:inline;">
            <input type="hidden" name="action" value="normalize_tags">
            <button type="submit" class="btn btn-outline-primary mb-2"><i class="bi bi-tag-fill me-2"></i> Normalize Score Tags</button>
        </form>
        <form method="post" style="display:inline;">
            <input type="hidden" name="action" value="fix_brand_values">
            <button type="submit" class="btn btn-outline-warning mb-2"><i class="bi bi-magic me-2"></i> Fix Legacy Brand Value IDs</button>
        </form>
        <a href="/migrate.php" class="btn btn-warning mb-2 fw-bold"><i class="bi bi-cloud-arrow-down-fill me-2"></i> Manage DB Migrations</a>
    </div>

    <hr>
    
    <h5>Worker Health</h5>
    <p class="text-muted small">Use this to repair the worker if it fails to start due to dependency errors.</p>
    
    <?php if (isset($repairOutput) && $repairOutput): ?>
        <div class="alert alert-secondary font-monospace" style="max-height: 300px; overflow: auto; white-space: pre-wrap; font-size: 0.8em; background: #222; color: #eee;">
<strong>$ npm install (Clean)</strong>
<?= htmlspecialchars($repairOutput) ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($debugOutput) && $debugOutput): ?>
        <div class="alert alert-dark font-monospace" style="max-height: 300px; overflow: auto; white-space: pre-wrap; font-size: 0.8em; background: #111; color: #0f0;">
<?= htmlspecialchars($debugOutput) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($migrationOutput) && $migrationOutput): ?>
        <div class="alert alert-primary font-monospace" style="max-height: 300px; overflow: auto; white-space: pre-wrap; font-size: 0.8em;">
<strong>Migration Output:</strong>
<?= htmlspecialchars($migrationOutput) ?>
        </div>
    <?php endif; ?>

    <div class="d-flex gap-2">
        <form method="post" onsubmit="return confirm('This will reinstall Node dependencies. Continue?');" style="display:inline;">
            <input type="hidden" name="action" value="repair_worker">
            <button type="submit" class="btn btn-warning"><i class="bi bi-tools me-2"></i> Re-Install Node Dependencies</button>
        </form>
        
        <form method="post" style="display:inline;">
            <input type="hidden" name="action" value="test_worker">
            <button type="submit" class="btn btn-info"><i class="bi bi-bug me-2"></i> Test Worker Configuration</button>
        </form>
    </div>
    
    <hr>
    <h5>Process Management</h5>
    <p class="text-muted small">Manage server processes. Use cautiously.</p>
    
    <?php
        // Process list logic moved to a helper or kept here for simplicity if it depends on PHP_OS
        $procList = "";
        $hasNodeProcesses = false;
        $sysMem = "";

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $nodeOut = shell_exec('tasklist /FI "IMAGENAME eq node.exe"');
            $procList .= $nodeOut;
            $hasNodeProcesses = (strpos($nodeOut, 'No tasks are running') === false);
            $procList .= "\n" . shell_exec('tasklist /FI "IMAGENAME eq chrome.exe" /NH | find /c /v ""') . " Chrome processes active";
        } else {
            $nodeOut = shell_exec('pgrep -a -f node') ?? '';
            if (!trim($nodeOut)) {
                $psOut = shell_exec('ps aux | grep node | grep -v grep') ?? '';
                if (trim($psOut)) $nodeOut = $psOut;
            }

            if (trim($nodeOut)) {
                $procList .= "Node Processes:\n" . $nodeOut;
                $hasNodeProcesses = true;
            } else {
                $procList .= "Node Processes: None (Clean)\n";
            }
            $procList .= "\nChrome Process Count: " . shell_exec('pgrep -c chrome');
            $freeOut = shell_exec('free -m');
            $sysMem = "\n\nSystem Memory (MB):\n" . $freeOut;

            if (preg_match('/Mem:\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)/', $freeOut, $matches)) {
                $total = $matches[1]; $used = $matches[2]; $buffCache = $matches[5]; $available = $matches[6];
                $sysMem .= "\n--- Memory Breakdown ---\nTotal RAM: {$total} MB\nActive (Used): {$used} MB\nCache: {$buffCache} MB\nAvailable: {$available} MB\n";
            }
            $sysMem .= "\nTop 10 Memory Consumers:\n" . shell_exec('ps -eo pid,ppid,cmd,%mem,%cpu --sort=-%mem | head -n 11');
        }
    ?>
    
    <div class="alert alert-light border font-monospace" style="max-height: 200px; overflow: auto; white-space: pre-wrap; font-size: 0.8em;">
<?= htmlspecialchars($procList . $sysMem) ?>
    </div>

    <?php if (isset($killOutput) && $killOutput): ?>
        <div class="alert alert-warning font-monospace" style="white-space: pre-wrap; font-size: 0.8em;">
<strong>Kill Output:</strong>
<?= htmlspecialchars($killOutput) ?>
        </div>
    <?php endif; ?>

    <form method="post" onsubmit="return confirm('WARNING: This will stops ALL Node.js processes. Continue?');">
        <input type="hidden" name="action" value="kill_node">
        <button type="submit" class="btn btn-danger" <?= $hasNodeProcesses ? '' : 'disabled' ?>>
            <i class="bi bi-power me-2"></i> Kill All Node Processes (Emergency Stop)
        </button>
        <?php if (!$hasNodeProcesses): ?>
            <div class="text-muted small mt-1"><i class="bi bi-check-circle"></i> No Node processes active. System is clean.</div>
        <?php endif; ?>
    </form>
</div>
