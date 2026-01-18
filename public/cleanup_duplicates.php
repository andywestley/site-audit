<?php
// Enable Error Reporting for Debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ReportRepository.php';
require_once __DIR__ . '/includes/header.php';

use App\Database;

$site_id = $_GET['site_id'] ?? null;
if (!$site_id) die("Site ID required.");

// Simple check just to be safe (in prod should be authenticated)
?>
<div class="container mt-5">
    <h1>Database Cleanup</h1>
    <div class="alert alert-warning">
        This tool will search for pages with identical URLs in Site ID <?= htmlspecialchars($site_id) ?> and delete the duplicates, keeping the oldest valid entry. 
        Any issues associated with deleted pages will also be removed.
    </div>

    <?php
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        runCleanup($site_id);
    } else {
        echo '<form method="POST"><button type="submit" class="btn btn-danger btn-lg">Run Cleanup Now</button> <a href="site.php?id='.$site_id.'" class="btn btn-secondary">Cancel</a></form>';
    }
    ?>

</div>

<?php
function runCleanup($siteId) {
    try {
        $db = new Database(__DIR__ . '/../db/database.sqlite');
        $pdo = $db->getPdo();

        echo "<div class='card p-3 mt-3 bg-light font-monospace'>";
        echo "Starting Deduplication for Site $siteId...<br>";

        // 1. Find Duplicate URLs per Site
        $sql = "
            SELECT url, COUNT(*) as c, MIN(id) as keep_id, GROUP_CONCAT(id) as all_ids
            FROM pages 
            WHERE site_id = ?
            GROUP BY url 
            HAVING c > 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$siteId]);
        $dupes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($dupes)) {
            echo "<strong>No duplicate pages found. Your database is clean.</strong><br>";
        } else {
            echo "Found " . count($dupes) . " URLs with duplicates.<br>";
            $deletedPages = 0;
            $deletedIssues = 0;

            $pdo->beginTransaction();

            foreach ($dupes as $d) {
                $keepId = $d['keep_id'];
                $allIds = explode(',', $d['all_ids']);
                
                // Calculate which IDs to delete
                $deleteIds = array_diff($allIds, [$keepId]);
                
                if (empty($deleteIds)) continue;
                
                $inQuery = implode(',', $deleteIds);
                
                // Delete Issues linked to bad pages
                $deletedIssues += $pdo->exec("DELETE FROM issues WHERE page_id IN ($inQuery)");
                
                // Delete Bad Pages
                $deletedPages += $pdo->exec("DELETE FROM pages WHERE id IN ($inQuery)");
                
                echo "Fixed: " . htmlspecialchars($d['url']) . " (Removed " . count($deleteIds) . " copies)<br>";
            }

            $pdo->commit();
            echo "<hr><strong>Cleanup Complete.</strong><br>";
            echo "Deleted Pages: $deletedPages<br>";
            echo "Deleted Issues: $deletedIssues<br>";
            
            // Recalculate Snapshot immediately so dashboard updates
            $repo = new \App\ReportRepository($db);
            $repo->captureSiteSnapshot($siteId);
            echo "Snapshot recalculated.<br>";
        }

        echo "</div>";
        echo '<a href="site.php?id='.$siteId.'" class="btn btn-primary mt-3">Return to Dashboard</a>';

    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        echo "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}
?>
</body>
</html>
