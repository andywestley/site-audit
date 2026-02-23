<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center">
        <h1 class="mb-0 me-3"><?= htmlspecialchars($site['name']) ?></h1>
        <span class="badge bg-outline-secondary border text-secondary fw-normal">
            Target: WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?>
        </span>
    </div>
    
    <div>
        <!-- Actions Dropdown -->
        <div class="btn-group">
            <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                Actions
            </button>
            <ul class="dropdown-menu">
                <li><a class="dropdown-item" href="/site/<?= $site_id ?>/settings.php"><i class="bi bi-gear me-2"></i>Settings</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><button class="dropdown-item text-warning" id="queueScan"><i class="bi bi-arrow-clockwise me-2"></i>Request Manual Scan</button></li>
            </ul>
        </div>

        <!-- Export Dropdown -->
        <div class="btn-group ms-2">
            <button type="button" class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header">Reports</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=html" target="_blank">Executive Summary (Web)</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=md">Criteria Report (Markdown)</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header">Statement</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>" target="_blank"><i class="bi bi-eye me-2"></i>View Web Statement</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>&format=pdf" target="_blank"><i class="bi bi-file-earmark-pdf me-2"></i>Export as PDF</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>&format=word"><i class="bi bi-file-earmark-word me-2"></i>Export as Word</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header">Data</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=csv"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Developer Data (CSV)</a></li>
            </ul>
        </div>
        
        <a href="/" class="btn btn-secondary ms-2">Back</a>
    </div>
</div>

<!-- Navigation -->
<ul class="nav nav-pills mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $view === 'overview' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/">Overview</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'issues' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/issues/index.php">Issues</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'pages' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/pages/index.php">Pages</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-danger <?= $view === 'static' ? 'active bg-danger text-white' : '' ?>" href="/site/<?= $site_id ?>/static/index.php">Static</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-info <?= $view === 'journeys' ? 'active bg-info text-dark' : '' ?>" href="/site/<?= $site_id ?>/journeys/index.php">Journey</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-warning <?= $view === 'heuristics' ? 'active bg-warning text-dark' : '' ?>" href="/site/<?= $site_id ?>/heuristics/index.php">Heuristic</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-dark <?= $view === 'insights' ? 'active bg-dark text-white' : '' ?>" href="/site/<?= $site_id ?>/insights/index.php">Insights</a>
    </li>
</ul>
