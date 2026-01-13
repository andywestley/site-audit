<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $limit = (int) $_POST['worker_limit'];
    $delay = (int) $_POST['scan_delay'];
    $wcagLevel = $_POST['wcag_level'] ?? 'AA';
    $bestPractices = (int) ($_POST['include_best_practices'] ?? 0);

    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_limit', ?)")->execute([$limit]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('scan_delay', ?)")->execute([$delay]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('wcag_level', ?)")->execute([$wcagLevel]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('include_best_practices', ?)")->execute([$bestPractices]);
    $success = true;
}

// Fetch current
$settings = [];
$rows = $pdo->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
$settings = array_merge(['worker_limit' => 10, 'scan_delay' => 1, 'wcag_level' => 'AA', 'include_best_practices' => 1], $rows);

?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Worker Configuration</h5>
                </div>
                <div class="card-body">
                    <?php if ($success): ?>
                        <div class="alert alert-success">Settings saved successfully.</div>
                    <?php endif; ?>
                    
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label">Worker Batch Limit</label>
                            <input type="number" name="worker_limit" class="form-control" value="<?= $settings['worker_limit'] ?>" min="1" max="100">
                            <div class="form-text">Number of pages to process in one worker run (CLI).</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Scan Delay (seconds)</label>
                            <input type="number" name="scan_delay" class="form-control" value="<?= $settings['scan_delay'] ?>" min="0" max="10">
                            <div class="form-text">Pause between scans to prevent server overload.</div>
                        </div>
                        
                        <hr>
                        <h5>Scan Criteria</h5>
                        <div class="mb-3">
                            <label class="form-label">WCAG Level</label>
                            <select name="wcag_level" class="form-select">
                                <option value="AA" <?= ($settings['wcag_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>Level AA (Standard)</option>
                                <option value="AAA" <?= ($settings['wcag_level'] ?? 'AA') === 'AAA' ? 'selected' : '' ?>>Level AAA (Strict)</option>
                            </select>
                            <div class="form-text">Level AA is the standard for most public sector and commercial sites. Level AAA is the highest standard.</div>
                        </div>
                        
                        <div class="mb-3 form-check">
                            <input type="hidden" name="include_best_practices" value="0">
                            <input type="checkbox" name="include_best_practices" value="1" class="form-check-input" id="bpCheck" <?= ($settings['include_best_practices'] ?? 1) == 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="bpCheck">Include Best Practice Checks</label>
                            <div class="form-text">Checks for common usability and SEO issues that aren't strict WCAG failures (e.g., broken links, suspicious link text).</div>
                        </div>
                        <button type="submit" class="btn btn-primary">Save Settings</button>
                        <a href="/" class="btn btn-link">Cancel</a>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
