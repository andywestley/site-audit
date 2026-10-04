<?php
/**
 * @file seed_demo_instance.php
 * @description CLI script to seed/sanitize the public demo instance with the 4 public testbed websites.
 * Supports both MySQL and SQLite database backends.
 */

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once __DIR__ . '/../public/includes/init.php';

use App\Database;
use App\Auth;

echo "========================================================\n";
echo " Site Audit — Public Demo Instance Seeder & Sanitizer\n";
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

    // 1. Ensure Users table and default admin exist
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

    // 2. Define the 4 Public Testbed Websites
    $testbeds = [
        [
            'name' => 'Inaccessible Testbed (Severe WCAG Violations)',
            'base_url' => 'https://inaccessible.andrewwestley.co.uk',
            'target_version' => '2.2',
            'target_level' => 'AA',
            'engines_static' => 1,
            'engines_heuristics' => 1,
            'engines_journey' => 1,
            'engines_lighthouse' => 1,
            'engines_metadata' => 1,
            'engines_content' => 1,
            'values_enabled' => 1,
            'engines_neurodivergence' => 1
        ],
        [
            'name' => 'Interactive User Journeys Testbed',
            'base_url' => 'https://inaccessible.andrewwestley.co.uk/journeys',
            'target_version' => '2.2',
            'target_level' => 'AA',
            'engines_static' => 1,
            'engines_heuristics' => 1,
            'engines_journey' => 1,
            'engines_lighthouse' => 0,
            'engines_metadata' => 1,
            'engines_content' => 1,
            'values_enabled' => 0,
            'engines_neurodivergence' => 1
        ],
        [
            'name' => 'COGA & Neurodivergent Accessibility Testbed',
            'base_url' => 'https://inaccessible.andrewwestley.co.uk/coga',
            'target_version' => '2.2',
            'target_level' => 'AAA',
            'engines_static' => 1,
            'engines_heuristics' => 1,
            'engines_journey' => 0,
            'engines_lighthouse' => 0,
            'engines_metadata' => 1,
            'engines_content' => 1,
            'values_enabled' => 1,
            'engines_neurodivergence' => 1
        ],
        [
            'name' => 'Accessible Reference Baseline (Compliant Example)',
            'base_url' => 'https://inaccessible.andrewwestley.co.uk/accessible',
            'target_version' => '2.2',
            'target_level' => 'AA',
            'engines_static' => 1,
            'engines_heuristics' => 1,
            'engines_journey' => 1,
            'engines_lighthouse' => 1,
            'engines_metadata' => 1,
            'engines_content' => 1,
            'values_enabled' => 1,
            'engines_neurodivergence' => 1
        ]
    ];

    echo "\n📦 Seeding Public Testbed Sites...\n";
    foreach ($testbeds as $site) {
        $check = $pdo->prepare("SELECT id FROM sites WHERE base_url = ?");
        $check->execute([$site['base_url']]);
        $existing = $check->fetch(\PDO::FETCH_ASSOC);

        if (!$existing) {
            $insert = $pdo->prepare("
                INSERT INTO sites (name, base_url, target_version, target_level, engines_static, engines_heuristics, engines_journey, engines_lighthouse, engines_metadata, engines_content, values_enabled, engines_neurodivergence)
                VALUES (:name, :base_url, :target_version, :target_level, :engines_static, :engines_heuristics, :engines_journey, :engines_lighthouse, :engines_metadata, :engines_content, :values_enabled, :engines_neurodivergence)
            ");
            $insert->execute($site);
            $siteId = (int)$pdo->lastInsertId();
            echo "  ➕ Added Site: {$site['name']} (ID: {$siteId})\n";
        } else {
            $siteId = (int)$existing['id'];
            echo "  ✔ Existing Site: {$site['name']} (ID: {$siteId})\n";
        }

        // Ensure homepage is in pages table and queued
        $pageCheck = $pdo->prepare("SELECT id FROM pages WHERE site_id = ? AND url = ?");
        $pageCheck->execute([$siteId, $site['base_url']]);
        if (!$pageCheck->fetch()) {
            $pageInsert = $pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, 'queued', 10)");
            $pageInsert->execute([$siteId, $site['base_url']]);
            echo "     📄 Queued homepage: {$site['base_url']}\n";
        }
    }

    // 3. Seed Brand Values into Site #1
    $bvFile = __DIR__ . '/../Seed data/inaccessible_brand_values.json';
    if (file_exists($bvFile)) {
        $bvData = file_get_contents($bvFile);
        $stmt = $pdo->prepare("UPDATE sites SET values_dictionary = ? WHERE base_url = 'https://inaccessible.andrewwestley.co.uk'");
        $stmt->execute([$bvData]);
        echo "\n💎 Seeded brand values dictionary for Inaccessible Testbed.\n";
    }

    // 4. Seed User Journeys into Site #2 (Interactive Journeys Testbed)
    $journeySiteCheck = $pdo->prepare("SELECT id FROM sites WHERE base_url = 'https://inaccessible.andrewwestley.co.uk/journeys'");
    $journeySiteCheck->execute();
    $journeySiteId = $journeySiteCheck->fetchColumn();

    if ($journeySiteId) {
        $journeyRepo = new \App\JourneyRepository($pdo);
        $pageRepo = new \App\PageRepository($db);
        $journeyDir = __DIR__ . '/../Seed data/interactivity journeys - json';
        $jFiles = glob($journeyDir . '/*.json');
        sort($jFiles);

        if (!empty($jFiles)) {
            echo "\n🚶 Seeding User Journeys into Testbed #2...\n";
            foreach ($jFiles as $jf) {
                $jJson = file_get_contents($jf);
                $jData = json_decode($jJson, true);
                if (!$jData || empty($jData['title'])) continue;

                $jName = $jData['title'];
                $jDesc = $jData['description'] ?? 'Automated testbed user journey.';
                $jSteps = $jData['steps'] ?? [];

                $existingJ = $pdo->prepare("SELECT id FROM user_journeys WHERE site_id = ? AND name = ?");
                $existingJ->execute([$journeySiteId, $jName]);
                $jid = $existingJ->fetchColumn();

                if (!$jid) {
                    $jid = $journeyRepo->create($journeySiteId, $jName, $jDesc, $jSteps);
                    echo "  ➕ Added Journey: {$jName} (ID: {$jid})\n";
                }

                // Queue journey pseudo-url in pages table
                $jUrl = 'JOURNEY:' . $jid;
                $pid = $pageRepo->getPageIdByUrl((int)$journeySiteId, $jUrl);
                if (!$pid) {
                    $pageRepo->createJourneyPage((int)$journeySiteId, $jUrl, 10);
                } else {
                    $pageRepo->queuePageScan((int)$pid, 0, 10);
                }
            }
        }
    }

    echo "\n✨ Seeding completed successfully!\n";
    echo "Public demo instance is populated and scan queue is ready.\n";

} catch (\Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
