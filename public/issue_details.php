<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$repo = new ReportRepository($db);

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) die("Page ID and Issue Code required");

// Fetch Page Info
$page = $repo->getPage($page_id);

if (!$page) die("Page not found");

// Fetch Issues
$issues = $repo->getIssueInstances($page_id, $code);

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
        
        <div class="card bg-light border-0 mb-3">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <div class="col-md">
                        <small class="text-muted fw-bold text-uppercase d-block mb-1">Page URL</small>
                        <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="text-break text-decoration-none fw-bold">
                            <?= htmlspecialchars($page['url']) ?> <i class="bi bi-box-arrow-up-right small ms-1"></i>
                        </a>
                    </div>
                    <?php if (!empty($firstIssue['wcag_criteria'])): ?>
                    <div class="col-md-auto mt-3 mt-md-0">
                        <small class="text-muted fw-bold text-uppercase me-2">Tags:</small>
                        <?php 
                            $tags = explode(',', $firstIssue['wcag_criteria']); 
                            foreach ($tags as $t) {
                                $t = trim($t);
                                if (empty($t)) continue;

                                $label = $t;
                                $badgeClass = 'bg-secondary';
                                
                                // Map to readable labels and colors
                                if (str_contains($t, 'wcag')) {
                                    $ver = str_contains($t, '21') ? '2.1' : (str_contains($t, '22') ? '2.2' : '2.0');
                                    if (str_ends_with($t, 'aaa')) { $label = "Level AAA"; $badgeClass = 'bg-primary'; }
                                    elseif (str_ends_with($t, 'aa')) { $label = "Level AA"; $badgeClass = 'bg-warning text-dark'; }
                                    elseif (str_ends_with($t, 'a')) { $label = "Level A"; $badgeClass = 'bg-danger'; }
                                } elseif ($t === 'best-practice') { $label = 'Best Practice'; $badgeClass = 'bg-success'; }
                                elseif ($t === 'section508') { $label = 'Section 508'; }
                                elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                
                                echo '<span class="badge ' . $badgeClass . ' me-1">' . htmlspecialchars($label) . '</span>';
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
