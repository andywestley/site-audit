<?php
/**
 * @file InstanceProcessService.php
 * @description Manages process monitoring, memory accounting, and lifecycle controls scoped to the current application instance.
 * 
 * @package Site Audit\Services
 * @author  Site Audit
 */

namespace App;

use PDO;

class InstanceProcessService {
    /** @var \PDO */
    private $pdo;
    
    /** @var string Absolute root directory of this application instance */
    private $projectRoot;

    public function __construct(PDO $pdo, ?string $projectRoot = null) {
        $this->pdo = $pdo;
        $this->projectRoot = $projectRoot ? realpath($projectRoot) : realpath(dirname(__DIR__));
    }

    public function getProjectRoot(): string {
        return $this->projectRoot;
    }

    /**
     * Check if a specific process ID is actively running on the operating system.
     */
    public function isPidRunning(int $pid): bool {
        if ($pid <= 0) return false;
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $output = shell_exec("tasklist /FI \"PID eq $pid\" /NH 2>&1");
            return $output && strpos($output, (string)$pid) !== false;
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }
        $out = shell_exec("ps -p $pid -o pid= 2>/dev/null");
        return !empty(trim($out ?? ''));
    }

    private static $schemaChecked = false;

    /**
     * Self-healing schema migration to ensure worker tracking columns exist.
     */
    public function ensureWorkerSchema(): void {
        if (self::$schemaChecked) return;
        self::$schemaChecked = true;
        try {
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $cols = $this->pdo->query("PRAGMA table_info(workers)")->fetchAll(PDO::FETCH_COLUMN, 1);
                if (!in_array('jobs_processed', $cols)) {
                    $this->pdo->exec("ALTER TABLE workers ADD COLUMN jobs_processed INTEGER DEFAULT 0");
                }
                if (!in_array('batch_limit', $cols)) {
                    $this->pdo->exec("ALTER TABLE workers ADD COLUMN batch_limit INTEGER DEFAULT 0");
                }
            } else if ($driver === 'mysql') {
                $stmt = $this->pdo->query("SHOW COLUMNS FROM workers LIKE 'jobs_processed'");
                if (!$stmt || $stmt->rowCount() === 0) {
                    $this->pdo->exec("ALTER TABLE workers ADD COLUMN jobs_processed INT DEFAULT 0");
                }
                $stmt = $this->pdo->query("SHOW COLUMNS FROM workers LIKE 'batch_limit'");
                if (!$stmt || $stmt->rowCount() === 0) {
                    $this->pdo->exec("ALTER TABLE workers ADD COLUMN batch_limit INT DEFAULT 0");
                }
            }
        } catch (\Throwable $e) {
            // Silently ignore if table does not exist yet or permissions are restricted
        }
    }

    /**
     * Get active workers for this specific application instance.
     */
    public function getInstanceWorkers(?string $role = null): array {
        $this->ensureWorkerSchema();

        $defaultBatchLimit = 10;
        try {
            $stmtLimit = $this->pdo->query("SELECT value FROM settings WHERE `key` = 'worker_limit'");
            if ($stmtLimit) {
                $val = (int)$stmtLimit->fetchColumn();
                if ($val > 0) $defaultBatchLimit = $val;
            }
        } catch (\Throwable $e) {}

        $isMysql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $hbExpr = $isMysql ? "DATE_SUB(NOW(), INTERVAL 35 SECOND)" : "datetime('now', '-35 seconds')";
        
        if ($role) {
            $stmt = $this->pdo->prepare("SELECT * FROM workers WHERE role = :role AND last_heartbeat > $hbExpr ORDER BY last_heartbeat DESC");
            $stmt->execute([':role' => $role]);
        } else {
            $stmt = $this->pdo->prepare("SELECT * FROM workers WHERE last_heartbeat > $hbExpr ORDER BY last_heartbeat DESC");
            $stmt->execute();
        }
        $workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $isLinux = (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN');

        foreach ($workers as &$w) {
            $pid = (int)($w['pid'] ?? 0);
            $w['is_running'] = $this->isPidRunning($pid);
            $w['chrome_main'] = 0;
            $w['chrome_child'] = 0;
            $w['memory_mb'] = 0;
            $w['jobs_processed'] = (int)($w['jobs_processed'] ?? 0);
            $w['batch_limit'] = (int)($w['batch_limit'] ?? 0);
            if ($w['batch_limit'] <= 0 && $defaultBatchLimit > 0) {
                $w['batch_limit'] = $defaultBatchLimit;
            }
            $w['batch_progress_percent'] = ($w['batch_limit'] > 0) 
                ? min(100, (int)round(($w['jobs_processed'] / $w['batch_limit']) * 100)) 
                : 0;

            if ($pid > 0 && $w['is_running']) {
                if ($isLinux) {
                    // Inspect RAM (RSS) in KiB and convert to MB
                    $rss = (int)shell_exec("ps -p $pid -o rss= 2>/dev/null");
                    if ($rss > 0) {
                        $w['memory_mb'] = round($rss / 1024, 1);
                    }

                    // Discover child Chrome instances spawned by this specific worker
                    $subPidsRaw = shell_exec("pgrep -P $pid 2>/dev/null");
                    if ($subPidsRaw) {
                        $subPids = array_filter(array_map('trim', explode("\n", trim($subPidsRaw))));
                        foreach ($subPids as $sPidStr) {
                            $sPid = (int)$sPidStr;
                            if (!$sPid) continue;
                            $w['child_pids'][] = $sPid;
                            
                            $cmd = shell_exec("ps -p $sPid -o args= 2>/dev/null");
                            if ($cmd && strpos($cmd, 'chrome') !== false) {
                                $w['chrome_main']++;
                                $cCount = (int)shell_exec("pgrep -f \"--type=\" --parent $sPid 2>/dev/null | wc -l") ?: 0;
                                $w['chrome_child'] += $cCount;
                            }
                        }
                    }
                }
            }
        }

        return $workers;
    }

    /**
     * Get resource and operational statistics specific to this instance.
     */
    public function getInstanceStats(): array {
        $activeWorkers = $this->getInstanceWorkers('scanner');
        $activeExporters = $this->getInstanceWorkers('exporter');
        $allWorkers = array_merge($activeWorkers, $activeExporters);

        $totalWorkerRamMb = 0;
        $totalChromeProcs = 0;

        foreach ($allWorkers as $w) {
            if (!empty($w['is_running'])) {
                $totalWorkerRamMb += (float)($w['memory_mb'] ?? 0);
                $totalChromeProcs += (int)($w['chrome_main'] ?? 0) + (int)($w['chrome_child'] ?? 0);
            }
        }

        // Database size
        $dbPath = $this->projectRoot . '/db/database.sqlite';
        $dbSizeBytes = file_exists($dbPath) ? (int)filesize($dbPath) : 0;
        $dbSizeFormatted = $dbSizeBytes >= 1048576 
            ? round($dbSizeBytes / 1048576, 2) . ' MB' 
            : round($dbSizeBytes / 1024, 1) . ' KB';

        // Worker last run
        $stmtLastRun = $this->pdo->query("SELECT value FROM settings WHERE `key` = 'worker_last_run'");
        $lastRun = $stmtLastRun ? (int)$stmtLastRun->fetchColumn() : 0;

        // Cron detection: check observed cron_last_seen and cron_interval_minutes
        $stmtCronSeen = $this->pdo->query("SELECT value FROM settings WHERE `key` = 'cron_last_seen'");
        $cronLastSeen = $stmtCronSeen ? (int)$stmtCronSeen->fetchColumn() : 0;

        $stmtInterval = $this->pdo->query("SELECT value FROM settings WHERE `key` = 'cron_interval_minutes'");
        $cronIntervalMinutes = $stmtInterval ? (int)$stmtInterval->fetchColumn() : 0;
        if ($cronIntervalMinutes < 0) $cronIntervalMinutes = 0;

        $now = time();
        $isCronActive = false;
        $secondsToNextCron = null;

        // Cron is considered active only if a true cron pulse was observed recently (within 2 hours)
        if ($cronLastSeen > 0 && ($now - $cronLastSeen) < 7200) {
            $isCronActive = true;
            if ($cronIntervalMinutes > 0) {
                $cronIntervalSeconds = $cronIntervalMinutes * 60;
                $secondsSinceLastCron = $now - $cronLastSeen;
                if ($secondsSinceLastCron < $cronIntervalSeconds) {
                    $secondsToNextCron = $cronIntervalSeconds - $secondsSinceLastCron;
                } else {
                    $secondsToNextCron = 0; // Due right now
                }
            }
        }

        return [
            'project_root' => $this->projectRoot,
            'db_size' => $dbSizeFormatted,
            'db_size_bytes' => $dbSizeBytes,
            'active_worker_count' => count(array_filter($activeWorkers, fn($w) => !empty($w['is_running']))),
            'active_exporter_count' => count(array_filter($activeExporters, fn($w) => !empty($w['is_running']))),
            'total_worker_ram_mb' => round($totalWorkerRamMb, 1),
            'total_chrome_procs' => $totalChromeProcs,
            'worker_last_run' => $lastRun,
            'is_cron_active' => $isCronActive,
            'cron_last_seen' => $cronLastSeen,
            'cron_interval_minutes' => $cronIntervalMinutes,
            'seconds_to_next_cron' => $secondsToNextCron,
            'php_version' => PHP_VERSION,
            'opcache_active' => function_exists('opcache_get_status') && !empty(@opcache_get_status(false)['opcache_enabled'])
        ];
    }

    /**
     * Get overall host machine / VPS performance metrics.
     */
    public function getHostSystemStats(): array {
        $stats = [
            'os' => PHP_OS,
            'load' => 'N/A',
            'memory' => 'N/A',
            'host_node_procs' => 0,
            'host_chrome_procs' => 0,
            'host_chrome_orphans' => 0
        ];

        if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            // Linux / VPS Load
            $load = sys_getloadavg();
            if ($load) {
                $stats['load'] = implode(', ', array_map(fn($n) => round($n, 2), $load));
            }

            // Server Memory
            $free = shell_exec('free -m 2>/dev/null');
            if ($free) {
                $lines = explode("\n", trim($free));
                if (isset($lines[1])) {
                    $parts = preg_split('/\s+/', $lines[1]);
                    if (isset($parts[1]) && isset($parts[2])) {
                        $total = round($parts[1] / 1024, 1);
                        $used = round($parts[2] / 1024, 1);
                        $stats['memory'] = "{$used}GB / {$total}GB";
                    }
                }
            }

            // Total Node processes on entire server
            $stats['host_node_procs'] = (int)shell_exec('pgrep -f node 2>/dev/null | wc -l') ?: 0;
            // Total Chrome processes on entire server
            $stats['host_chrome_procs'] = (int)shell_exec('pgrep -f chrome 2>/dev/null | wc -l') ?: 0;
            // Orphaned Chrome processes across server (PPID = 1)
            $stats['host_chrome_orphans'] = (int)shell_exec('ps -eo ppid,args 2>/dev/null | grep -E "^\\s*1\\s+.*chrome" | grep -v "crashpad" | grep -v grep | wc -l') ?: 0;
        } else {
            // Windows
            $stats['memory'] = round(memory_get_usage(true) / 1024 / 1024, 1) . "MB (PHP)";
            $stats['host_node_procs'] = (int)shell_exec('tasklist /FI "IMAGENAME eq node.exe" /NH 2>&1 | find /c /v ""') ?: 0;
            $stats['host_chrome_procs'] = (int)shell_exec('tasklist /FI "IMAGENAME eq chrome.exe" /NH 2>&1 | find /c /v ""') ?: 0;
        }

        return $stats;
    }

    /**
     * Terminate ONLY workers belonging to this application instance.
     */
    public function killInstanceWorkers(string $role = 'scanner'): array {
        $stmt = $this->pdo->prepare("SELECT id, pid FROM workers WHERE role = :role");
        $stmt->execute([':role' => $role]);
        $workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $terminatedPids = [];
        $isLinux = (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN');

        foreach ($workers as $w) {
            $pid = (int)($w['pid'] ?? 0);
            if ($pid <= 0) continue;

            if ($this->isPidRunning($pid)) {
                if ($isLinux) {
                    // Kill child processes (Chrome) first
                    $subPidsRaw = shell_exec("pgrep -P $pid 2>/dev/null");
                    if ($subPidsRaw) {
                        $subPids = array_filter(array_map('trim', explode("\n", trim($subPidsRaw))));
                        foreach ($subPids as $sPid) {
                            if ($sPid) @shell_exec("kill -9 $sPid 2>/dev/null");
                        }
                    }
                    @shell_exec("kill -9 $pid 2>/dev/null");
                } else {
                    @shell_exec("taskkill /F /PID $pid /T 2>&1");
                }
                $terminatedPids[] = $pid;
            }
        }

        // Clean database records
        $stmtDel = $this->pdo->prepare("DELETE FROM workers WHERE role = :role");
        $stmtDel->execute([':role' => $role]);

        // Reset stuck jobs
        if ($role === 'exporter') {
            $this->pdo->exec("UPDATE export_jobs SET status = 'queued' WHERE status = 'processing'");
        } else {
            $this->pdo->exec("UPDATE pages SET status = 'queued' WHERE status = 'processing'");
        }

        return [
            'role' => $role,
            'terminated_pids' => $terminatedPids,
            'count' => count($terminatedPids)
        ];
    }

    /**
     * Prune ONLY Chrome instances attached to this application instance's workers.
     */
    public function pruneInstanceChrome(): array {
        $stmt = $this->pdo->query("SELECT pid FROM workers");
        $workerPids = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];

        $prunedCount = 0;
        $isLinux = (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN');

        if ($isLinux) {
            foreach ($workerPids as $pid) {
                $pid = (int)$pid;
                if ($pid <= 0) continue;

                $subPidsRaw = shell_exec("pgrep -P $pid 2>/dev/null");
                if ($subPidsRaw) {
                    $subPids = array_filter(array_map('trim', explode("\n", trim($subPidsRaw))));
                    foreach ($subPids as $sPid) {
                        $sPid = (int)$sPid;
                        if (!$sPid) continue;
                        $cmd = shell_exec("ps -p $sPid -o args= 2>/dev/null");
                        if ($cmd && strpos($cmd, 'chrome') !== false) {
                            @shell_exec("kill -9 $sPid 2>/dev/null");
                            $prunedCount++;
                        }
                    }
                }
            }
        }

        return [
            'pruned_chrome_count' => $prunedCount
        ];
    }
}
