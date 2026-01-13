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
$sql = "SELECT DISTINCT message, code FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ? AND i.type='error' LIMIT 10";
$stmt = $pdo->prepare($sql);
$stmt->execute([$site_id]);
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

$complianceStatus = count($issues) === 0 ? "fully compliant" : "partially compliant";

// Prepare Data
$data = [
    'site_name' => $site['name'],
    'site_url' => $site['base_url'],
    'compliance_status' => $complianceStatus,
    'date_prepared' => date('j F Y'),
    'date_reviewed' => date('j F Y'),
    'date_tested' => date('j F Y'),
    'issues' => $issues
];

// Render
try {
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('statement.md', $data);

    header('Content-Type: text/markdown');
    header('Content-Disposition: attachment; filename="accessibility-statement-' . md5($site['name']) . '.md"');
    echo $content;

} catch (Exception $e) {
    die("Error generating statement: " . $e->getMessage());
}
