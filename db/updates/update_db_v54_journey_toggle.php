<?php
// db/updates/update_db_v54_journey_toggle.php

use App\Database;

return function(Database $db) {
    $pdo = $db->getPdo();
    try {
        $pdo->exec('ALTER TABLE sites ADD COLUMN engines_journey INTEGER DEFAULT 1');
    } catch (Exception $e) {
        // Ignore if exists
    }
};
