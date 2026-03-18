<?php
// Migration v49: Fix legacy Brand Value data (restore category names in issues)
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    // 1. Fetch all sites with values enabled to get dictionaries
    $stmt = $pdo->query("SELECT id, values_dictionary FROM sites WHERE values_dictionary IS NOT NULL");
    $sites = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalFixed = 0;
    foreach ($sites as $site) {
        $siteId = $site['id'];
        $dictionary = json_decode($site['values_dictionary'], true);
        if (!is_array($dictionary)) continue;

        // Reverse dictionary: keyword -> category
        $keywordMap = [];
        foreach ($dictionary as $cat => $entry) {
            $keywords = is_array($entry) ? ($entry['keywords'] ?? []) : $entry;
            foreach ($keywords as $kw) {
                // We use the same cleanup as the scanner (hyphens for spaces in lookups? No, scanner looks for exact keywords)
                $keywordMap[strtolower($kw)] = $cat;
            }
        }

        // 2. Fix Issues with "Value" placeholder or incorrect codes
        $stmtIssues = $pdo->prepare("
            SELECT id, message 
            FROM issues 
            WHERE source_type = 'values' 
              AND (code = 'brand-value-value' OR message LIKE '%Value (%') 
              AND page_id IN (SELECT id FROM pages WHERE site_id = ?)
        ");
        $stmtIssues->execute([$siteId]);
        $issues = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);

        foreach ($issues as $issue) {
            // Extract match from message: Resonates with Brand Value: Value ("service")
            if (preg_match('/\("([^"]+)"\)/', $issue['message'], $m)) {
                $match = strtolower($m[1]);
                if (isset($keywordMap[$match])) {
                    $category = $keywordMap[$match];
                    $newCode = 'brand-value-' . preg_replace('/\s+/', '-', strtolower($category));
                    $newMessage = "Resonates with Brand Value: $category (\"$match\")";
                    
                    $upd = $pdo->prepare("UPDATE issues SET code = ?, message = ? WHERE id = ?");
                    $upd->execute([$newCode, $newMessage, $issue['id']]);
                    $totalFixed++;
                }
            }
        }
    }

    echo "Migration v49 Complete. Fixed $totalFixed issue instances across " . count($sites) . " sites.\n";
} catch (Exception $e) {
    echo "Migration v49 Error: " . $e->getMessage() . "\n";
}
?>
