<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\TemplateRenderer;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("Site ID required");

// Fetch Site
$stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$stmt->execute([$site_id]);
$site = $stmt->fetch();

// Fetch Issues
$sql = "
    SELECT 
        i.code as wcag_criteria,
        i.message as issue_description,
        count(distinct i.page_id) as affected_pages_count,
        CASE WHEN i.type = 'error' THEN 'Fail' ELSE 'Warning' END as status
    FROM issues i
    JOIN pages p ON i.page_id = p.id
    WHERE p.site_id = ?
    GROUP BY i.code, i.message
    ORDER BY status, i.code
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$site_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Prepare Data
$data = [
    'site_name' => $site['name'],
    'site_url' => $site['base_url'],
    'date' => date('Y-m-d'),
    'rows' => $rows
];

// Render
try {
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('compliance_report.md', $data);

    header('Content-Type: text/markdown');
    header('Content-Disposition: attachment; filename="compliance-report-' . md5($site['name']) . '.md"');
    echo $content;

} catch (Exception $e) {
    die("Error generating report: " . $e->getMessage());
}
