<?php

require __DIR__ . '/vendor/autoload.php';

use App\Database;

$dbFile = __DIR__ . '/db/database.sqlite';
$schemaFile = __DIR__ . '/db/schema.sql';

try {
    // Create connection
    $db = new \PDO('sqlite:' . $dbFile);
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

    // Read schema
    $sql = file_get_contents($schemaFile);

    // Execute schema
    $db->exec($sql);

    echo "Database initialized successfully at $dbFile\n";
} catch (\Exception $e) {
    echo "Error initializing database: " . $e->getMessage() . "\n";
    exit(1);
}
