require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\WorkerRepository;

$auth = getAuth();
$auth->requireLogin();

echo "Connecting to database...\n";
$db = getDatabase();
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
    $rawWorkers = $repo->getAllWorkersRaw();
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
