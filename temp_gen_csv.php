<?php
$siteId = 5;
$dbPath = __DIR__ . '/db/database.sqlite';
$db = new PDO("sqlite:$dbPath");

// 1. Counts by Code
$csvCode = "Source Type,Code,Count\n";
$stmt = $db->prepare("SELECT i.source_type, i.code, COUNT(*) as count FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ? GROUP BY i.source_type, i.code ORDER BY count DESC");
$stmt->execute([$siteId]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $csvCode .= "{$row['source_type']},{$row['code']},{$row['count']}\n";
}
file_put_contents('C:/Users/Andrew/.gemini/antigravity/brain/040ddcac-ab8f-4a1c-8429-d65880294156/heuristic_counts_by_code.csv', $csvCode);

// 2. Counts by Page
$csvPage = "URL,Count\n";
$stmt = $db->prepare("SELECT p.url, COUNT(*) as count FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ? GROUP BY p.url ORDER BY count DESC");
$stmt->execute([$siteId]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $csvPage .= "{$row['url']},{$row['count']}\n";
}
file_put_contents('C:/Users/Andrew/.gemini/antigravity/brain/040ddcac-ab8f-4a1c-8429-d65880294156/heuristic_counts_by_page.csv', $csvPage);

echo "CSV reports generated successfully.\n";
