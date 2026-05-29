<?php
/**
 * @file ExportRepository.php
 * @description Manages asynchronous export jobs.
 * @package Site Audit\Repositories
 * @author  Site Audit
 */

namespace App;

use PDO;
use Exception;

class ExportRepository {
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function createJob(array $data): int {
        $sql = "INSERT INTO export_jobs (site_id, engines, format, orientation, audience, job_type, status) 
                VALUES (:site_id, :engines, :format, :orientation, :audience, :job_type, 'queued')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':site_id' => $data['site_id'],
            ':engines' => isset($data['engines']) ? json_encode($data['engines']) : '[]',
            ':format' => $data['format'],
            ':orientation' => $data['orientation'] ?? 'engine',
            ':audience' => $data['audience'] ?? 'management',
            ':job_type' => $data['job_type'] ?? 'audit'
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function getJob(int $id): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM export_jobs WHERE id = ?");
        $stmt->execute([$id]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($job) {
            $job['engines'] = json_decode($job['engines'], true);
        }
        return $job ?: null;
    }

    public function updateStatus(int $id, string $status, ?string $outputFile = null, ?string $errorMessage = null): void {
        $params = [':id' => $id, ':status' => $status];
        $updates = ["status = :status"];

        if ($status === 'processing') {
            $updates[] = "started_at = CURRENT_TIMESTAMP";
        } elseif ($status === 'completed' || $status === 'error') {
            $updates[] = "completed_at = CURRENT_TIMESTAMP";
        }

        if ($outputFile !== null) {
            $updates[] = "output_file = :output_file";
            $params[':output_file'] = $outputFile;
        }

        if ($errorMessage !== null) {
            $updates[] = "error_message = :error_message";
            $params[':error_message'] = $errorMessage;
        }

        $sql = "UPDATE export_jobs SET " . implode(', ', $updates) . " WHERE id = :id";
        $this->pdo->prepare($sql)->execute($params);
    }

    public function getNextQueuedJob(): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM export_jobs WHERE status = 'queued' ORDER BY created_at ASC LIMIT 1");
        $stmt->execute();
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($job) {
            $job['engines'] = json_decode($job['engines'], true);
        }
        return $job ?: null;
    }

    /**
     * Mark all completed/error jobs for a site as "seen" to clear notifications.
     */
    public function markAllAsSeen(int $siteId): void {
        $stmt = $this->pdo->prepare("UPDATE export_jobs SET is_seen = 1 WHERE site_id = ? AND status IN ('completed', 'error')");
        $stmt->execute([$siteId]);
    }

    /**
     * Get count of completed jobs that have not been seen yet.
     */
    public function getUnseenCount(int $siteId): int {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM export_jobs WHERE site_id = ? AND status IN ('completed', 'error') AND is_seen = 0");
        $stmt->execute([$siteId]);
        return (int)$stmt->fetchColumn();
    }

    public function deleteJob(int $id): void {
        $stmt = $this->pdo->prepare("DELETE FROM export_jobs WHERE id = ?");
        $stmt->execute([$id]);
    }

    public function retryJob(int $id): void {
        $stmt = $this->pdo->prepare("UPDATE export_jobs SET status = 'queued', error_message = NULL, started_at = NULL, completed_at = NULL, worker_id = NULL, progress = 'Retrying...' WHERE id = ?");
        $stmt->execute([$id]);
    }

    public function getOutputFilesForSite(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT output_file FROM export_jobs WHERE site_id = ? AND status = 'completed'");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function clearJobsForSite(int $siteId): void {
        $stmt = $this->pdo->prepare("DELETE FROM export_jobs WHERE site_id = ?");
        $stmt->execute([$siteId]);
    }

    public function getAllCompletedOutputFiles(): array {
        $stmt = $this->pdo->query("SELECT output_file FROM export_jobs WHERE status = 'completed'");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function clearAllJobs(): void {
        $this->pdo->exec("DELETE FROM export_jobs");
    }
}
