<?php
/**
 * Migration v80: Add external statement embed & Shopify Admin API sync columns to sites table.
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v80 (Statement Publishing & Shopify Sync)...\n";

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $existingCols = [];

    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            $existingCols[$col['Field']] = true;
        }
        $cols = [
            'statement_embed_enabled'  => 'INT DEFAULT 0',
            'statement_embed_token'    => 'VARCHAR(128) DEFAULT NULL',
            'shopify_sync_enabled'     => 'INT DEFAULT 0',
            'shopify_shop_domain'      => 'VARCHAR(255) DEFAULT NULL',
            'shopify_page_id'          => 'VARCHAR(64) DEFAULT NULL',
            'shopify_client_id'        => 'VARCHAR(255) DEFAULT NULL',
            'shopify_client_secret'    => 'VARCHAR(255) DEFAULT NULL',
            'shopify_admin_token'      => 'VARCHAR(255) DEFAULT NULL',
            'shopify_last_synced_at'   => 'VARCHAR(64) DEFAULT NULL',
            'shopify_last_sync_status' => 'TEXT DEFAULT NULL',
        ];
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            $existingCols[$col['name']] = true;
        }
        $cols = [
            'statement_embed_enabled'  => 'INTEGER DEFAULT 0',
            'statement_embed_token'    => 'TEXT DEFAULT NULL',
            'shopify_sync_enabled'     => 'INTEGER DEFAULT 0',
            'shopify_shop_domain'      => 'TEXT DEFAULT NULL',
            'shopify_page_id'          => 'TEXT DEFAULT NULL',
            'shopify_client_id'        => 'TEXT DEFAULT NULL',
            'shopify_client_secret'    => 'TEXT DEFAULT NULL',
            'shopify_admin_token'      => 'TEXT DEFAULT NULL',
            'shopify_last_synced_at'   => 'TEXT DEFAULT NULL',
            'shopify_last_sync_status' => 'TEXT DEFAULT NULL',
        ];
    }

    foreach ($cols as $name => $def) {
        if (!isset($existingCols[$name])) {
            $pdo->exec("ALTER TABLE sites ADD COLUMN `{$name}` {$def}");
            echo "Added column {$name} to sites table.\n";
        } else {
            echo "Column {$name} already exists in sites table.\n";
        }
    }

    echo "Update v80 completed successfully.\n";
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
