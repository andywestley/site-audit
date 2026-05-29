<?php
/**
 * Database Maintenance Utility.
 *
 * Identifies and merges duplicate page records and pruning obsolete 
 * scan history.
 * 
 * @package Site Audit\UI\Admin
 * @author  Site Audit
 */
// Enable Error Reporting for Debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/includes/header.php';
// Autoload handles src/ classes via App namespace

use App\Database;
use App\Logger;

$site_id = $_GET['site_id'] ?? null;
$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
];

$reportRepo = new \App\ReportRepository($db);

if ($site_id) {
    $site = $reportRepo->getSite((int)$site_id);
    $siteName = $site ? $site['name'] : null;
    
    if ($siteName) {
        $breadcrumbs[] = ['label' => $siteName, 'url' => "site.php?id=$site_id"];
    } else {
        $breadcrumbs[] = ['label' => 'Admin Settings', 'url' => '/admin/index.php'];
    }
} else {
    $breadcrumbs[] = ['label' => 'Admin Settings', 'url' => '/admin/index.php'];
}
$breadcrumbs[] = ['label' => 'Database Maintenance'];

if (!$site_id) {
    // Show Site Selector if no ID provided
    $sites = $reportRepo->getAllSites();
    ?>
    <div class="container mt-5">
        <h1>Database Maintenance</h1>
        <div class="card">
            <div class="card-header">Select Site to Manage</div>
            <div class="card-body">
                <form method="get">
                    <div class="mb-3">
                        <label class="form-label">Choose Site</label>
                        <select name="site_id" class="form-select">
                            <?php foreach ($sites as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Manage Database</button>
                    <a href="/admin/index.php" class="btn btn-secondary">Back to Admin</a>
                </form>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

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
        } elseif (isset($_POST['action']) && $_POST['action'] === 'migrate_schema') {
            migrateSchema($site_id);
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
                                    $repo = new \App\ReportRepository($db);
                                    // Not filtering by source_type since legacy cleanup script queried all from site_stats_history
                                    $snaps = $db->getPdo()->prepare("SELECT * FROM site_stats_history WHERE site_id = ? ORDER BY recorded_at DESC");
                                    $snaps->execute([$site_id]);
                                    foreach ($snaps->fetchAll(PDO::FETCH_ASSOC) as $s): 
                                        $stats = $repo->calculateScore($s);
                                    ?>
                                    <tr>
                                        <td><input type="checkbox" name="snapshot_ids[]" value="<?= $s['id'] ?>"></td>
                                        <td><?= htmlspecialchars($s['recorded_at']) ?></td>
                                        <td><?= $stats['score'] ?></td>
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

        <!-- SCHEMA MIGRATION -->
        <div class="col-md-12 mt-4">
            <div class="card h-100 border-info">
                <div class="card-header bg-info text-white">One-Time Database Fix</div>
                <div class="card-body">
                    <h5 class="card-title">Prevent Future Duplicates</h5>
                    <p class="card-text">
                        This upgrade will modify the database structured to <strong>permanently prevent</strong> duplicate pages from being created. 
                        It adds a <code>UNIQUE</code> constraint to the pages table.
                    </p>
                    <div class="alert alert-light border">
                        <small><strong>Note:</strong> This will also remove any existing duplicates automatically.</small>
                    </div>
                    <form method="POST" onsubmit="return confirm('This will modify the database schema. Ensure you have a backup if possible. Continue?');">
                        <input type="hidden" name="action" value="migrate_schema">
                        <button type="submit" class="btn btn-info text-white">Run Database Migration</button>
                    </form>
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

    } catch (Exception $e) {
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
        $stmt = $pdo->prepare("DELETE FROM site_stats_history WHERE site_id = ? AND id IN ($placeholders)");
        
        // Merge siteId with ids for execution
        $params = array_merge([$siteId], $ids);
        $stmt->execute($params);
        
        echo "<div class='alert alert-success'>Successfully deleted " . $stmt->rowCount() . " snapshots.</div>";
        
    } catch (Exception $e) {
        echo "<div class='alert alert-danger'>Snapshot Deletion Error: " . $e->getMessage() . "</div>";
    }
}

function migrateSchema($siteId) {
    try {
        $logger = new Logger('migration.log');
        $logger->info("Starting schema migration for Site ID: $siteId");

        $db = new Database(__DIR__ . '/../db/database.sqlite');
        $pdo = $db->getPdo();
        // Force foreign keys
        $pdo->exec("PRAGMA foreign_keys = ON;");

        echo "<div class='card p-3 mt-3 bg-light font-monospace'>";
        echo "<strong>Starting Migration...</strong><br>";

        $pdo->beginTransaction();

        // 1. DEDUPLICATE FIRST
        echo "Step 1: Removing existing duplicates...<br>";
        $logger->info("Step 1: Analyzing duplicates...");
        $sql = "SELECT site_id, url, COUNT(*) as c, MIN(id) as keep_id, GROUP_CONCAT(id) as all_ids FROM pages GROUP BY site_id, url HAVING c > 1";
        $dupes = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        
        $deletedCount = 0;
        foreach ($dupes as $d) {
            $keepId = $d['keep_id'];
            $allIds = explode(',', $d['all_ids']);
            $deleteIds = array_diff($allIds, [$keepId]);
            if (!empty($deleteIds)) {
                $toDelete = implode(',', $deleteIds);
                $pdo->exec("DELETE FROM pages WHERE id IN ($toDelete)");
                $deletedCount += count($deleteIds);
            }
        }
        echo "Removed $deletedCount duplicate pages.<br>";
        $logger->info("Removed $deletedCount duplicate pages.");

        // 2. SCHEMA CHANGE
        echo "Step 2: Checking schema...<br>";
        $logger->info("Step 2: Altering schema...");
        
        // Rename existing
        $pdo->exec("ALTER TABLE pages RENAME TO pages_old");
        
        // Create New with UNIQUE
        $createSql = "
        CREATE TABLE pages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            url TEXT NOT NULL,
            status TEXT DEFAULT 'queued',
            last_checked DATETIME,
            FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE,
            UNIQUE(site_id, url)
        );";
        $pdo->exec($createSql);
        
        // Restore Data (explicit columns to avoid mismatch if old had issue_count)
        echo "Step 3: Restoring data...<br>";
        $pdo->exec("INSERT INTO pages (id, site_id, url, status, last_checked) 
                    SELECT id, site_id, url, status, last_checked FROM pages_old");
        
        // Drop Old
        $pdo->exec("DROP TABLE pages_old");
        
        $pdo->commit();
        $logger->info("Migration success. Transaction committed.");
        echo "<div class='alert alert-success mt-2'><strong>Success!</strong> Database has been upgraded to prevent duplicates.</div>";
        echo "</div>";

    } catch (\Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $msg = "Fatal Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine();
        if (isset($logger)) $logger->error($msg);
        echo "<div class='alert alert-danger'>" . htmlspecialchars($msg) . "</div>";
    }
}
?>
</body>
</html>
