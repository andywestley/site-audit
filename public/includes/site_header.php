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
