<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) die("Page ID and Issue Code required");

// Fetch Page Info
$stmt = $pdo->prepare("SELECT p.*, s.name as site_name, s.id as site_id FROM pages p JOIN sites s ON p.site_id = s.id WHERE p.id = ?");
$stmt->execute([$page_id]);
$page = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$page) die("Page not found");

// Fetch Issues
$stmt = $pdo->prepare("SELECT * FROM issues WHERE page_id = ? AND code = ?");
$stmt->execute([$page_id, $code]);
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($issues) === 0) die("No issues found for this code.");

$firstIssue = $issues[0];
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="site.php?id=<?= $page['site_id'] ?>"><?= htmlspecialchars($page['site_name']) ?></a></li>
            <li class="breadcrumb-item"><a href="page.php?id=<?= $page['id'] ?>">Page Report</a></li>
            <li class="breadcrumb-item active" aria-current="page">Issue Details</li>
        </ol>
    </nav>

    <div class="mb-4">
        <h1 class="h3 mb-3"><?= htmlspecialchars($firstIssue['message']) ?></h1>
        
        <div class="card bg-light mb-3">
            <div class="card-body py-2">
                <div class="row align-items-center">
                    <div class="col-md-auto">
                        <small class="text-muted fw-bold text-uppercase me-2">Rule ID:</small>
                        <span class="badge bg-danger fs-6 font-monospace"><?= htmlspecialchars($code) ?></span>
                    </div>
                    <?php if (!empty($firstIssue['wcag_criteria'])): ?>
                    <div class="col-md-auto">
                        <small class="text-muted fw-bold text-uppercase me-2">Tags:</small>
                        <?php 
                            $tags = explode(',', $firstIssue['wcag_criteria']); 
                            foreach ($tags as $tag) {
                                $tag = trim($tag);
                                echo '<span class="badge bg-secondary me-1">' . htmlspecialchars($tag) . '</span>';
                            }
                        ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 mb-3">
             <a href="https://dequeuniversity.com/rules/axe/4.8/<?= htmlspecialchars($code) ?>" target="_blank" class="btn btn-info text-white">
                <i class="bi bi-info-circle"></i> Learn more at Deque University
            </a>
            <a href="view-source:<?= htmlspecialchars($page['url']) ?>" target="_blank" class="btn btn-outline-secondary">
                <i class="bi bi-code-slash"></i> View Page Source
            </a>
            <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="btn btn-outline-primary">
                <i class="bi bi-box-arrow-up-right"></i> Open Page
            </a>
        </div>
        
        <p class="text-muted">
            Found <strong><?= count($issues) ?></strong> instances on this page.
        </p>
    </div>

    <div class="card">
        <div class="card-header">Instances</div>
        <ul class="list-group list-group-flush">
            <?php foreach ($issues as $index => $issue): ?>
            <li class="list-group-item p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="card-title mb-0">Instance #<?= $index + 1 ?></h5>
                    <?php if (!empty($issue['line_number'])): ?>
                        <span class="badge bg-primary">Line <?= $issue['line_number'] ?></span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Line Unknown</span>
                    <?php endif; ?>
                </div>
                
                <?php if ($issue['context']): ?>
                    <div class="mb-3">
                        <label class="form-label text-muted small text-uppercase fw-bold">Code Snippet</label>
                        <pre class="bg-light p-3 border rounded"><code><?= htmlspecialchars($issue['context']) ?></code></pre>
                    </div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label text-muted small text-uppercase fw-bold">Selector</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" value="<?= htmlspecialchars($issue['selector']) ?>" readonly>
                    </div>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
