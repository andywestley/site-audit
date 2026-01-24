<?php
require_once __DIR__ . '/public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Testing Site Update Logic...\n";

// 1. Insert Dummy Site
$pdo->exec("INSERT INTO sites (name, base_url) VALUES ('Test Site', 'http://example.com')");
$id = $pdo->lastInsertId();
echo "Inserted Site ID: $id\n";

// 2. Try Update
try {
    $sql = "UPDATE sites SET cookie_selector = ?, extra_css = ? WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['#test-selector', '.test { display:none }', $id]);
    echo "Update executed.\n";
    
    // 3. Verify
    $stmt = $pdo->prepare("SELECT cookie_selector FROM sites WHERE id = ?");
    $stmt->execute([$id]);
    $val = $stmt->fetchColumn();
    echo "Cookie Selector Value: $val\n";
    
    if ($val === '#test-selector') {
        echo "SUCCESS: Column updated correctly.\n";
    } else {
        echo "FAILURE: Column not updated.\n";
    }

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

// 4. Cleanup
$pdo->exec("DELETE FROM sites WHERE id = $id");
echo "Cleaned up.\n";
