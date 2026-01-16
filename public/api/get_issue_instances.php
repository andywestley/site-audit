<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\ReportRepository;

header('Content-Type: text/html');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$repo = new ReportRepository($db);

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) {
    echo '<div class="alert alert-danger">Error: Page ID and Issue Code are required.</div>';
    exit;
}

$issues = $repo->getIssueInstances($page_id, $code);
$page = $repo->getPage($page_id);

if (count($issues) === 0) {
    echo '<div class="alert alert-info">No instances found for this issue on this page.</div>';
    exit;
}

// Render Content
?>
<div class="mb-3">
    <h5 class="d-flex align-items-center mb-3">
        <span class="badge bg-danger font-monospace me-2"><?= htmlspecialchars($code) ?></span>
        <?= htmlspecialchars($issues[0]['message']) ?>
    </h5>
    
    <div class="d-flex gap-2 mb-3">
        <a href="https://dequeuniversity.com/rules/axe/4.8/<?= htmlspecialchars($code) ?>" target="_blank" class="btn btn-sm btn-info text-white">
            <i class="bi bi-info-circle"></i> Deque University
        </a>
        <a href="view-source:<?= htmlspecialchars($page['url']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-code-slash"></i> View Source
        </a>
        <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-box-arrow-up-right"></i> Open Page
        </a>
    </div>
</div>

<div class="list-group list-group-flush border-top">
    <?php foreach ($issues as $index => $issue): ?>
    <div class="list-group-item px-0 py-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <strong>Instance #<?= $index + 1 ?></strong>
            <?php if (!empty($issue['line_number'])): ?>
                <span class="badge bg-light text-dark border">Line <?= $issue['line_number'] ?></span>
            <?php endif; ?>
        </div>
        
        <?php if ($issue['context']): ?>
            <div class="mb-2">
                <pre class="bg-light p-3 border rounded mb-0" style="white-space: pre-wrap;"><code><?= htmlspecialchars($issue['context']) ?></code></pre>
            </div>
        <?php endif; ?>

        <div class="input-group input-group-sm">
            <span class="input-group-text bg-white text-muted border-end-0">Selector</span>
            <input type="text" class="form-control font-monospace bg-white border-start-0 text-muted" value="<?= htmlspecialchars($issue['selector']) ?>" readonly onclick="this.select()">
        </div>
    </div>
    <?php endforeach; ?>
</div>
