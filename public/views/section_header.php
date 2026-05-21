<?php
/**
 * Section Header Component.
 *
 * Standardized header branding and navigation for all site sections, 
 * including contextual colors and action buttons.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 * 
 * @var string      $view          (overview, issues, pages, journeys, heuristics, insights)
 * @var array       $site
 * @var string|null $title         (optional override)
 * @var string|null $subtitle      (optional override)
 * @var string|null $btnStyle      (light/dark)
 * @var string|null $rightContent  (HTML for the top right section next to branding)
 */

$engineBranding = [
    'overview' => [
        'bg' => 'bg-purple',
        'text' => 'text-white',
        'icon' => 'bi-speedometer2',
        'label' => 'Overview',
        'desc' => "A high-level summary of your site's accessibility health and progress over time."
    ],
    'pages' => [
        'bg' => 'bg-success',
        'text' => 'text-white',
        'icon' => 'bi-collection',
        'label' => 'Site Catalog',
        'desc' => 'A comprehensive list of all scanned pages and their multi-engine issue breakdown.'
    ],
    'issues' => [
        'bg' => 'bg-orange',
        'text' => 'text-white',
        'icon' => 'bi-exclamation-triangle',
        'label' => 'Issues',
        'desc' => 'Detailed breakdown of accessibility failures grouped by WCAG criteria.'
    ],
    'journeys' => [
        'bg' => 'bg-teal',
        'text' => 'text-white',
        'icon' => 'bi-diagram-3-fill',
        'label' => 'Journey accessibility',
        'desc' => 'Interactive flow analysis ensuring complex user tasks remain accessible.'
    ],
    'heuristics' => [
        'bg' => 'bg-warning',
        'text' => 'text-dark',
        'icon' => 'bi-robot',
        'label' => 'Heuristic accessibility',
        'desc' => 'Advanced interaction testing that identifies user experience friction and pattern failures.'
    ],
    'insights' => [
        'bg' => 'bg-dark',
        'text' => 'text-white',
        'icon' => 'bi-lightbulb',
        'label' => 'Lighthouse insights',
        'desc' => 'Optimisation, SEO, and performance audits that improve overall interaction hygiene.'
    ],
    'metadata' => [
        'bg' => 'bg-indigo',
        'text' => 'text-white',
        'icon' => 'bi-share',
        'label' => 'Metadata and social insights',
        'desc' => 'Analysis of Open Graph, Twitter cards, and semantic metadata for search and social sharing.'
    ],
    'content' => [
        'bg' => 'bg-purple',
        'text' => 'text-white',
        'icon' => 'bi-file-text',
        'label' => 'Content insights',
        'desc' => 'NLP-driven analysis of readability, sentiment, and language complexity across your site.'
    ],
    'static' => [
        'bg' => 'bg-danger',
        'text' => 'text-white',
        'icon' => 'bi-lightning-fill',
        'label' => 'Static accessibility',
        'desc' => 'Automated compliance scanning against static WCAG rules and accessibility best practices.'
    ],
    'settings' => [
        'bg' => 'bg-secondary',
        'text' => 'text-white',
        'icon' => 'bi-gear',
        'label' => 'Site Settings',
        'desc' => 'Configure site-wide parameters, compliance targets, and scan scheduling.'
    ],
    'values' => [
        'bg' => 'bg-pink',
        'text' => 'text-white',
        'icon' => 'bi-heart-fill',
        'label' => 'Brand Values',
        'desc' => 'NLP-driven analysis of how well your content aligns with defined brand values and personality.'
    ]
];

$b = $engineBranding[$view] ?? $engineBranding['overview'];
$headerTitle = $title ?? $b['label'];
$headerDesc = $subtitle ?? $b['desc'];
$headerBtnStyle = $btnStyle ?? ($b['text'] === 'text-white' ? 'light' : 'dark');

// Ensure site_id is available for site_header_buttons.php
$site_id = (int)$site['id'];
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm <?= $b['bg'] ?> <?= $b['text'] ?>">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3">
                            <i class="bi <?= $b['icon'] ?> fs-3"></i>
                        </div>
                        <div>
                            <div class="h3 mb-0"><?= htmlspecialchars($site['name'] ?? 'Site') ?></div>
                            <div class="small opacity-75 mb-1"><?= htmlspecialchars(getDisplayHostname($site['base_url'] ?? '')) ?></div>
                            <span class="badge bg-white bg-opacity-25 fw-normal <?= $b['text'] ?>">
                                Target: WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <?php if (isset($rightContent)): ?>
                            <?= $rightContent ?>
                        <?php else: ?>
                            <?php 
                            $btnStyle = $headerBtnStyle;
                            require __DIR__ . '/../includes/site_header_buttons.php'; 
                            ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="d-flex justify-content-between align-items-end mt-2">
                    <div>
                        <h2 class="h5 mb-1"><?= htmlspecialchars($headerTitle) ?></h2>
                        <p class="mb-0 opacity-75"><?= htmlspecialchars($headerDesc) ?></p>
                    </div>
                    <?php if (isset($bottomContent)): ?>
                        <div class="ms-3">
                            <?= $bottomContent ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
