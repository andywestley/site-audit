<?php
/**
 * Migration v66: Migrate Flat Allowed Terms / Whitelist to Scoped Matrix JSON
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    if (!isset($pdo)) {
        $dbPath = __DIR__ . '/../database.sqlite';
        $db = new \App\Database($dbPath);
        $pdo = $db->getPdo();
    }

    echo "Starting database update v66 (Migrate Allowed Terms to Scoped Matrix JSON)...\n";
    
    $stmt = $pdo->query("SELECT id, name, content_whitelist FROM sites WHERE content_whitelist IS NOT NULL AND TRIM(content_whitelist) != ''");
    $sites = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $migratedCount = 0;
    foreach ($sites as $site) {
        $raw = trim($site['content_whitelist']);
        if (!$raw) continue;

        $matrix = [];
        $isAlreadyJson = false;

        if (str_starts_with($raw, '[') || str_starts_with($raw, '{')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $isAlreadyJson = true;
                foreach ($decoded as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $matrix[] = ['word' => trim($item), 'scopes' => ['equality', 'profane']];
                    } elseif (is_array($item) && !empty($item['word'])) {
                        $matrix[] = [
                            'word' => trim($item['word']),
                            'scopes' => !empty($item['scopes']) && is_array($item['scopes']) ? array_values(array_unique($item['scopes'])) : ['all']
                        ];
                    }
                }
            }
        }

        if (!$isAlreadyJson) {
            // Convert legacy comma/newline separated sensitive terms
            $words = array_filter(array_map('trim', preg_split('/[,\r\n]+/', $raw)));
            foreach ($words as $w) {
                if ($w !== '') {
                    $matrix[] = [
                        'word' => $w,
                        'scopes' => ['equality', 'profane']
                    ];
                }
            }
        }

        $newJson = json_encode($matrix, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $upd = $pdo->prepare("UPDATE sites SET content_whitelist = ? WHERE id = ?");
        $upd->execute([$newJson, $site['id']]);
        $migratedCount++;
        echo "Migrated Site ID {$site['id']} ('{$site['name']}') to scoped matrix (" . count($matrix) . " terms).\n";
    }

    echo "Update v66 completed successfully. Migrated $migratedCount site(s).\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
