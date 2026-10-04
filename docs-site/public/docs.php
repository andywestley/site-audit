<?php
/**
 * Site Audit - Documentation Reader
 */

require_once __DIR__ . '/../src/MarkdownRenderer.php';

use App\Docs\MarkdownRenderer;

// 1. Discover all documentation chapters
$contentDir = __DIR__ . '/../content';
$files = glob($contentDir . '/*.md');
sort($files);

$chapters = [];
foreach ($files as $file) {
    $slug = basename($file, '.md');
    // Extract title from filename (e.g. 01-introduction -> Introduction)
    $cleanName = preg_replace('/^\d+\-/', '', $slug);
    $title = ucwords(str_replace(['-', '_'], ' ', $cleanName));

    // Peek first H1 in file if present
    $firstLine = fgets(fopen($file, 'r'));
    if ($firstLine && preg_match('/^#\s+(.+)$/', trim($firstLine), $m)) {
        $title = trim($m[1]);
    }

    $chapters[$slug] = [
        'file' => $file,
        'title' => $title,
        'slug' => $slug
    ];
}

// 2. Determine active chapter
$activeSlug = $_GET['page'] ?? array_key_first($chapters);
if (!isset($chapters[$activeSlug])) {
    $activeSlug = array_key_first($chapters);
}

$activeChapter = $chapters[$activeSlug];
$markdown = file_get_contents($activeChapter['file']);

$renderer = new MarkdownRenderer();
$contentHtml = $renderer->render($markdown);
$headings = $renderer->extractHeadings($markdown);

// Navigation (Prev/Next)
$slugs = array_keys($chapters);
$currentIndex = array_search($activeSlug, $slugs);
$prevSlug = ($currentIndex > 0) ? $slugs[$currentIndex - 1] : null;
$nextSlug = ($currentIndex < count($slugs) - 1) ? $slugs[$currentIndex + 1] : null;
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($activeChapter['title']) ?> — Site Audit Documentation</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

    <!-- Header Navigation -->
    <nav class="navbar navbar-expand-lg border-bottom sticky-top bg-body shadow-sm">
        <div class="container-fluid px-lg-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
                <i class="bi bi-shield-check text-primary fs-3"></i>
                <span class="fw-bold">Site Audit</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill small">Docs</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navDocs">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navDocs">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                    <li class="nav-item"><a class="nav-link" href="index.php"><i class="bi bi-house me-1"></i> Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="index.php#engines">8 Engines</a></li>
                    <li class="nav-item"><a class="nav-link" href="index.php#exports">Exports</a></li>
                    <li class="nav-item ms-lg-2">
                        <button class="btn btn-sm btn-outline-secondary rounded-circle" onclick="toggleTheme()" title="Toggle Dark/Light Mode">
                            <i id="theme-icon" class="bi bi-moon-stars-fill"></i>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Documentation Container -->
    <div class="container-fluid px-lg-4 my-4 flex-grow-1">
        <div class="row g-4">
            
            <!-- Left Sidebar Navigation -->
            <aside class="col-lg-3 col-xl-2 d-none d-lg-block">
                <div class="docs-sidebar">
                    <h6 class="text-uppercase small fw-bold text-muted mb-3 px-2">Documentation Guides</h6>
                    <nav class="nav flex-column gap-1">
                        <?php foreach ($chapters as $slug => $chap): ?>
                            <a class="docs-nav-link <?= $slug === $activeSlug ? 'active' : '' ?>" href="docs.php?page=<?= urlencode($slug) ?>">
                                <span><?= htmlspecialchars($chap['title']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>
            </aside>

            <!-- Main Documentation Content -->
            <main class="col-lg-6 col-xl-7 docs-content">
                <div class="p-lg-3">
                    <?= $contentHtml ?>

                    <!-- Prev / Next Navigation -->
                    <hr class="my-5 border-secondary opacity-25">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <?php if ($prevSlug): ?>
                            <a href="docs.php?page=<?= urlencode($prevSlug) ?>" class="btn btn-outline-secondary rounded-pill px-3">
                                <i class="bi bi-arrow-left me-1"></i> <?= htmlspecialchars($chapters[$prevSlug]['title']) ?>
                            </a>
                        <?php else: ?>
                            <div></div>
                        <?php endif; ?>

                        <?php if ($nextSlug): ?>
                            <a href="docs.php?page=<?= urlencode($nextSlug) ?>" class="btn btn-primary rounded-pill px-3">
                                <?= htmlspecialchars($chapters[$nextSlug]['title']) ?> <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </main>

            <!-- Right Sticky On-Page Table of Contents -->
            <aside class="col-lg-3 col-xl-3 d-none d-lg-block">
                <div class="docs-toc">
                    <h6 class="text-uppercase small fw-bold text-muted mb-2">On This Page</h6>
                    <?php if (!empty($headings)): ?>
                        <nav class="nav flex-column">
                            <?php foreach ($headings as $h): ?>
                                <a class="docs-toc-link ps-<?= ($h['level'] - 2) * 2 ?>" href="#<?= $h['slug'] ?>">
                                    <?= htmlspecialchars($h['title']) ?>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    <?php else: ?>
                        <p class="small text-muted mb-0">No section anchors.</p>
                    <?php endif; ?>
                </div>
            </aside>

        </div>
    </div>

    <!-- Footer -->
    <footer class="py-4 bg-body border-top mt-auto">
        <div class="container-fluid px-lg-4 text-center">
            <p class="small text-muted mb-0">Site Audit Documentation Portal &copy; <?= date('Y') ?></p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/app.js"></script>
</body>
</html>
