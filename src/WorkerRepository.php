<?php
/**
 * @file WorkerRepository.php
 * @description Manages worker processes, job queues, and system performance monitoring.
 * 
 * @package Site Audit\Repositories
 * @author  Site Audit
 */

namespace App;

use PDO;

/**
 * Worker and Queue Management Repository
 */
class WorkerRepository {
    /** @var \PDO The database connection. */
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Get statistics for the current scan queue.
     * 
     * @return array
     */
    public function getQueueStats(): array {
        $stmt = $this->pdo->query("SELECT status, COUNT(*) as count FROM pages GROUP BY status");
        $stats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        return [
            'queued' => $stats['queued'] ?? 0,
            'processing' => $stats['processing'] ?? 0,
            'new' => $stats['new'] ?? 0
        ];
    }

    /**
     * Get statistics for the export queue.
     * 
     * @return array
     */
    public function getExportQueueStats(): array {
        $stmt = $this->pdo->query("SELECT status, COUNT(*) as count FROM export_jobs GROUP BY status");
        $stats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        return [
            'queued' => $stats['queued'] ?? 0,
            'processing' => $stats['processing'] ?? 0
        ];
    }

    /**
     * Get currently processing jobs.
     * 
     * @return array
     */
    public function getActiveJobs(): array {
        $stmt = $this->pdo->query("
            SELECT p.id, p.url, p.worker_id, s.name as site_name, s.id as site_id,
                   CASE 
                        WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                        ELSE p.url 
                   END as display_url
            FROM pages p 
            JOIN sites s ON p.site_id = s.id 
            LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
            WHERE p.status = 'processing' 
            ORDER BY p.last_checked DESC
        ");
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($jobs as &$job) {
            $job['link_url'] = "/site/{$job['site_id']}/pages/{$job['id']}/index.php";
        }
        
        return $jobs;
    }

    public function getWorkerLastRun() {
        $stmt = $this->pdo->query("SELECT value FROM settings WHERE `key` = 'worker_last_run'");
        return $stmt->fetchColumn();
    }

    /**
     * Get jobs waiting in the queue.
     * 
     * @param int $limit
     * @param int $offset
     * @return array
     */
    public function getQueuedJobs(int $limit = 50, int $offset = 0): array {
        $stmt = $this->pdo->prepare("
            SELECT p.id, p.url, p.priority, s.name as site_name, s.id as site_id,
                   CASE 
                        WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                        ELSE p.url 
                   END as display_url
            FROM pages p 
            JOIN sites s ON p.site_id = s.id 
            LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
            WHERE p.status IN ('queued', 'new')
            ORDER BY p.priority DESC, p.last_checked ASC, p.id ASC 
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($jobs as &$job) {
            $job['link_url'] = "/site/{$job['site_id']}/pages/{$job['id']}/index.php";
        }

        return $jobs;
    }

    public function getRecentJobs(int $limit = 10): array {
        $stmt = $this->pdo->prepare("
            SELECT sh.id, sh.status_code, sh.success, sh.duration_ms, sh.created_at, sh.message, p.id as page_id, p.url, s.name as site_name, s.id as site_id,
                   CASE 
                        WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                        ELSE p.url 
                   END as display_url
            FROM scan_history sh 
            JOIN pages p ON sh.page_id = p.id 
            JOIN sites s ON p.site_id = s.id 
            LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
            ORDER BY sh.created_at DESC 
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($jobs as &$job) {
            $job['link_url'] = "/monitor/job/{$job['id']}/index.php";
        }

        return $jobs;
    }

    public function getCrawlerStatus(): array {
        $crawlerRunning = false;
        
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            // Windows detection logic (simplified as per original)
            $crawlerRunning = false; 
        } else {
            // Linux/Unix
            $output = [];
            exec("pgrep -f run_crawler.js", $output);
            $crawlerRunning = !empty($output);
        }

        $logFile = __DIR__ . '/../logs/discovery_crawler.log';
        $lastActive = file_exists($logFile) ? filemtime($logFile) : 0;

        return [
            'running' => $crawlerRunning,
            'last_active' => $lastActive,
            'log_file_exists' => file_exists($logFile)
        ];
    }

    /**
     * Get system-level performance stats (RAM, CPU Load, Browser Processes).
     * 
     * @return array
     */
    public function getSystemStats(): array {
        $stats = [
            'memory' => 'N/A',
            'load' => 'N/A',
            'node_procs' => 0,
            'chrome_procs' => 0,
            'os' => PHP_OS
        ];

        if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            // Linux/Unix Stats
            $load = sys_getloadavg();
            if ($load) {
                $stats['load'] = implode(', ', array_map(fn($n) => round($n, 2), $load));
            }

            $free = shell_exec('free -m');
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

            // Narrow Node count to actual worker script to avoid counting transient wrappers
            $stats['node_procs'] = (int)shell_exec('pgrep -f "node .*worker/index.js" | wc -l') ?: 0;
            
            $totalChrome = (int)shell_exec('pgrep -f chrome | wc -l') ?: 0;
            
            // Sub-processes have --type=...
            $childChrome = (int)shell_exec('pgrep -f "chrome .*--type=" | wc -l') ?: 0;
            // Crashpad and other auxiliary processes
            $auxChrome = (int)shell_exec('pgrep -f "chrome_crashpad_handler|--type=zygote|--type=gpu-process" | wc -l') ?: 0;
            
            // Main processes: chrome processes WITHOUT --type= (Using ps to reliably inspect full args)
            $stats['chrome_main'] = (int)shell_exec('ps -eo args | grep chrome | grep -v "\-\-type=" | grep -v "grep" | grep -v "crashpad" | wc -l') ?: 0;
            $stats['chrome_child'] = $childChrome;
            $stats['chrome_aux'] = $auxChrome;
            
            // Orphans: Chrome processes whose parent is PID 1 (init/systemd)
            // This detects leaked browsers after a worker crash.
            // Exclude crashpad_handler as it naturally has PPID 1.
            $stats['chrome_orphans'] = (int)shell_exec('ps -eo ppid,args | grep -E "^\\s*1\\s+.*chrome" | grep -v "crashpad" | grep -v grep | wc -l') ?: 0;
        } else {
            // Windows Fallbacks
            $stats['memory'] = round(memory_get_usage(true) / 1024 / 1024, 1) . "MB (PHP)";
            $stats['node_procs'] = (int)shell_exec('tasklist /FI "IMAGENAME eq node.exe" /NH | find /c /v ""') ?: 0;
            $stats['chrome_procs'] = (int)shell_exec('tasklist /FI "IMAGENAME eq chrome.exe" /NH | find /c /v ""') ?: 0;
        }

        return $stats;
    }

    public function getPaginatedJobs(int $limit, int $offset, string $sortField = 'created_at', string $sortDir = 'DESC', array $filters = []): array {
        $validSortFields = ['site_name', 'url', 'status_code', 'success', 'duration_ms', 'created_at', 'message'];
        $sortField = in_array($sortField, $validSortFields) ? $sortField : 'created_at';
        $sortDir = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';

        $whereClauses = [];
        $params = [];

        if (isset($filters['success']) && $filters['success'] !== '') {
            $whereClauses[] = "sh.success = :success";
            $params[':success'] = (int)$filters['success'];
        }
        if (!empty($filters['site_ids'])) {
            $siteIds = is_array($filters['site_ids']) ? $filters['site_ids'] : explode(',', (string)$filters['site_ids']);
            $siteIds = array_values(array_filter(array_map('intval', $siteIds), fn($id) => $id > 0));
            if (!empty($siteIds)) {
                $placeholders = [];
                foreach ($siteIds as $idx => $sId) {
                    $ph = ":site_id_" . $idx;
                    $placeholders[] = $ph;
                    $params[$ph] = $sId;
                }
                $whereClauses[] = "s.id IN (" . implode(',', $placeholders) . ")";
            }
        } elseif (isset($filters['site_id']) && $filters['site_id'] !== '') {
            $whereClauses[] = "s.id = :site_id";
            $params[':site_id'] = (int)$filters['site_id'];
        }

        $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(' AND ', $whereClauses) : "";

        // Get total count for pagination
        $countSql = "
            SELECT COUNT(*) 
            FROM scan_history sh 
            JOIN pages p ON sh.page_id = p.id 
            JOIN sites s ON p.site_id = s.id 
            $whereSql
        ";
        $stmtCount = $this->pdo->prepare($countSql);
        foreach ($params as $key => $val) {
            $stmtCount->bindValue($key, $val);
        }
        $stmtCount->execute();
        $totalItems = $stmtCount->fetchColumn();

        // Get actual data
        $orderPrefix = in_array($sortField, ['site_name', 'url']) ? ($sortField === 'site_name' ? 's.' : 'p.') : 'sh.';
        $sql = "
            SELECT sh.id, sh.status_code, sh.success, sh.duration_ms, sh.created_at, sh.message, p.id as page_id, p.url, s.name as site_name, s.id as site_id,
                   CASE 
                        WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                        ELSE p.url 
                   END as display_url
            FROM scan_history sh 
            JOIN pages p ON sh.page_id = p.id 
            JOIN sites s ON p.site_id = s.id 
            LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS SIGNED) = uj.id
            $whereSql
            ORDER BY {$orderPrefix}{$sortField} {$sortDir} 
            LIMIT :limit OFFSET :offset
        ";
        
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($jobs as &$job) {
            $job['link_url'] = "/monitor/job/{$job['id']}/index.php";
            $job['duration'] = ($job['duration_ms'] / 1000) . 's';
        }

        return [
            'data' => $jobs,
            'total' => $totalItems
        ];
    }

