<?php
/**
 * @file seed_demo_instance.php
 * @description CLI script to import exported testbed sites, pages, and user journeys into the demo database.
 * Supports both MySQL and SQLite database backends.
 *
 * Usage:
 *   php bin/seed_demo_instance.php
 *   php bin/seed_demo_instance.php --file=/path/to/testbed_sites_export.json
 */

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once __DIR__ . '/../public/includes/init.php';

use App\Database;
use App\Auth;

echo "========================================================\n";
echo " Site Audit — Public Demo Instance Seeder & Importer\n";
echo "========================================================\n\n";

try {
    $db = getDatabase();
    $pdo = $db->getPdo();
    $isMysql = $db->isMysql();

    echo "🔌 Connected to database via " . ($isMysql ? "MySQL" : "SQLite") . "\n";

    // 0. Auto-initialize schema if tables do not exist yet
    $tablesExist = false;
    try {
        $check = $pdo->query("SELECT 1 FROM users LIMIT 1");
        $tablesExist = true;
    } catch (\Exception $e) {
        $tablesExist = false;
    }

    if (!$tablesExist) {
        echo "⚙️ Database tables not found. Initializing fresh schema...\n";
        $schemaFile = $isMysql ? __DIR__ . '/../db/schema.mysql.sql' : __DIR__ . '/../db/schema.sql';
        if (file_exists($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            $pdo->exec($sql);
            echo "✅ Database schema successfully initialized!\n\n";
        } else {
            throw new \Exception("Schema file not found: {$schemaFile}");
        }
    }

    // Ensure content_whitelist column exists on sites table
    try {
        if ($isMysql) {
            $cols = $pdo->query("SHOW COLUMNS FROM sites LIKE 'content_whitelist'")->fetchAll();
            if (empty($cols)) {
                $pdo->exec("ALTER TABLE sites ADD COLUMN content_whitelist TEXT DEFAULT NULL");
                echo "➕ Added missing content_whitelist column to sites table.\n";
            }
        }
    } catch (\Exception $e) {
        // Column check fallback
    }

    // 1. Ensure Users table and demo admin user exist
    $auth = getAuth();
    $adminUser = $_ENV['DEMO_ADMIN_USER'] ?? 'admin';
    $adminPass = $_ENV['DEMO_ADMIN_PASS'] ?? 'demo_admin_pass_2026';

    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$adminUser]);
    if (!$stmt->fetch()) {
        $auth->createUser($adminUser, $adminPass);
        echo "👤 Created demo admin user: {$adminUser}\n";
    } else {
        echo "👤 Demo admin user verified: {$adminUser}\n";
    }

    // 2. Locate Export File & Options
    $options = getopt("", ["file:", "wipe"]);
    $exportFile = $options['file'] ?? __DIR__ . '/../Seed data/testbed_sites_export.json';

    if (isset($options['wipe'])) {
        echo "\n🧹 Wiping existing sites and queues before import...\n";
        $pdo->exec("DELETE FROM sites");
        echo "✅ Sites table cleared.\n";
    }

    if (!file_exists($exportFile)) {
        echo "\n⚠️  Export file not found at: {$exportFile}\n";
        echo "👉 Please run the export utility on your production instance first:\n";
        echo "   php bin/export_testbed_sites.php\n\n";
        exit(1);
    }

    $raw = file_get_contents($exportFile);
    $data = json_decode($raw, true);

    if (!$data || !isset($data['sites'])) {
        throw new \Exception("Invalid or corrupted export file format.");
    }

    echo "\n📦 Importing from {$exportFile} (Exported at: " . ($data['exported_at'] ?? 'Unknown') . ")...\n";

    $siteIdMap = []; // old_id => new_id

    // 3. Import Sites
    foreach ($data['sites'] as $site) {
        $oldId = $site['id'];
        unset($site['id']); // Let auto-increment assign a fresh ID if new

        $check = $pdo->prepare("SELECT id FROM sites WHERE base_url = ?");
        $check->execute([$site['base_url']]);
        $existingId = $check->fetchColumn();

        if ($existingId) {
            $siteIdMap[$oldId] = (int)$existingId;
            echo "  ✔ Site already exists: {$site['name']} (ID: {$existingId})\n";
        } else {
            $columns = array_keys($site);
            $colNames = implode(', ', array_map(function($c) { return "`$c`"; }, $columns));
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));

            $insertStmt = $pdo->prepare("INSERT INTO sites ($colNames) VALUES ($placeholders)");
            $insertStmt->execute(array_values($site));
            $newId = (int)$pdo->lastInsertId();
            $siteIdMap[$oldId] = $newId;
            echo "  ➕ Imported Site: {$site['name']} (ID: {$newId})\n";
        }
    }

    // 4. Import User Journeys
    $journeyIdMap = []; // old_jid => new_jid
    if (!empty($data['user_journeys'])) {
        echo "\n🚶 Importing User Journeys...\n";
        foreach ($data['user_journeys'] as $j) {
            $oldJid = $j['id'];
            $oldSiteId = $j['site_id'];
            $newSiteId = $siteIdMap[$oldSiteId] ?? null;

            if (!$newSiteId) continue;

            $jCheck = $pdo->prepare("SELECT id FROM user_journeys WHERE site_id = ? AND name = ?");
            $jCheck->execute([$newSiteId, $j['name']]);
            $existingJid = $jCheck->fetchColumn();

            if ($existingJid) {
                $journeyIdMap[$oldJid] = (int)$existingJid;
                echo "  ✔ Journey already exists: {$j['name']} (ID: {$existingJid})\n";
            } else {
                $stepsJson = is_string($j['steps']) ? $j['steps'] : json_encode($j['steps']);
                $jInsert = $pdo->prepare("INSERT INTO user_journeys (site_id, name, description, steps, cookie_strategy) VALUES (?, ?, ?, ?, ?)");
                $jInsert->execute([
                    $newSiteId,
                    $j['name'],
                    $j['description'] ?? '',
                    $stepsJson,
                    $j['cookie_strategy'] ?? 'default'
                ]);
                $newJid = (int)$pdo->lastInsertId();
                $journeyIdMap[$oldJid] = $newJid;
                echo "  ➕ Imported Journey: {$j['name']} (ID: {$newJid})\n";
            }
        }
    }

    // 5. Import Pages
    if (!empty($data['pages'])) {
        echo "\n📄 Importing & Queuing Pages...\n";
        $pageCount = 0;
        foreach ($data['pages'] as $p) {
            $oldSiteId = $p['site_id'];
            $newSiteId = $siteIdMap[$oldSiteId] ?? null;

            if (!$newSiteId) continue;

            $url = $p['url'];

            // Map journey URLs (JOURNEY:old_id -> JOURNEY:new_id)
            if (str_starts_with($url, 'JOURNEY:')) {
                $oldJid = (int)substr($url, 8);
                if (isset($journeyIdMap[$oldJid])) {
                    $url = 'JOURNEY:' . $journeyIdMap[$oldJid];
                }
            }

            $pCheck = $pdo->prepare("SELECT id FROM pages WHERE site_id = ? AND url = ?");
            $pCheck->execute([$newSiteId, $url]);
            if (!$pCheck->fetch()) {
                $pInsert = $pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, 'queued', ?)");
                $pInsert->execute([
                    $newSiteId,
                    $url,
                    $p['priority'] ?? 10
                ]);
                $pageCount++;
            }
        }
        echo "  ✅ Queued {$pageCount} page(s) and journey(s) across imported sites.\n";
    }

    echo "\n✨ Demo instance successfully seeded with exact production testbeds!\n";

} catch (\Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
