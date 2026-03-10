<?php
/**
 * @file site_header.php
 * @description Context-specific site header with navigation between overview, issues, pages, journeys, heuristics, and insights.
 * 
 * @package FourCore\UI\Partials
 * @author  FourCore
 */
?>
<!-- Navigation -->
<ul class="nav nav-pills mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $view === 'overview' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/">Overview</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'issues' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/issues/">Issues</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'pages' ? 'active' : '' ?>" href="/site/<?= $site_id ?>/pages/">Pages</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-danger <?= $view === 'static' ? 'active bg-danger text-white' : '' ?>" href="/site/<?= $site_id ?>/static/">Static accessibility</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-info <?= $view === 'journeys' ? 'active bg-info text-dark' : '' ?>" href="/site/<?= $site_id ?>/journeys/">Journey accessibility</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-warning <?= $view === 'heuristics' ? 'active bg-warning text-dark' : '' ?>" href="/site/<?= $site_id ?>/heuristics/">Heuristic accessibility</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-dark <?= $view === 'insights' ? 'active bg-dark text-white' : '' ?>" href="/site/<?= $site_id ?>/insights/">Lighthouse insights</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-white <?= $view === 'metadata' ? 'active bg-purple text-white' : '' ?>" style="color: #6f42c1 !important;" href="/site/<?= $site_id ?>/metadata/">Metadata and social insights</a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-primary <?= $view === 'content' ? 'active bg-primary text-white' : '' ?>" href="/site/<?= $site_id ?>/content/">Content insights</a>
    </li>
</ul>
