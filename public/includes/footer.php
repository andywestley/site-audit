<?php
/**
 * Shared UI Footer.
 *
 * Contains closing HTML tags, copyright information, and 
 * script inclusions for project-wide JS resources.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
?>
    </main>
    <footer class="bg-white border-top mt-5 py-3">
        <div class="container text-center text-muted">
            <small>
                Site Audit &copy; <?= date('Y') ?> &bull; 
                <a href="#" data-bs-toggle="modal" data-bs-target="#categoriesModal" class="text-decoration-none text-muted hover-primary">Categories Glossary</a> &bull;
                <a href="/cookie_policy.php" class="text-decoration-none text-muted hover-primary">Cookie Policy</a> &bull;
                <a href="https://github.com/andywestley/site-audit#readme" target="_blank" rel="noopener noreferrer" class="text-decoration-none text-muted hover-primary">Help &amp; Support</a>
            </small>
        </div>
    </footer>
    <?php include_once __DIR__ . '/categories_modal.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/js/table_sort.js"></script>
    <script src="/js/url_filter.js?v=<?= filemtime(__DIR__ . '/../js/url_filter.js') ?>"></script>
    <script src="/js/site_actions.js?v=<?= filemtime(__DIR__ . '/../js/site_actions.js') ?>"></script>
</body>
</html>