    public function deleteJobs(array $ids): int {
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("DELETE FROM scan_history WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public function pruneJobsBefore(string $date): int {
        $stmt = $this->pdo->prepare("DELETE FROM scan_history WHERE created_at < :date");
        $stmt->execute([':date' => $date]);
        return $stmt->rowCount();
    }

    /**
     * Get list of workers that have sent a heartbeat recently.
     * 
     * @return array
     */
    public function getActiveWorkers(?string $role = null): array {
        $isMysql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $hbExpr = $isMysql ? "DATE_SUB(NOW(), INTERVAL 30 SECOND)" : "datetime('now', '-30 seconds')";
        
        if ($role) {
            $stmt = $this->pdo->prepare("SELECT * FROM workers WHERE role = :role AND last_heartbeat > $hbExpr ORDER BY last_heartbeat DESC");
            $stmt->execute([':role' => $role]);
        } else {
            $stmt = $this->pdo->prepare("SELECT * FROM workers WHERE last_heartbeat > $hbExpr ORDER BY last_heartbeat DESC");
            $stmt->execute();
        }
        $workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            foreach ($workers as &$w) {
                $pid = $w['pid'];
                $w['chrome_main'] = 0;
                $w['chrome_child'] = 0;

                if ($pid) {
                    // Find direct children of the node process (usually one chrome main)
                    $subPids = explode("\n", trim(shell_exec("pgrep -P $pid") ?? ''));
                    foreach ($subPids as $sPid) {
                        if (!$sPid) continue;
                        $cmd = shell_exec("ps -p $sPid -o args= 2>/dev/null");
                        if ($cmd && strpos($cmd, 'chrome') !== false) {
                            $w['chrome_main']++;
                            // Count all descendants that are chrome sub-processes
                            $w['chrome_child'] += (int)shell_exec("pgrep -f \"--type=\" --parent $sPid | wc -l") ?: 0;
                        }
                    }
                }
            }
        }
        
        return $workers;
    }

