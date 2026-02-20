<?php
require_once __DIR__ . '/../../vendor/autoload.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'System Monitor', 'url' => '/monitor/index.php'],
    ['label' => 'Completed Jobs']
];

require_once __DIR__ . '/../includes/header.php'; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Completed Jobs</h2>
        <a href="/monitor/index.php" class="btn btn-outline-secondary">&laquo; Back to Monitor</a>
    </div>
    
    <!-- Summary Cards -->
    <div class="row mb-4">
        <!-- 1. Worker Status -->
        <div class="col-lg-3 col-md-6">
            <div class="card text-white bg-secondary mb-3 h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Worker Status</span>
                    <a href="/admin_logs.php?log=worker" class="btn btn-sm btn-light text-dark" style="font-size: 0.7em;">Logs</a>
                </div>
                <div class="card-body">
                    <h5 class="card-title" id="workerStatus">-</h5>
                    <p class="card-text small" id="workerLastRun">Last seen: Never</p>
                </div>
            </div>
        </div>

        <!-- 2. Worker Queue -->
        <div class="col-lg-3 col-md-6">
            <div class="card text-white bg-primary mb-3 h-100">
                <div class="card-header">Worker Queue</div>
                <div class="card-body">
                    <h1 class="card-title display-4" id="queueCount">-</h1>
                    <p class="card-text small">Jobs waiting to be processed</p>
                </div>
            </div>
        </div>

        <!-- 3. Active Worker Job -->
        <div class="col-lg-3 col-md-6">
            <div class="card text-white bg-success mb-3 h-100">
                <div class="card-header">Active Worker Job</div>
                <div class="card-body">
                    <div id="activeJobContent">
                        <h5 class="card-title">Idle</h5>
                        <p class="card-text small">No job is currently being processed.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Discovery Crawler -->
        <div class="col-lg-3 col-md-6">
            <div class="card text-white bg-secondary mb-3 h-100" id="crawlerCard">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Discovery Crawler</span>
                    <a href="/admin_logs.php?log=crawler" class="btn btn-sm btn-light text-dark" style="font-size: 0.7em;">Logs</a>
                </div>
                <div class="card-body">
                    <h5 class="card-title" id="crawlerStatusBadge">Idle</h5>
                    <p class="card-text small" id="crawlerLastActive">Last activity: Never</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- System Resources -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-light">
                <div class="card-header py-2 d-flex justify-content-between align-items-center">
                    <strong>System Resources</strong>
                    <div>
                        <span class="badge bg-secondary" id="sysOs"><?php echo PHP_OS; ?></span>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="row g-0 text-center">
                        <div class="col-md-3 border-end py-3">
                            <div class="text-muted small mb-1">Load Average</div>
                            <h4 class="mb-0" id="sysLoad">-</h4>
                        </div>
                        <div class="col-md-3 border-end py-3">
                            <div class="text-muted small mb-1">System Memory</div>
                            <h4 class="mb-0" id="sysMem">-</h4>
                        </div>
                        <div class="col-md-3 border-end py-3">
                            <div class="text-muted small mb-1">Node Processes</div>
                            <h4 class="mb-0" id="sysNode">0</h4>
                        </div>
                        <div class="col-md-3 py-3" id="chromeProcCard">
                            <div class="text-muted small mb-1">Chrome Instances</div>
                            <h4 class="mb-0" id="sysChrome">0</h4>
                        </div>
                    </div>
                </div>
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

    <!-- Status Stats Shared Polling Script -->
    <script>
        // Shared logic from index.php
        function formatStatusTime(timestamp) {
            if (!timestamp || timestamp == 0) return 'Never';
            const now = Math.floor(Date.now() / 1000);
            const diff = now - timestamp;
            if (diff < 0) return 'Just now';
            if (diff < 60) return diff + 's ago';
            if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
            if (diff < 172800) return Math.floor(diff / 3600) + 'h ago';
            const date = new Date(timestamp * 1000);
            return date.toLocaleDateString([], {month: 'short', day: 'numeric'}) + ' ' + 
                   date.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
        }

        function updateSharedStats() {
            fetch(`/api/worker_stats.php`)
                .then(response => response.json())
                .then(data => {
                    const now = Math.floor(Date.now() / 1000);
                    const lastRun = data.worker_last_run ? parseInt(data.worker_last_run) : 0;
                    const diff = now - lastRun;
                    const statusEl = document.getElementById('workerStatus');
                    const lastRunEl = document.getElementById('workerLastRun');
                    
                    if (lastRun === 0) {
                        statusEl.innerText = 'Unknown';
                        statusEl.parentElement.parentElement.classList.replace('bg-success', 'bg-secondary');
                    } else if (diff < 90) { 
                        statusEl.innerText = 'Online';
                        statusEl.parentElement.parentElement.classList.replace('bg-secondary', 'bg-success');
                        lastRunEl.innerText = 'Last seen: ' + formatStatusTime(lastRun);
                    } else {
                        statusEl.innerText = 'Offline';
                        statusEl.parentElement.parentElement.classList.replace('bg-success', 'bg-danger');
                        lastRunEl.innerText = 'Last seen: ' + formatStatusTime(lastRun);
                    }

                    document.getElementById('queueCount').innerText = data.queued;

                    const activeContainer = document.getElementById('activeJobContent');
                    if (data.current_job) {
                        const isJourney = data.current_job.url.startsWith('JOURNEY:');
                        const displayUrl = data.current_job.display_url || data.current_job.url;
                        const label = isJourney ? `<span class="badge bg-info text-dark me-1">Journey</span>${displayUrl.replace('Journey: ', '')}` : displayUrl;
                        activeContainer.innerHTML = `
                            <h5 class="card-title blink">Processing...</h5>
                            <p class="card-text">
                                <strong>Site:</strong> ${data.current_job.site_name}<br>
                                <strong>Target:</strong> <a href="${data.current_job.link_url || '#'}" class="text-white">${label}</a>
                            </p>
                        `;
                    } else {
                        activeContainer.innerHTML = `<h5 class="card-title">Idle</h5><p class="card-text">No page is currently being processed.</p>`;
                    }

                    if (data.crawler_status) {
                        const cCardEl = document.getElementById('crawlerCard');
                        const cStatusEl = document.getElementById('crawlerStatusBadge');
                        const cLastEl = document.getElementById('crawlerLastActive');
                        const lastActive = data.crawler_status.last_active ? parseInt(data.crawler_status.last_active) : 0;
                        const isRecentlyActive = (now - lastActive) < 300; 
                        if (data.crawler_status.running && isRecentlyActive) {
                            cStatusEl.innerText = 'Running';
                            cCardEl.classList.replace('bg-secondary', 'bg-success');
                        } else {
                            cStatusEl.innerText = 'Idle';
                            cCardEl.classList.replace('bg-success', 'bg-secondary');
                        }
                        cLastEl.innerText = 'Last activity: ' + formatStatusTime(lastActive);
                    } 

                    if (data.system_stats) {
                        const stats = data.system_stats;
                        document.getElementById('sysLoad').innerText = stats.load || 'N/A';
                        document.getElementById('sysMem').innerText = stats.memory || 'N/A';
                        document.getElementById('sysNode').innerText = stats.node_procs;
                        document.getElementById('sysChrome').innerText = stats.chrome_procs;
                        const chromeCard = document.getElementById('chromeProcCard');
                        chromeCard.classList.remove('bg-info', 'bg-danger', 'bg-secondary');
                        if (stats.chrome_procs > 20) chromeCard.classList.add('bg-danger');
                        else if (stats.chrome_procs > 5) chromeCard.classList.add('bg-info');
                        else chromeCard.classList.add('bg-secondary');
                    }
                })
                .catch(err => console.error('Failed to poll shared status', err));
        }

        updateSharedStats();
        setInterval(updateSharedStats, 2000);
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
                        alert('Failed to load data: ' + data.error);
                        return;
                    }
                    renderTable(data.data);
                    updatePagination(data.pagination);
                })
                .catch(err => console.error('Table load error:', err));
        }

        function renderTable(jobs) {
            const tbody = document.getElementById('jobsTableBody');
            
            if (jobs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No jobs found matching criteria.</td></tr>';
                return;
            }

            tbody.innerHTML = jobs.map(job => {
                const isJourney = job.url.startsWith('JOURNEY:');
                const displayUrl = job.display_url || job.url;
                const label = isJourney ? `<span class="badge bg-info text-dark me-1">Journey</span>${displayUrl.replace('Journey: ', '')}` : displayUrl;
                
                let memLabel = '<span class="text-muted">-</span>';
                const match = job.message ? job.message.match(/\[Mem:\s*([\d.]+)\s*MB\]/i) : null;
                if (match) memLabel = `${match[1]} MB`;

                return `
                    <tr>
                        <td class="ps-3"><input type="checkbox" class="row-check form-check-input" value="${job.id}" onclick="toggleRow('${job.id}')"></td>
                        <td class="align-middle"><small>${job.site_name}</small></td>
                        <td class="align-middle text-truncate" style="max-width: 300px;">
                            <a href="${job.link_url}" class="fw-medium text-decoration-none" title="${job.url}">${label}</a>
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
                    alert('Error: ' + data.error);
                }
            })
            .catch(err => alert('Failed: ' + err));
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
                    alert(data.message);
                    clearSelection();
                    currentPage = 1;
                    loadTableData();
                } else {
                    alert('Error: ' + data.error);
                }
            })
            .catch(err => alert('Failed: ' + err));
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
