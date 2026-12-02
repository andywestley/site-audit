<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\InstanceProcessService;
use PDO;

class InstanceProcessServiceTest extends TestCase {
    private PDO $pdo;
    private InstanceProcessService $service;

    protected function setUp(): void {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec("
            CREATE TABLE workers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                pid INTEGER,
                role TEXT,
                last_heartbeat TEXT,
                jobs_processed INTEGER DEFAULT 0,
                batch_limit INTEGER DEFAULT 0
            );
            CREATE TABLE pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                status TEXT
            );
            CREATE TABLE export_jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                status TEXT
            );
            CREATE TABLE settings (
                key TEXT PRIMARY KEY,
                value TEXT
            );
        ");

        $this->service = new InstanceProcessService($this->pdo, dirname(__DIR__, 2));
    }

    public function testGetProjectRoot() {
        $this->assertNotEmpty($this->service->getProjectRoot());
    }

    public function testGetInstanceStats() {
        $stats = $this->service->getInstanceStats();

        $this->assertArrayHasKey('project_root', $stats);
        $this->assertArrayHasKey('db_size', $stats);
        $this->assertArrayHasKey('active_worker_count', $stats);
        $this->assertArrayHasKey('active_exporter_count', $stats);
        $this->assertArrayHasKey('total_worker_ram_mb', $stats);
        $this->assertArrayHasKey('seconds_to_next_cron', $stats);
        $this->assertArrayHasKey('php_version', $stats);
        $this->assertSame(0, $stats['active_worker_count']);
    }

    public function testGetHostSystemStats() {
        $stats = $this->service->getHostSystemStats();

        $this->assertArrayHasKey('os', $stats);
        $this->assertArrayHasKey('load', $stats);
        $this->assertArrayHasKey('memory', $stats);
        $this->assertArrayHasKey('host_node_procs', $stats);
        $this->assertArrayHasKey('host_chrome_procs', $stats);
    }

    public function testKillInstanceWorkersResetsJobs() {
        $this->pdo->exec("INSERT INTO workers (pid, role, last_heartbeat) VALUES (999999, 'scanner', datetime('now'))");
        $this->pdo->exec("INSERT INTO pages (status) VALUES ('processing')");

        $res = $this->service->killInstanceWorkers('scanner');

        $this->assertSame('scanner', $res['role']);

        $stmtW = $this->pdo->query("SELECT COUNT(*) FROM workers WHERE role = 'scanner'");
        $this->assertSame(0, (int)$stmtW->fetchColumn());

        $stmtP = $this->pdo->query("SELECT status FROM pages LIMIT 1");
        $this->assertSame('queued', $stmtP->fetchColumn());
    }

    public function testKillInstanceExportWorkersResetsExportJobs() {
        $this->pdo->exec("INSERT INTO workers (pid, role, last_heartbeat) VALUES (999998, 'exporter', datetime('now'))");
        $this->pdo->exec("INSERT INTO export_jobs (status) VALUES ('processing')");

        $res = $this->service->killInstanceWorkers('exporter');

        $this->assertSame('exporter', $res['role']);

        $stmtW = $this->pdo->query("SELECT COUNT(*) FROM workers WHERE role = 'exporter'");
        $this->assertSame(0, (int)$stmtW->fetchColumn());

        $stmtE = $this->pdo->query("SELECT status FROM export_jobs LIMIT 1");
        $this->assertSame('queued', $stmtE->fetchColumn());
    }

    public function testGetInstanceWorkersBatchProgress() {
        $this->pdo->exec("INSERT INTO workers (pid, role, last_heartbeat, jobs_processed, batch_limit) VALUES (12345, 'scanner', datetime('now'), 3, 10)");
        
        $workers = $this->service->getInstanceWorkers('scanner');
        $this->assertCount(1, $workers);
        $this->assertSame(3, $workers[0]['jobs_processed']);
        $this->assertSame(10, $workers[0]['batch_limit']);
        $this->assertSame(30, $workers[0]['batch_progress_percent']);
    }

    public function testFallbackBatchLimitFromSettings() {
        $this->pdo->exec("INSERT INTO settings (key, value) VALUES ('worker_limit', '25')");
        $this->pdo->exec("INSERT INTO workers (pid, role, last_heartbeat, jobs_processed, batch_limit) VALUES (54321, 'scanner', datetime('now'), 5, 0)");

        $workers = $this->service->getInstanceWorkers('scanner');
        $this->assertCount(1, $workers);
        $this->assertSame(5, $workers[0]['jobs_processed']);
        $this->assertSame(25, $workers[0]['batch_limit']);
        $this->assertSame(20, $workers[0]['batch_progress_percent']);
    }
}

