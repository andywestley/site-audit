<?php
/**
 * Completed Jobs History.
 *
 * Historical log of completed scans. Provides filtering, sorting, 
 * and database pruning tools for job history.
 * 
 * @package Site Audit\UI\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Scan queue monitor', 'url' => '/monitor/index.php'],
    ['label' => 'Completed Jobs']
];

require_once __DIR__ . '/../includes/header.php'; ?>
<script src="/js/monitor_shared.js"></script>

    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-dark text-white">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div class="d-flex align-items-center">
                            <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3 flex-shrink-0">
                                <i class="bi bi-clock-history fs-3"></i>
                            </div>
                            <div>
                                <h2 class="h3 mb-0">Completed Jobs History</h2>
                                <p class="mb-0 opacity-75">Historical log of all processed scans and their outcomes.</p>
                            </div>
                        </div>
                        <a href="/monitor/index.php" class="btn btn-outline-light btn-sm ms-auto ms-md-0">
                            <i class="bi bi-arrow-left me-1"></i> Back to Monitor
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php require_once __DIR__ . '/../includes/monitor_common_layout.php'; ?>

    <!-- Main Jobs Table -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span>Completed Jobs History</span>
                        <span class="badge bg-light text-dark border" id="pageIndicator">Page 1</span>
                        <span class="text-muted small ms-2" id="totalCountIndicator">0 total</span>
                    </div>
                    
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        
                        <!-- Filters -->
                        <div class="d-flex align-items-center gap-2">
                            <select id="filterSuccess" class="form-select form-select-sm w-auto" onchange="applyFilters()">
                                <option value="">All Results</option>
                                <option value="1">Success</option>
                                <option value="0">Failed</option>
                            </select>
                        </div>

                        <!-- Management Actions -->
                        <div class="d-flex align-items-center gap-2 border-start ps-3">
                            <div id="bulkActions" class="d-none me-2">
                                <button class="btn btn-outline-danger btn-sm" onclick="deleteSelected()">
                                    <i class="bi bi-trash"></i> Delete Selected (<span id="selectedCount">0</span>)
                                </button>
                            </div>
                            
                            <div class="dropdown">
                                <button class="btn btn-outline-warning btn-sm dropdown-toggle" type="button" id="pruneDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="bi bi-eraser"></i> Prune DB
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="pruneDropdown">
                                    <li><a class="dropdown-item text-danger" href="#" onclick="pruneJobs(7); return false;">Older than 7 days</a></li>
                                    <li><a class="dropdown-item text-danger" href="#" onclick="pruneJobs(30); return false;">Older than 30 days</a></li>
                                    <li><a class="dropdown-item text-danger" href="#" onclick="pruneJobs(90); return false;">Older than 90 days</a></li>
                                </ul>
                            </div>
                        </div>

                        <!-- Pagination Controls -->
                        <div class="d-flex align-items-center gap-2 border-start ps-3">
                            <select class="form-select form-select-sm w-auto" id="limitSelect" onchange="changeLimit(this.value)">
                                <option value="25">25 / page</option>
                                <option value="50" selected>50 / page</option>
                                <option value="100">100 / page</option>
                                <option value="250">250 / page</option>
                            </select>

                            <nav aria-label="Page navigation">
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item" id="liFirst">
                                        <button class="page-link" onclick="gotoPage(1)">&laquo;&laquo;</button>
                                    </li>
                                    <li class="page-item" id="liPrev">
                                        <button class="page-link" onclick="changePage(-1)">&laquo;</button>
                                    </li>
                                    <li class="page-item" id="liNext">
                                        <button class="page-link" onclick="changePage(1)">&raquo;</button>
                                    </li>
                                    <li class="page-item" id="liLast">
                                        <button class="page-link" onclick="gotoPage('last')">&raquo;&raquo;</button>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                        
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 40px;" class="ps-3"><input type="checkbox" id="selectAll" onclick="toggleSelectAll()"></th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="site_name">Site <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="url">URL/Journey <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="success">Result <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th>Memory</th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="duration_ms">Duration <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th class="pe-3"><a href="#" class="text-dark text-decoration-none sort-link" data-sort="created_at">Time <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                </tr>
                            </thead>
                            <tbody id="jobsTableBody">
                                <tr><td colspan="7" class="text-center py-4">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function updateStats() {
            fetch('/api/worker_stats.php')
                .then(response => response.json())
                .then(data => {
                    updateCommonStats(data);
                })
                .catch(err => {
                    if (typeof window.Logger !== 'undefined') window.Logger.error('Failed to poll shared status', { error: err.message });
                });
        }

        updateStats();
        setInterval(updateStats, 2000);
    </script>

    <!-- Detailed Table Logic Script -->
    <script>
        // Table State
        let currentPage = 1;
        let limit = 50;
        let sortField = 'created_at';
        let sortDir = 'DESC';
        let totalPages = 1;
        let selectedIds = new Set();
        let isSelectionActive = false;

        // Fetch Data
        function loadTableData() {
            if (isSelectionActive) return; // Prevent refresh if selecting

            const successFilter = document.getElementById('filterSuccess').value;
            const params = new URLSearchParams({
                page: currentPage,
                limit: limit,
                sort: sortField,
                dir: sortDir,
                success: successFilter
            });

            fetch('/api/jobs_list.php?' + params.toString())
                .then(res => res.json())
                .then(data => {
                    if (!data.success) {
                        if (typeof window.showToast !== 'undefined') window.showToast('Failed to load data: ' + data.error, 'danger');
                        return;
                    }
                    renderTable(data.data);
                    updatePagination(data.pagination);
                })
                .catch(err => {
                    if (typeof window.Logger !== 'undefined') window.Logger.error('Table load error', { error: err.message });
                });
        }

        function renderTable(jobs) {
            const tbody = document.getElementById('jobsTableBody');
            
            if (jobs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No jobs found matching criteria.</td></tr>';
                return;
            }

            tbody.innerHTML = jobs.map(job => {
                const label = formatDisplayUrl(job.display_url || job.url);
                
                let memLabel = '<span class="text-muted">-</span>';
                const match = job.message ? job.message.match(/\[Mem:\s*([\d.]+)\s*MB\]/i) : null;
                if (match) memLabel = `${match[1]} MB`;

                return `
                    <tr>
                        <td class="ps-3"><input type="checkbox" class="row-check form-check-input" value="${job.id}" onclick="toggleRow('${job.id}')"></td>
                        <td class="align-middle"><small>${job.site_name}</small></td>
                        <td class="align-middle text-wrap">
                            <a href="${job.link_url}" class="fw-medium text-decoration-none text-break" title="${job.url}">${label}</a>
                        </td>
                        <td class="align-middle">
                            ${job.success == 1 
                                ? '<span class="badge bg-success">Success</span>' 
                                : '<span class="badge bg-danger">Failed</span>'
                            }
                        </td>
                        <td class="align-middle">${memLabel}</td>
                        <td class="align-middle"><small class="text-muted">${job.duration}</small></td>
                        <td class="align-middle pe-3"><small class="text-nowrap">${job.created_at}</small></td>
                    </tr>
                `;
            }).join('');
            
            // Reapply existing selection state
            document.querySelectorAll('.row-check').forEach(cb => {
                if(selectedIds.has(cb.value)) cb.checked = true;
            });
            updateBulkUI();
        }

        // Pagination
        function updatePagination(pg) {
            totalPages = pg.total_pages || 1;
            document.getElementById('pageIndicator').innerText = `Page ${pg.current_page} of ${totalPages}`;
            document.getElementById('totalCountIndicator').innerText = `${pg.total_items} total`;

            document.getElementById('liFirst').classList.toggle('disabled', pg.current_page <= 1);
            document.getElementById('liPrev').classList.toggle('disabled', pg.current_page <= 1);
            document.getElementById('liNext').classList.toggle('disabled', pg.current_page >= totalPages);
            document.getElementById('liLast').classList.toggle('disabled', pg.current_page >= totalPages);
        }

        function changePage(delta) {
            currentPage += delta;
            if (currentPage < 1) currentPage = 1;
            if (currentPage > totalPages) currentPage = totalPages;
            clearSelection();
            loadTableData();
        }

        function gotoPage(page) {
            if (page === 'last') currentPage = totalPages;
            else currentPage = parseInt(page);
            clearSelection();
            loadTableData();
        }

        function changeLimit(newLimit) {
            limit = parseInt(newLimit);
            currentPage = 1;
            clearSelection();
            loadTableData();
        }

        function applyFilters() {
            currentPage = 1;
            clearSelection();
            loadTableData();
        }

        // Sorting
        document.querySelectorAll('.sort-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const field = this.dataset.sort;
                
                // Reset icons
                document.querySelectorAll('.sort-link i').forEach(i => {
                    i.className = 'bi bi-arrow-down-up small text-muted';
                });

                if (sortField === field) {
                    sortDir = sortDir === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    sortField = field;
                    sortDir = 'DESC'; // Default to newest first for history
                }

                // Update current icon
                const icon = this.querySelector('i');
                icon.className = sortDir === 'ASC' ? 'bi bi-arrow-up text-primary' : 'bi bi-arrow-down text-primary';

                currentPage = 1;
                clearSelection();
                loadTableData();
            });
        });

        // Selection & Bulk Actions
        function toggleSelectAll() {
            const master = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.row-check');
            
            checkboxes.forEach(cb => {
                cb.checked = master.checked;
                if (master.checked) selectedIds.add(cb.value);
                else selectedIds.delete(cb.value);
            });
            updateBulkUI();
        }

        function toggleRow(id) {
            const cb = document.querySelector(`.row-check[value="${id}"]`);
            if (cb.checked) selectedIds.add(id);
            else selectedIds.delete(id);
            
            // Check master if all are checked
            const checkboxes = document.querySelectorAll('.row-check');
            const allChecked = Array.from(checkboxes).every(c => c.checked);
            document.getElementById('selectAll').checked = allChecked && checkboxes.length > 0;
            
            updateBulkUI();
        }

        function clearSelection() {
            selectedIds.clear();
            document.getElementById('selectAll').checked = false;
            updateBulkUI();
        }

        function updateBulkUI() {
            isSelectionActive = selectedIds.size > 0;
            const bulkDiv = document.getElementById('bulkActions');
            const countSpan = document.getElementById('selectedCount');
            
            if (selectedIds.size > 0) {
                bulkDiv.classList.remove('d-none');
                countSpan.innerText = selectedIds.size;
            } else {
                bulkDiv.classList.add('d-none');
            }
        }

        function deleteSelected() {
            if (!confirm(`Are you sure you want to delete ${selectedIds.size} completed jobs from history?`)) return;

            fetch('/api/jobs_manage.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'delete',
                    ids: Array.from(selectedIds)
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    clearSelection();
                    loadTableData(); // Refresh immediately
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                }
            })
            .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); });
        }

        function pruneJobs(days) {
            if (!confirm(`Are you sure you want to delete ALL jobs older than ${days} days from history?`)) return;

            // Calculate date YYYY-MM-DD HH:MM:SS
            const d = new Date();
            d.setDate(d.getDate() - days);
            const dateStr = d.toISOString().slice(0, 19).replace('T', ' ');

            fetch('/api/jobs_manage.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'prune',
                    date: dateStr
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast !== 'undefined') window.showToast(data.message, 'success');
                    clearSelection();
                    currentPage = 1;
                    loadTableData();
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                }
            })
            .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); });
        }

        // Initialize table
        document.addEventListener('DOMContentLoaded', () => {
            loadTableData();
            // Start silent polling for table updates if not selecting
            setInterval(() => {
                if (!isSelectionActive) loadTableData();
            }, 5000);
        });

    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
