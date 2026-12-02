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
require_once __DIR__ . '/../includes/init.php';
$auth = getAuth();
$auth->requireLogin();

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Scan queue monitor', 'url' => '/monitor/index.php'],
    ['label' => 'Completed Jobs']
];

require_once __DIR__ . '/../includes/header.php'; 

$stmtSites = $db->getPdo()->query("SELECT id, name FROM sites ORDER BY name ASC");
$allSites = $stmtSites ? $stmtSites->fetchAll(PDO::FETCH_ASSOC) : [];
?>
<script src="/js/monitor_shared.js?v=<?= filemtime(__DIR__ . '/../js/monitor_shared.js') ?>"></script>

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
    
    <?php require_once __DIR__ . '/../includes/monitor_nav.php'; ?>

    <!-- Compact Status Banner -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="p-2 bg-dark text-white rounded border border-secondary text-center">
                <small class="text-white-50 d-block" style="font-size:0.75rem;">QUEUE DEPTH</small>
                <strong class="fs-5" id="queueCount">-</strong>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 bg-dark text-white rounded border border-secondary text-center">
                <small class="text-info d-block" style="font-size:0.75rem;">INSTANCE WORKERS</small>
                <strong class="fs-5 text-white" id="workerCountDisplay">-</strong> <small class="text-white-50" id="workerLimitDisplay">/ -</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 bg-dark text-white rounded border border-secondary text-center">
                <small class="text-warning d-block" style="font-size:0.75rem;">NEXT CRON PULSE</small>
                <strong class="fs-5 text-warning" id="cronCountdownDisplay">--:--</strong>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 bg-dark text-white rounded border border-secondary text-center">
                <small class="text-success d-block" style="font-size:0.75rem;">WORKER RAM</small>
                <strong class="fs-5 text-success" id="instanceRamDisplay">0 MB</strong>
            </div>
        </div>
    </div>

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
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <select id="filterSuccess" class="form-select form-select-sm w-auto" onchange="applyFilters()" aria-label="Filter by result">
                                <option value="">All Results</option>
                                <option value="1">Success</option>
                                <option value="0">Failed</option>
                            </select>

                            <!-- Site Filter Dropdown with Custom Multi-Site Selection -->
                            <div class="dropdown">
                                <button class="btn btn-outline-secondary btn-sm dropdown-toggle d-flex align-items-center gap-1" type="button" id="siteFilterBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                    <i class="bi bi-globe2"></i>
                                    <span id="siteFilterBtnLabel">All Sites</span>
                                    <span class="badge bg-primary rounded-pill ms-1 d-none" id="siteFilterCountBadge">0</span>
                                </button>
                                <div class="dropdown-menu dropdown-menu-start p-3 shadow" style="min-width: 280px; max-width: 360px;" aria-labelledby="siteFilterBtn">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h6 class="dropdown-header p-0 mb-0 text-dark fw-bold">Filter by Site</h6>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none me-2" onclick="selectAllSites(true)">Select All</button>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" onclick="selectAllSites(false)">Clear</button>
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <input type="text" class="form-control form-control-sm" id="siteSearchInput" placeholder="Search sites..." onkeyup="filterSiteCheckboxes(this.value)">
                                    </div>
                                    <div class="overflow-auto border rounded p-2 bg-light mb-2" style="max-height: 220px;" id="siteCheckboxesContainer">
                                        <?php if (empty($allSites)): ?>
                                            <div class="text-muted small p-1">No sites configured</div>
                                        <?php else: ?>
                                            <?php foreach ($allSites as $s): ?>
                                                <div class="form-check site-check-item">
                                                    <input class="form-check-input site-filter-check" type="checkbox" value="<?= $s['id'] ?>" id="site_check_<?= $s['id'] ?>" data-name="<?= htmlspecialchars(strtolower($s['name'])) ?>" onchange="onSiteSelectionChanged()">
                                                    <label class="form-check-label text-break small user-select-none" for="site_check_<?= $s['id'] ?>">
                                                        <?= htmlspecialchars($s['name']) ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="resetSiteFilter()">Reset (All)</button>
                                        <button type="button" class="btn btn-primary btn-sm" onclick="applySiteFilterAndClose()">Apply Filter</button>
                                    </div>
                                </div>
                            </div>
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
        let selectedSiteIds = new Set();
        let isSelectionActive = false;

        // Site Filter UI Handlers
        function onSiteSelectionChanged() {
            updateSiteFilterLabel();
        }

        function updateSiteFilterLabel() {
            const checked = document.querySelectorAll('.site-filter-check:checked');
            const label = document.getElementById('siteFilterBtnLabel');
            const badge = document.getElementById('siteFilterCountBadge');
            
            if (checked.length === 0) {
                label.innerText = 'All Sites';
                badge.classList.add('d-none');
            } else if (checked.length === 1) {
                const labelText = checked[0].closest('.site-check-item').querySelector('label').innerText.trim();
                label.innerText = labelText.length > 18 ? labelText.substring(0, 16) + '...' : labelText;
                badge.innerText = '1';
                badge.classList.remove('d-none');
            } else {
                label.innerText = `${checked.length} Sites`;
                badge.innerText = checked.length;
                badge.classList.remove('d-none');
            }
        }

        function filterSiteCheckboxes(query) {
            const q = (query || '').toLowerCase().trim();
            document.querySelectorAll('.site-check-item').forEach(item => {
                const name = item.querySelector('.site-filter-check').getAttribute('data-name') || '';
                item.style.display = name.includes(q) ? '' : 'none';
            });
        }

        function selectAllSites(selectAll) {
            document.querySelectorAll('.site-filter-check').forEach(cb => {
                if (cb.closest('.site-check-item').style.display !== 'none') {
                    cb.checked = selectAll;
                }
            });
            updateSiteFilterLabel();
        }

        function resetSiteFilter() {
            document.querySelectorAll('.site-filter-check').forEach(cb => cb.checked = false);
            const searchInput = document.getElementById('siteSearchInput');
            if (searchInput) searchInput.value = '';
            filterSiteCheckboxes('');
            updateSiteFilterLabel();
            applySiteFilterAndClose();
        }

        function applySiteFilterAndClose() {
            const checked = document.querySelectorAll('.site-filter-check:checked');
            selectedSiteIds.clear();
            checked.forEach(cb => selectedSiteIds.add(cb.value));
            
            const dropdownEl = document.getElementById('siteFilterBtn');
            if (dropdownEl && typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
                const bsDropdown = bootstrap.Dropdown.getInstance(dropdownEl);
                if (bsDropdown) bsDropdown.hide();
            }
            
            applyFilters();
        }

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

            if (selectedSiteIds.size > 0) {
                params.append('site_ids', Array.from(selectedSiteIds).join(','));
            }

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
                const match = job.message ? job.message.match(/Mem:\s*([\d.]+)\s*MB/i) : null;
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
                        <td class="align-middle pe-3"><small class="text-nowrap" title="UTC: ${job.created_at}">${typeof formatLocalDateTime === 'function' ? formatLocalDateTime(job.created_at) : job.created_at}</small></td>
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
            // Check URL parameters for site_id or site_ids on page load
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('site_ids') || urlParams.has('site_id')) {
                const rawIds = (urlParams.get('site_ids') || urlParams.get('site_id') || '').split(',');
                rawIds.forEach(id => {
                    id = id.trim();
                    if (id) {
                        const cb = document.getElementById('site_check_' + id);
                        if (cb) {
                            cb.checked = true;
                            selectedSiteIds.add(id);
                        }
                    }
                });
                updateSiteFilterLabel();
            }

            loadTableData();
            // Start silent polling for table updates if not selecting
            setInterval(() => {
                if (!isSelectionActive) loadTableData();
            }, 5000);
        });

    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
