<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Database;
use App\ReportRepository;

class LockedSchedulerHoursTest extends TestCase {
    private \PDO $pdo;
    private Database $db;
    private ReportRepository $repo;

    protected function setUp(): void {
        parent::setUp();
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec("CREATE TABLE settings (`key` TEXT PRIMARY KEY, value TEXT)");
        $this->pdo->exec("CREATE TABLE sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            frequency TEXT DEFAULT 'daily',
            scan_time TEXT DEFAULT '00:00',
            scan_day INTEGER DEFAULT 1,
            last_scan_date DATETIME,
            discovery_mode TEXT DEFAULT 'sitemap',
            enabled INTEGER DEFAULT 1
        )");

        $this->db = $this->createMock(Database::class);
        $this->db->method('getPdo')->willReturn($this->pdo);

        $this->repo = new ReportRepository($this->db);
    }

    public function testDefaultLockedHoursIsEmpty(): void {
        $locked = $this->repo->getLockedSchedulerHours();
        $this->assertSame([], $locked);
        $this->assertFalse($this->repo->isHourLocked(0));
    }

    public function testGetLockedSchedulerHoursParsesProperly(): void {
        $this->pdo->exec("INSERT INTO settings (`key`, value) VALUES ('locked_scheduler_hours', '0,1, 2, 23')");
        $locked = $this->repo->getLockedSchedulerHours();
        $this->assertSame([0, 1, 2, 23], $locked);
        $this->assertTrue($this->repo->isHourLocked(0));
        $this->assertTrue($this->repo->isHourLocked(1));
        $this->assertTrue($this->repo->isHourLocked(23));
        $this->assertFalse($this->repo->isHourLocked(3));
    }

    public function testFindNextUnlockedHour(): void {
        $locked = [0, 1, 2];
        $this->assertSame(3, $this->repo->findNextUnlockedHour(0, $locked));
        $this->assertSame(3, $this->repo->findNextUnlockedHour(1, $locked));
        $this->assertSame(3, $this->repo->findNextUnlockedHour(2, $locked));
        $this->assertSame(4, $this->repo->findNextUnlockedHour(3, $locked));

        $allNight = [22, 23, 0, 1];
        $this->assertSame(2, $this->repo->findNextUnlockedHour(23, $allNight));
        $this->assertSame(2, $this->repo->findNextUnlockedHour(0, $allNight));
    }

    public function testConflictingSchedulesDetection(): void {
        $this->pdo->exec("INSERT INTO settings (`key`, value) VALUES ('locked_scheduler_hours', '0,1')");
        
        $this->pdo->exec("INSERT INTO sites (name, frequency, scan_time, enabled) VALUES ('Site In Locked Hour 0', 'daily', '00:30', 1)");
        $this->pdo->exec("INSERT INTO sites (name, frequency, scan_time, enabled) VALUES ('Site In Locked Hour 1', 'weekly', '01:00', 1)");
        $this->pdo->exec("INSERT INTO sites (name, frequency, scan_time, enabled) VALUES ('Site In Safe Hour 2', 'daily', '02:00', 1)");
        $this->pdo->exec("INSERT INTO sites (name, frequency, scan_time, enabled) VALUES ('Disabled Site In Hour 0', 'daily', '00:00', 0)");

        $conflicts = $this->repo->getConflictingSchedules();
        $this->assertCount(2, $conflicts);
        $this->assertSame('Site In Locked Hour 0', $conflicts[0]['name']);
        $this->assertSame('02:30', $conflicts[0]['suggested_time']);

        $this->assertSame('Site In Locked Hour 1', $conflicts[1]['name']);
        $this->assertSame('02:00', $conflicts[1]['suggested_time']);
    }

    public function testMigrateConflictingSchedules(): void {
        $this->pdo->exec("INSERT INTO settings (`key`, value) VALUES ('locked_scheduler_hours', '0,1')");
        
        $this->pdo->exec("INSERT INTO sites (name, frequency, scan_time, enabled) VALUES ('Site A', 'daily', '00:00', 1)");
        $this->pdo->exec("INSERT INTO sites (name, frequency, scan_time, enabled) VALUES ('Site B', 'weekly', '01:15', 1)");
        $this->pdo->exec("INSERT INTO sites (name, frequency, scan_time, enabled) VALUES ('Site C', 'daily', '05:00', 1)");

        $migrated = $this->repo->migrateConflictingSchedules();
        $this->assertSame(2, $migrated);

        // Verify updated scan times in DB
        $stmt = $this->pdo->query("SELECT name, scan_time FROM sites ORDER BY id");
        $sites = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $this->assertSame('02:00', $sites[0]['scan_time']);
        $this->assertSame('02:15', $sites[1]['scan_time']);
        $this->assertSame('05:00', $sites[2]['scan_time']);

        // Now conflict list should be empty
        $this->assertSame([], $this->repo->getConflictingSchedules());
    }
}
