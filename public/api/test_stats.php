<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../includes/env_loader.php';
use App\Database;
use App\WorkerRepository;

echo "Connecting to database...\n";
$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);

echo "Connection type: " . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . "\n";

echo "Testing getActiveWorkers('scanner')...\n";
try {
    $workers = $repo->getActiveWorkers('scanner');
    echo "Found " . count($workers) . " active workers.\n";
    print_r($workers);
} catch (Exception $e) {
    echo "Error in getActiveWorkers: " . $e->getMessage() . "\n";
}

echo "\nTesting Raw Database Query...\n";
try {
    $stmt = $pdo->query("SELECT id, pid, last_heartbeat, role FROM workers");
    $rawWorkers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Found " . count($rawWorkers) . " total workers in table.\n";
    print_r($rawWorkers);
} catch (Exception $e) {
    echo "Error in raw query: " . $e->getMessage() . "\n";
}

echo "\nTesting getSystemStats()...\n";
try {
    $stats = $repo->getSystemStats();
    print_r($stats);
} catch (Exception $e) {
    echo "Error in getSystemStats: " . $e->getMessage() . "\n";
}
