    </main>
    <footer class="bg-white border-top mt-5 py-3">
        <div class="container text-center text-muted">
            <small>Accessibility Analyser &copy; <?= date('Y') ?></small>
        </div>
    </footer>
    <!-- UNIFIED SNIPPET MODAL -->
    <div class="modal fade" id="snippetModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Violation Instances</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="snippetModalBody">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 text-muted">Fetching source code...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/logger.js"></script>
    <script>
        // Global Snippet Viewer Function
        function showIssueInstances(pageId, code) {
            const modalEl = document.getElementById('snippetModal');
            const modalBody = document.getElementById('snippetModalBody');
            const modal = new bootstrap.Modal(modalEl);
            
            // Show modal with loading state
            modal.show();
            modalBody.innerHTML = `
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2 text-muted">Fetching source code...</p>
                </div>
            `;

            // Fetch Content
            fetch(`api/get_issue_instances.php?page_id=${pageId}&code=${encodeURIComponent(code)}`)
                .then(response => response.text())
                .then(html => {
                    modalBody.innerHTML = html;
                })
                .catch(err => {
                    console.error(err);
                    modalBody.innerHTML = `<div class="alert alert-danger">Failed to load content: ${err.message}</div>`;
                });
            
            return false; // Prevent default link behavior
        }
    </script>
</body>
</html>
