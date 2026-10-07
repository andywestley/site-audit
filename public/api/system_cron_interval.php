<?php
/**
 * @file system_cron_interval.php
 * @description Updates the cron schedule interval setting (0 = manual, >0 = minutes).
 * 
 * @package Site Audit\API\System
 * @author  Site Audit
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/init.php';

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();
    $pdo = $db->getPdo();
    
    $interval = isset($_POST['interval']) ? (int)$_POST['interval'] : 0;
    if ($interval < 0) $interval = 0;
    if ($interval > 1440) $interval = 1440;

    $isMysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if ($isMysql) {
        $stmt = $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES ('cron_interval_minutes', :val) ON DUPLICATE KEY UPDATE `value` = :val2");
        $stmt->execute([':val' => (string)$interval, ':val2' => (string)$interval]);
    } else {
        $stmt = $pdo->prepare("INSERT OR REPLACE INTO settings (`key`, `value`) VALUES ('cron_interval_minutes', :val)");
        $stmt->execute([':val' => (string)$interval]);
    }

    echo json_encode([
        'success' => true,
        'cron_interval_minutes' => $interval,
        'message' => $interval > 0 ? "Cron schedule set to every {$interval}m." : "Schedule mode set to Manual (No cron)."
    ]);
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