    public function getPerformanceStats(int $days = 7): array {
        $isMysql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $daysExpr = $isMysql ? "DATE_SUB(NOW(), INTERVAL $days DAY)" : "datetime('now', '-$days days')";
        
        $sql = "
            SELECT 
                hour_time,
                job_count,
                avg_duration_ms,
                error_count,
                (job_count / 60.0) as jobs_per_min
            FROM worker_performance_stats
            WHERE hour_time >= $daysExpr
            ORDER BY hour_time ASC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all pending or actively processing export jobs.
     */
    public function getPendingExportJobs(): array {
        $stmt = $this->pdo->query("
            SELECT ej.*, s.name as site_name
            FROM export_jobs ej
            JOIN sites s ON ej.site_id = s.id
            WHERE ej.status IN ('queued', 'processing')
            ORDER BY ej.created_at DESC
        ");
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($jobs as &$job) {
            if (isset($job['engines'])) $job['engines'] = json_decode($job['engines'], true);
        }
        return $jobs;
    }

    /**
     * Get recent export history.
     */
    public function getExportHistory(int $limit = 50): array {
        $stmt = $this->pdo->prepare("
            SELECT ej.*, s.name as site_name, s.base_url as site_url
            FROM export_jobs ej
            JOIN sites s ON ej.site_id = s.id
            WHERE ej.status IN ('completed', 'error')
            ORDER BY ej.completed_at DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($jobs as &$job) {
            if (isset($job['engines'])) $job['engines'] = json_decode($job['engines'], true);
        }
        return $jobs;
    }

    /**
     * Calculate success rate for the last N export jobs.
     */
    public function getExportSuccessRate(int $limit = 50): int {
        $stmt = $this->pdo->prepare("
            SELECT status FROM export_jobs 
            WHERE status IN ('completed', 'error') 
            ORDER BY completed_at DESC 
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($results)) return 100;
        
        $successes = count(array_filter($results, fn($s) => $s === 'completed'));
        return (int)round(($successes / count($results)) * 100);
    }
    public function clearWorkersForRole(string $role): void {
        $stmt = $this->pdo->prepare("DELETE FROM workers WHERE role = :role");
        $stmt->execute([':role' => $role]);
    }

    public function resetStuckJobs(string $role): void {
        if ($role === 'exporter') {
            $this->pdo->exec("UPDATE export_jobs SET status = 'queued' WHERE status = 'processing'");
        } else {
            $this->pdo->exec("UPDATE pages SET status = 'queued' WHERE status = 'processing'");
        }
    }

    public function getAllWorkersRaw(): array {
        $stmt = $this->pdo->query("SELECT id, pid, last_heartbeat, role FROM workers");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getLastHeartbeat(): ?string {
        $stmt = $this->pdo->query("SELECT MAX(last_heartbeat) FROM workers");
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : null;
    }

    public function getLastHeartbeatForRole(string $role): ?string {
        $stmt = $this->pdo->prepare("SELECT MAX(last_heartbeat) FROM workers WHERE role = ?");
        $stmt->execute([$role]);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : null;
    }
}
