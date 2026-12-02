<?php
/**
 * @file Logger.php
 * @description Application logging service with automatic rotation management.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */

namespace App;

/**
 * Logging Service
 */
class Logger {
    /** @var int Maximum log file size in bytes (default 5MB). */
    private $maxSize = 5242880;
    /** @var int Counter to throttle file size checks. */
    private $writeCounter = 0;
    /** @var string Full path to the log file. */
    private $logFile;

    /**
     * Logger constructor.
     * 
     * @param string $filename Name of the log file.
     * @param Database|null $db Optional database instance to fetch configuration.
     */
    public function __construct($filename = 'app.log', ?Database $db = null) {
        $logDir = __DIR__ . '/../logs';
        if (!file_exists($logDir)) {
            mkdir($logDir, 0777, true);
        }
        $this->logFile = $logDir . '/' . $filename;
        
        // Fetch setting if DB provided
        if ($db) {
            try {
               $stmt = $db->getPdo()->query("SELECT value FROM settings WHERE `key` = 'log_max_size' LIMIT 1");
               $val = $stmt->fetchColumn();
               if ($val) {
                   $this->maxSize = (int)$val * 1024 * 1024;
               }
            } catch (\Exception $e) {
                // DB might fail (e.g. during install), ignore
            }
        }

        // Initial check on instantiation
        $this->checkSize();
    }

    /**
     * Check the log file size and trigger rotation if necessary.
     * 
     * @return void
     */
    private function checkSize() {
        // Fast check: clear stat cache to get specific file info
        clearstatcache(true, $this->logFile);
        if (file_exists($this->logFile) && filesize($this->logFile) > $this->maxSize) {
            $this->rotate();
        }
    }

    /**
     * Rotate the current log file to a .bak backup.
     * 
     * @return void
     */
    private function rotate() {
        $backup = $this->logFile . '.bak';
        // Simple rotation: overwrite one backup file
        // If we wanted rolling history we'd use .1, .2 etc vs unlink.
        // User requested "roll-over", .bak is simplest interpretation of single rotation.
        if (file_exists($backup)) {
            unlink($backup);
        }
        rename($this->logFile, $backup);
    }

    /**
     * Write a log entry.
     * 
     * @param string $level Log level (INFO, ERROR, DEBUG).
     * @param string $message The message to log.
     * @param array $context Additional data to include.
     * @return void
     */
    public function log($level, $message, $context = []) {
        // Sample check every 50 writes to avoid syscall spam
        if (++$this->writeCounter % 50 === 0) {
            $this->checkSize();
        }

        $timestamp = date('Y-m-d H:i:s');
        $contextString = !empty($context) ? ' ' . json_encode($context) : '';
        $entry = "[$timestamp] [$level] $message$contextString" . PHP_EOL;
        file_put_contents($this->logFile, $entry, FILE_APPEND);
    }

    /**
     * Log an informational message.
     * 
     * @param string $message
     * @param array $context
     * @return void
     */
    public function info($message, $context = []) {
        $this->log('INFO', $message, $context);
    }

    /**
     * Log an error message.
     * 
     * @param string $message
     * @param array $context
     * @return void
     */
    public function error($message, $context = []) {
        $this->log('ERROR', $message, $context);
    }

    /**
     * Log a debug message.
     * 
     * @param string $message
     * @param array $context
     * @return void
     */
    public function debug($message, $context = []) {
        $this->log('DEBUG', $message, $context);
    }
}
