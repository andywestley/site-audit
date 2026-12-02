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
    ['header' => 'Export & Reports Hub'],
    ['label' => 'Export Hub (All Formats)', 'href' => "/site/$site_id/export_wizard.php", 'icon' => 'bi-magic', 'class' => 'fw-bold text-primary'],
    ['divider' => true],
    ['header' => 'Statutory Statement (GOV.UK / EAA)'],
    ['label' => 'Web Statement (HTML)', 'href' => "/api/export_statement.php?id=$site_id&format=html", 'target' => '_blank', 'icon' => 'bi-browser-chrome'],
    ['label' => 'Markdown (.md)', 'href' => "/api/export_statement.php?id=$site_id&format=md&download=1", 'icon' => 'bi-markdown'],
    ['label' => 'Print PDF', 'href' => "javascript:ExportManager.start('statement', $site_id, 'pdf')", 'icon' => 'bi-file-earmark-pdf text-danger'],
    ['label' => 'Word (.docx)', 'href' => "javascript:ExportManager.start('statement', $site_id, 'word')", 'icon' => 'bi-file-earmark-word text-primary'],
    ['divider' => true],
    ['header' => 'Developer Remediation'],
    ['label' => 'Download Backlog (CSV/Excel)', 'href' => "/api/export_backlog.php?id=$site_id&format=csv", 'icon' => 'bi-file-earmark-spreadsheet text-success'],
    ['label' => 'Download Backlog (JSON)', 'href' => "/api/export_backlog.php?id=$site_id&format=json", 'target' => '_blank', 'icon' => 'bi-filetype-json text-info'],
    ['divider' => true],
    ['header' => 'Monitoring'],
    ['label' => 'Global Export Monitor', 'href' => "/monitor/exports.php", 'icon' => 'bi-speedometer2']
];

// Contextual overrides
if ($view === 'pages') {
    // Add Pages CSV to export
    $exports[] = ['divider' => true];
    $exports[] = ['header' => 'Page Catalog'];
    $exports[] = ['label' => 'Export Pages List (CSV)', 'href' => "/api/export_pages.php?site_id=$site_id", 'icon' => 'bi-file-earmark-text'];
} elseif ($view === 'journeys') {
    // Add "Add new journey" to top of actions
    array_unshift($actions, 
        ['label' => 'Add new journey', 'icon' => 'bi-plus-lg', 'href' => "/edit_journey.php?site_id=$site_id"],
        ['divider' => true]
    );
}
?>

<div class="d-flex gap-2">
    <!-- Reports & Exports Dropdown -->
    <div class="btn-group">
        <button type="button" class="btn btn-<?= $btnClass ?> dropdown-toggle d-flex align-items-center" data-bs-toggle="dropdown" aria-expanded="false" onclick="ExportManager.markSeen()">
            <i class="bi bi-file-earmark-arrow-down me-1"></i>Reports
            <span id="export-notification-badge" class="badge rounded-pill bg-danger ms-1" style="display: none; font-size: 0.6em;">!</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <?php foreach ($exports as $item): ?>
                <?php if (isset($item['divider'])): ?>
                    <li><hr class="dropdown-divider"></li>
                <?php elseif (isset($item['header'])): ?>
                    <li><span class="dropdown-header text-uppercase extra-small fw-bold"><?= $item['header'] ?></span></li>
                <?php else: ?>
                    <li>
                        <a class="dropdown-item <?= $item['class'] ?? '' ?>" 
                           href="<?= $item['href'] ?>" 
                           <?= isset($item['target']) ? 'target="' . $item['target'] . '"' : '' ?>>
                            <?php if (isset($item['icon'])): ?><i class="bi <?= $item['icon'] ?> me-2"></i><?php endif; ?>
                            <?= $item['label'] ?>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>

    <?php if ($showActions): ?>
        <!-- Actions Dropdown -->
        <div class="btn-group">
            <button type="button" class="btn btn-<?= $btnClass ?> dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-gear me-1"></i>Actions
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
