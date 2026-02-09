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
                <li><a class="dropdown-item" href="edit_site.php?id=<?= $site_id ?>"><i class="bi bi-gear me-2"></i>Settings</a></li>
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
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>&format=html" target="_blank">Executive Summary (Web)</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>&format=md">Criteria Report (Markdown)</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header">Statement</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>" target="_blank"><i class="bi bi-eye me-2"></i>View Web Statement</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>&format=pdf" target="_blank"><i class="bi bi-file-earmark-pdf me-2"></i>Export as PDF</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>&format=word"><i class="bi bi-file-earmark-word me-2"></i>Export as Word</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header">Data</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>&format=csv"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Developer Data (CSV)</a></li>
            </ul>
        </div>
        
        <a href="/" class="btn btn-secondary ms-2">Back</a>
    </div>
</div>

<!-- SITE OVERVIEW HEADER (Shared) -->
<div class="row g-3 mb-4">
    <!-- Combined Score -->
    <div class="col-md-4">
        <div class="card h-100 shadow-sm border-0 bg-light">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Site Composite Score
                    <i class="bi bi-info-circle ms-1" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal"></i>
                </h6>
                <?php 
                    $uScore = $unifiedScore['score'];
                    $uClass = ($uScore !== null) ? ($uScore >= 80 ? 'text-success' : ($uScore >= 50 ? 'text-warning' : 'text-danger')) : 'text-secondary';
                ?>
                <div class="display-3 fw-bold my-1 <?= $uClass ?>"><?= $uScore ?? '--' ?></div>
                <div><span class="badge bg-secondary"><?= $unifiedScore['label'] ?></span></div>
            </div>
        </div>
    </div>
    
    <!-- Total Pages -->
    <div class="col-md-4">
        <div class="card h-100 shadow-sm border-0">
             <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Total Pages</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= $totalPages ?></div>
                <small class="text-muted">Crawled depth</small>
             </div>
        </div>
    </div>

    <!-- Total Journeys -->
    <div class="col-md-4">
        <div class="card h-100 shadow-sm border-0">
             <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Total Journeys</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= $journeySnapshot['total_pages'] ?? 0 ?></div>
                <small class="text-muted">Interactive flows</small>
             </div>
        </div>
    </div>
</div>

<!-- Navigation -->
<ul class="nav nav-pills mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $view === 'overview' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=overview">Overview</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'issues' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=issues">Static Issues</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'pages' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=pages">Static Pages</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'journeys' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=journeys"><i class="bi bi-diagram-3 me-2"></i>Interactive Journeys</a>
    </li>
</ul>
