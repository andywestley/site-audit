<?php
/**
 * @file site_header_buttons.php
 * @description Shared button set for site headers. Provides context-aware actions like scanning, editing, and exporting data.
 * 
 * @package FourCore\UI\Partials
 * @author  FourCore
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
    ['label' => 'Request Manual Scan', 'icon' => 'bi-arrow-clockwise', 'class' => 'text-warning queue-scan-btn', 'data-site-id' => $site_id]
];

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
                        <li><h6 class="dropdown-header"><?= $item['header'] ?></h6></li>
                    <?php else: ?>
                        <li>
                            <<?= isset($item['href']) ? 'a' : 'button' ?> 
                                class="dropdown-item <?= $item['class'] ?? '' ?>" 
                                <?= isset($item['href']) ? 'href="' . $item['href'] . '"' : '' ?>
                                <?= isset($item['id']) ? 'id="' . $item['id'] . '"' : '' ?>
                                <?= isset($item['target']) ? 'target="' . $item['target'] . '"' : '' ?>
                                <?= isset($item['data-site-id']) ? 'data-site-id="' . $item['data-site-id'] . '"' : '' ?>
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

    <!-- Export Dropdown -->
    <div class="btn-group">
        <button type="button" class="btn btn-<?= $outlineClass ?> dropdown-toggle" data-bs-toggle="dropdown">
            Export
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <?php foreach ($exports as $item): ?>
                <?php if (isset($item['divider'])): ?>
                    <li><hr class="dropdown-divider"></li>
                <?php elseif (isset($item['header'])): ?>
                    <li><h6 class="dropdown-header"><?= $item['header'] ?></h6></li>
                <?php else: ?>
                    <li>
                        <a class="dropdown-item <?= $item['class'] ?? '' ?>" 
                           href="<?= $item['href'] ?? '#' ?>" 
                           <?= isset($item['id']) ? 'id="' . $item['id'] . '"' : '' ?>
                           <?= isset($item['target']) ? 'target="' . $item['target'] . '"' : '' ?>
                        >
                            <?php if (isset($item['icon'])): ?><i class="bi <?= $item['icon'] ?> me-2"></i><?php endif; ?>
                            <?= $item['label'] ?>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
