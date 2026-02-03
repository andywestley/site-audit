<?php
// Update DB v19: Add cookie_strategy to user_journeys

// $pdo is available from migrate.php
try {
    // Check if column exists
    $cols = $pdo->query("PRAGMA table_info(user_journeys)")->fetchAll(PDO::FETCH_ASSOC);
    $hasCol = false;
    foreach ($cols as $c) {
        if ($c['name'] === 'cookie_strategy') {
            $hasCol = true;
            break;
        }
    }

    if (!$hasCol) {
        $pdo->exec("ALTER TABLE user_journeys ADD COLUMN cookie_strategy TEXT DEFAULT 'default'");
        echo "Column 'cookie_strategy' added to user_journeys.\n";
    } else {
        echo "Column 'cookie_strategy' already exists. Skipping.\n";
    }
    
    echo "Update v19 complete.";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
