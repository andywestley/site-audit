<?php
/**
 * @file site_header_buttons.php
 * @description Shared button set for site headers. Provides context-aware actions like scanning, editing, and exporting data.
 * 
 * @package Site Audit\UI\Partials
 * @author  Site Audit
 * 
 * @var int    $site_id
 * @var string $view      (overview, issues, pages, journeys, etc.)
 * @var string $btnStyle  (default 'light', can be 'dark')
 */

$btnClass = $btnStyle ?? 'light';
$outlineClass = ($btnClass === 'light') ? 'outline-light' : 'outline-dark';

// Default Actions
$showActions = true;
$actions = [
    ['label' => 'Settings', 'icon' => 'bi-gear', 'href' => "/site/$site_id/settings.php"],
    ['divider' => true],
    ['label' => 'Rescan whole site', 'icon' => 'bi-arrow-clockwise', 'class' => 'text-warning queue-scan-btn', 'data-site-id' => $site_id]
];

if (isset($page_id) && (!isset($isJourney) || !$isJourney)) {
    $actions[] = ['divider' => true];
    $actions[] = [
        'label' => 'Rescan this page',
        'icon' => 'bi-arrow-repeat',
        'class' => 'text-primary rescan-page-btn',
        'data-page-id' => $page_id
    ];
}

if (!empty($rescan_page_ids) && is_array($rescan_page_ids)) {
    $count = count($rescan_page_ids);
    $actions[] = ['divider' => true];
    $actions[] = [
        'label' => "Rescan listed pages ($count)",
        'icon' => 'bi-arrow-repeat',
        'class' => 'text-primary rescan-pages-btn',
        'data-page-ids' => implode(',', array_map('intval', $rescan_page_ids)),
        'data-site-id' => $site_id
    ];
}

// Default Export Items
$exports = [
    ['header' => 'Reports'],
    ['label' => 'Executive Summary', 'href' => "/api/export_report.php?id=$site_id&format=html", 'target' => '_blank'],
    ['label' => 'Criteria Report', 'href' => "/api/export_report.php?id=$site_id&format=md"],
    ['divider' => true],
    ['header' => 'Website Audit'],
    ['label' => 'Audit Export Wizard', 'href' => "/site/$site_id/export_wizard.php", 'icon' => 'bi-magic'],
    ['divider' => true],
    ['header' => 'Compliance Statement'],
    ['label' => 'Web Statement (HTML)', 'href' => "javascript:ExportManager.start('statement', $site_id, 'html')"],
    ['label' => 'PDF Export', 'href' => "javascript:ExportManager.start('statement', $site_id, 'pdf')"],
    ['label' => 'Word Export', 'href' => "javascript:ExportManager.start('statement', $site_id, 'word')"],
    ['divider' => true],
    ['header' => 'Data'],
    ['label' => 'Developer CSV', 'href' => "/api/export_report.php?id=$site_id&format=csv"]
];

// Contextual overrides
if ($view === 'pages') {
    $showActions = false;
    // Add Pages CSV to export
    $exports[] = ['divider' => true];
    $exports[] = ['header' => 'Listings'];
    $exports[] = ['label' => 'Export Pages List (CSV)', 'href' => "/api/export_pages.php?site_id=$site_id"];
} elseif ($view === 'journeys') {
    // Add "Add new journey" to top of actions
    array_unshift($actions, 
        ['label' => 'Add new journey', 'icon' => 'bi-plus-lg', 'href' => "/edit_journey.php?site_id=$site_id"],
        ['divider' => true]
    );
}
?>

<div class="d-flex gap-2">
    <?php if ($showActions): ?>
        <!-- Actions Dropdown -->
        <div class="btn-group">
            <button type="button" class="btn btn-<?= $btnClass ?> dropdown-toggle" data-bs-toggle="dropdown">
                Actions
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <?php foreach ($actions as $item): ?>
                    <?php if (isset($item['divider'])): ?>
                        <li><hr class="dropdown-divider"></li>
                    <?php elseif (isset($item['header'])): ?>
                        <li><span class="dropdown-header"><?= $item['header'] ?></span></li>
                    <?php else: ?>
                        <li>
                            <<?= isset($item['href']) ? 'a' : 'button' ?> 
                                <?= !isset($item['href']) ? 'type="button"' : '' ?>
                                class="dropdown-item <?= $item['class'] ?? '' ?>" 
                                <?= isset($item['href']) ? 'href="' . $item['href'] . '"' : '' ?>
                                <?= isset($item['id']) ? 'id="' . $item['id'] . '"' : '' ?>
                                <?= isset($item['target']) ? 'target="' . $item['target'] . '"' : '' ?>
                                <?= isset($item['data-site-id']) ? 'data-site-id="' . $item['data-site-id'] . '"' : '' ?>
                                <?= isset($item['data-page-id']) ? 'data-page-id="' . $item['data-page-id'] . '"' : '' ?>
                                <?= isset($item['data-page-ids']) ? 'data-page-ids="' . $item['data-page-ids'] . '"' : '' ?>
                            >
                                <?php if (isset($item['icon'])): ?><i class="bi <?= $item['icon'] ?> me-2"></i><?php endif; ?>
                                <?= $item['label'] ?>
                            </<?= isset($item['href']) ? 'a' : 'button' ?>>
                        </li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>
