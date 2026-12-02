<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\WorkerRepository;
use App\ReportRepository;
use PDO;

class ScannerThroughputTest extends TestCase {
    private PDO $pdo;
    private WorkerRepository $workerRepo;
    private ReportRepository $reportRepo;

    protected function setUp(): void {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Setup mock schema
        $this->pdo->exec("
            CREATE TABLE scan_history (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER,
                status_code INTEGER,
                success BOOLEAN,
                message TEXT,
                duration_ms INTEGER,
                error_count INTEGER,
                warning_count INTEGER,
                created_at DATETIME
            );
            CREATE TABLE settings (
                key TEXT PRIMARY KEY,
                value TEXT
            );
        ");

        $dbMock = $this->createMock(Database::class);
        $dbMock->method('getPdo')->willReturn($this->pdo);

        $this->workerRepo = new WorkerRepository($this->pdo);
        $this->reportRepo = new ReportRepository($dbMock);
    }

    public function testSetAndGetGlobalSetting(): void {
        $this->reportRepo->setGlobalSetting('worker_limit', '15');
        $this->assertSame('15', $this->reportRepo->getGlobalSetting('worker_limit'));

        $this->reportRepo->setGlobalSetting('worker_limit', '20');
        $this->assertSame('20', $this->reportRepo->getGlobalSetting('worker_limit'));
    }

    public function testGetActiveScannerThroughputWithActiveScans(): void {
        // Configure test settings
        $this->reportRepo->setGlobalSetting('worker_limit', '5');
        $this->reportRepo->setGlobalSetting('cron_interval_minutes', '5');

        // Insert 4 scans: duration 20s, 30s, 25s, 25s => avg 25.0s (25000ms)
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("INSERT INTO scan_history (page_id, success, duration_ms, created_at) VALUES (?, 1, ?, ?)");
        $stmt->execute([1, 20000, $now]);
        $stmt->execute([2, 30000, $now]);
        $stmt->execute([3, 25000, $now]);
        $stmt->execute([4, 25000, $now]);

        $metrics = $this->workerRepo->getActiveScannerThroughput('24h');

        $this->assertSame('24h', $metrics['range']);
        $this->assertFalse($metrics['is_fallback']);
        $this->assertSame(4, $metrics['total_jobs']);
        $this->assertEquals(25.0, $metrics['avg_duration_sec']);

        // Active speed: 60s / 25s = 2.4 jobs/min
        $this->assertEquals(2.4, $metrics['active_jobs_per_min']);

        // Batch of 5 jobs @ 25s = 125s runtime
        $this->assertSame(125, $metrics['batch_duration_sec']);

        // 5m cron (300s) - 125s = 175s idle gap (2.9 mins)
        $this->assertSame(175, $metrics['idle_gap_sec']);
        $this->assertEquals(2.9, $metrics['idle_gap_min']);

        // Duty cycle: (125 / 300) * 100 = 42%
        $this->assertSame(42, $metrics['duty_cycle_percent']);
        $this->assertSame(58, $metrics['idle_percent']);

        // Recommended batch to fill 85% of 300s = (255s / 25s) = 10 jobs
        $this->assertSame(10, $metrics['recommendations']['optimal_batch_size']);
    }

    public function testGetActiveScannerThroughputFallbackWhenNoRecentScans(): void {
        // Insert scans from 30 days ago
        $past = date('Y-m-d H:i:s', strtotime('-30 days'));
        $stmt = $this->pdo->prepare("INSERT INTO scan_history (page_id, success, duration_ms, created_at) VALUES (?, 1, ?, ?)");
        $stmt->execute([1, 30000, $past]);
        $stmt->execute([2, 30000, $past]);

        // Request last 1 hour
        $metrics = $this->workerRepo->getActiveScannerThroughput('1h');

        $this->assertTrue($metrics['is_fallback']);
        $this->assertSame(2, $metrics['total_jobs']);
        $this->assertEquals(30.0, $metrics['avg_duration_sec']);
        $this->assertEquals(2.0, $metrics['active_jobs_per_min']);
    }
}

