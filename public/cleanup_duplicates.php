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
    // Handle Actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['action']) && $_POST['action'] === 'cleanup_pages') {
            runCleanup($site_id);
        } elseif (isset($_POST['action']) && $_POST['action'] === 'delete_snapshots') {
            deleteSnapshots($site_id, $_POST['snapshot_ids'] ?? []);
        }
    }
    ?>

    <div class="row">
        <!-- PAGE CLEANUP -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-danger text-white">Duplicate Page Cleanup</div>
                <div class="card-body">
                    <p>Search for pages with identical URLs and delete duplicates, keeping the oldest valid entry.</p>
                    <form method="POST">
                        <input type="hidden" name="action" value="cleanup_pages">
                        <button type="submit" class="btn btn-danger w-100">Run Page Cleanup</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- HISTORY CLEANUP -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-secondary text-white">History / Snapshot Pruning</div>
                <div class="card-body">
                    <p>Delete old or incorrect snapshots to clean up the Performance Trend chart.</p>
                    
                    <form method="POST" onsubmit="return confirm('Delete selected snapshots?');">
                        <input type="hidden" name="action" value="delete_snapshots">
                        <div style="max-height: 300px; overflow-y: auto;" class="border rounded mb-3">
                            <table class="table table-sm table-striped mb-0">
                                <thead style="position: sticky; top: 0; background: white;">
                                    <tr>
                                        <th width="30"><input type="checkbox" onclick="toggleAll(this)"></th>
                                        <th>Date</th>
                                        <th>Score</th>
                                        <th>Pages</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $db = new Database(__DIR__ . '/../db/database.sqlite');
                                    $snaps = $db->getPdo()->prepare("SELECT * FROM snapshots WHERE site_id = ? ORDER BY created_at DESC");
                                    $snaps->execute([$site_id]);
                                    foreach ($snaps->fetchAll(PDO::FETCH_ASSOC) as $s): 
                                    ?>
                                    <tr>
                                        <td><input type="checkbox" name="snapshot_ids[]" value="<?= $s['id'] ?>"></td>
                                        <td><?= htmlspecialchars($s['created_at']) ?></td>
                                        <td><?= $s['accessibility_score'] ?></td>
                                        <td><?= $s['total_pages'] ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <button type="submit" class="btn btn-warning w-100">Delete Selected Snapshots</button>
                    </form>
                    <script>
                        function toggleAll(source) {
                            checkboxes = document.getElementsByName('snapshot_ids[]');
                            for(var i=0, n=checkboxes.length;i<n;i++) {
                                checkboxes[i].checked = source.checked;
                            }
                        }
                    </script>
                </div>
            </div>
        </div>
    </div>
    
    <div class="mt-4 text-center">
         <a href="site.php?id=<?= $site_id ?>" class="btn btn-secondary">Return to Dashboard</a>
    </div>

    <?php 
    // Separator for Output
    if ($_SERVER['REQUEST_METHOD'] === 'POST') echo "<hr>";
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

        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        echo "<div class='alert alert-danger'>Page Cleanup Error: " . $e->getMessage() . "</div>";
    }
}

function deleteSnapshots($siteId, $ids) {
    if (empty($ids)) return;
    try {
        $db = new Database(__DIR__ . '/../db/database.sqlite');
        $pdo = $db->getPdo();
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("DELETE FROM snapshots WHERE site_id = ? AND id IN ($placeholders)");
        
        // Merge siteId with ids for execution
        $params = array_merge([$siteId], $ids);
        $stmt->execute($params);
        
        echo "<div class='alert alert-success'>Successfully deleted " . $stmt->rowCount() . " snapshots.</div>";
        
    } catch (Exception $e) {
        echo "<div class='alert alert-danger'>Snapshot Deletion Error: " . $e->getMessage() . "</div>";
    }
}
?>
</body>
</html>
