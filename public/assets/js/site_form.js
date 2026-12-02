const freqSelect = document.getElementById('freqSelect');
    const dayGroup = document.getElementById('daySelectGroup');
    const timeGroup = document.getElementById('timeSelectGroup');
    const visualizer = document.getElementById('scheduleVisualizer');
    const toggleBtn = document.getElementById('toggleVisualizer');
    const grid = document.getElementById('scheduleGrid');
    
    function updateFreqUI() {
        const val = freqSelect.value;
        if (val === 'weekly') {
            dayGroup.style.display = 'block';
            timeGroup.style.display = 'block';
        } else if (val === 'daily') {
            dayGroup.style.display = 'none';
            timeGroup.style.display = 'block';
        } else {
            dayGroup.style.display = 'none';
            timeGroup.style.display = 'none';
        }
    }

    function toggleVisualizer(forceShow = null) {
        const isHidden = visualizer.style.display === 'none';
        const shouldShow = forceShow !== null ? forceShow : isHidden;
        if (shouldShow) {
            visualizer.style.display = 'block';
            toggleBtn.innerText = 'Hide Schedule Heatmap';
            loadSchedules();
        } else {
            visualizer.style.display = 'none';
            toggleBtn.innerText = 'Show Schedule Heatmap';
        }
    }

    toggleBtn.addEventListener('click', (e) => { e.preventDefault(); toggleVisualizer(); });
    freqSelect.addEventListener('change', updateFreqUI);
    updateFreqUI();

    let siteFormLockedHours = [];

    function selectSlot(day, hour) {
        if (siteFormLockedHours.includes(hour)) {
            const msg = `Hour ${hour.toString().padStart(2, '0')}:00 is a protected maintenance window (scans cannot run here).`;
            if (typeof window.showToast !== 'undefined') window.showToast(msg, 'warning');
            else alert(msg);
            return;
        }
        const daySelect = document.querySelector('select[name="scan_day"]');
        const timeInput = document.querySelector('input[name="scan_time"]');
        if (daySelect) { daySelect.value = day; daySelect.dispatchEvent(new Event('change')); }
        if (timeInput) { timeInput.value = `${hour.toString().padStart(2, '0')}:00`; timeInput.dispatchEvent(new Event('change')); }
    }

    function checkTimeInputValidity() {
        const timeInput = document.querySelector('input[name="scan_time"]');
        if (!timeInput) return;
        const val = timeInput.value;
        const hour = val ? parseInt(val.split(':')[0]) : -1;
        let warnEl = document.getElementById('scanTimeLockedWarning');
        
        if (siteFormLockedHours.includes(hour)) {
            timeInput.classList.add('is-invalid');
            if (!warnEl) {
                warnEl = document.createElement('div');
                warnEl.id = 'scanTimeLockedWarning';
                warnEl.className = 'invalid-feedback d-block';
                timeInput.parentNode.appendChild(warnEl);
            }
            warnEl.innerHTML = `<i class="bi bi-exclamation-octagon-fill me-1"></i> ${val} falls within a protected maintenance window (locked in Admin Settings). Please choose an unlocked hour.`;
        } else {
            timeInput.classList.remove('is-invalid');
            if (warnEl) warnEl.remove();
        }
    }

    function loadSchedules() {
        fetch('/api/schedules.php')
            .then(r => r.json())
            .then(data => { 
                if(data.success) {
                    siteFormLockedHours = data.locked_hours || [];
                    renderGrid(data.schedules);
                    checkTimeInputValidity();
                }
            });
    }

    function renderGrid(schedules) {
        const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        let html = '';
        html += '<div></div>';
        days.forEach(d => html += `<div class="text-center fw-bold pb-1 border-bottom">${d}</div>`);
        for (let h = 0; h < 24; h++) {
            const isLocked = siteFormLockedHours.includes(h);
            const timeLabel = isLocked ? `🔒 ${h.toString().padStart(2, '0')}:00` : `${h.toString().padStart(2, '0')}:00`;
            html += `<div class="text-end pe-2 text-muted align-self-center" style="font-size:0.7em;">${timeLabel}</div>`;
            for (let d = 0; d < 7; d++) {
                const jobs = schedules.filter(s => {
                    const sHour = parseInt(s.time.split(':')[0]);
                    if (s.frequency === 'daily') return sHour === h;
                    if (s.frequency === 'weekly') return s.day === d && sHour === h;
                    return false;
                });
                const count = jobs.length;
                let bgClass = 'bg-light';
                let styleExtra = '';
                if (isLocked) {
                    bgClass = 'bg-light text-muted';
                    styleExtra = 'background: repeating-linear-gradient(45deg, #f8f9fa, #f8f9fa 4px, #e9ecef 4px, #e9ecef 8px); opacity: 0.75; cursor: not-allowed;';
                } else if (count > 0) {
                    bgClass = 'bg-success-subtle';
                }
                if (!isLocked && count > 2) bgClass = 'bg-warning';
                if (!isLocked && count > 5) bgClass = 'bg-danger text-white';
                
                const selDayStart = parseInt(document.querySelector('select[name="scan_day"]')?.value || 1);
                const selTime = document.querySelector('input[name="scan_time"]')?.value;
                const selHour = selTime ? parseInt(selTime.split(':')[0]) : 0;
                let borderClass = 'border-light';
                const isWeekly = freqSelect.value === 'weekly';
                const isDaily = freqSelect.value === 'daily';
                let isSelected = false;
                if (isWeekly && d === selDayStart && h === selHour) isSelected = true;
                if (isDaily && h === selHour) isSelected = true;
                if (isSelected) borderClass = 'border-primary border-2';
                
                let title = isLocked 
                    ? `[PROTECTED MAINTENANCE WINDOW]\n${timeLabel} - Automated scans cannot run during this hour.`
                    : (jobs.length > 0 ? `${count} Jobs:\n` + jobs.map(j => `- ${j.name} (${j.mode})`).join('\n') : 'No jobs scheduled');
                
                const cursorStyle = isLocked ? 'cursor: not-allowed;' : 'cursor: pointer;';
                html += `<div class="rounded border ${bgClass} ${borderClass} text-center" style="height: 20px; ${cursorStyle} ${styleExtra}" title="${title}" onclick="selectSlot(${d}, ${h})" data-bs-toggle="tooltip">${isLocked ? '<i class="bi bi-lock-fill small" style="font-size: 0.65rem;"></i>' : (count > 0 ? count : '')}</div>`;
            }
        }
        grid.innerHTML = html;
        var tooltips = [].slice.call(document.querySelectorAll('#scheduleGrid [data-bs-toggle="tooltip"]'));
        tooltips.map(function (t) { return new bootstrap.Tooltip(t); });
        document.getElementById('scheduleMeta').innerText = `${schedules.length} schedules found. Click a cell to set time.`;
    }

    const dSelect = document.querySelector('select[name="scan_day"]');
    const tInput = document.querySelector('input[name="scan_time"]');
    if(dSelect) dSelect.addEventListener('change', () => { loadSchedules(); checkTimeInputValidity(); });
    if(tInput) tInput.addEventListener('input', () => { checkTimeInputValidity(); });
    if(tInput) tInput.addEventListener('change', () => { loadSchedules(); checkTimeInputValidity(); });


    document.getElementById('discoveryModeSelect').addEventListener('change', function() {
        const mode = this.value;
        document.querySelectorAll('.crawl-settings').forEach(el => el.style.display = (mode === 'crawl') ? 'block' : 'none');
        document.querySelectorAll('.sitemap-settings').forEach(el => el.style.display = (mode === 'sitemap') ? 'block' : 'none');
        const sitemapInfo = document.getElementById('sitemapActionInfo');
        const crawlInfo = document.getElementById('crawlActionInfo');
        if(sitemapInfo) sitemapInfo.style.display = (mode === 'crawl') ? 'none' : 'block';
        if(crawlInfo) crawlInfo.style.display = (mode === 'crawl') ? 'block' : 'none';
    });
    document.getElementById('discoveryModeSelect').dispatchEvent(new Event('change'));

    // --- COOKIE CONSENT DETECTION & OVERRIDES LOGIC ---
    const btnDetectCookie = document.getElementById('btnDetectCookie');
    if (btnDetectCookie) {
        btnDetectCookie.addEventListener('click', function() {
            const urlField = document.getElementById('base_url');
            const status = document.getElementById('detectStatus');
            const input = document.getElementById('cookie_selector_input');
            if (!urlField || !urlField.value) { 
                if (typeof window.showToast !== 'undefined') window.showToast('Please enter a site URL first.', 'warning'); 
                return; 
            }
            
            let targetUrl = urlField.value;
            if (targetUrl.endsWith('.xml') || targetUrl.includes('sitemap')) {
                try {
                    const urlObj = new URL(targetUrl);
                    targetUrl = urlObj.origin + '/';
                } catch (e) {
                    targetUrl = targetUrl.replace(/\/sitemap\.xml.*$/, '/');
                }
            }

            this.disabled = true; 
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Detecting...';
            status.innerHTML = '<div class="alert alert-info py-2 small mb-0"><i class="bi bi-hourglass-split me-1"></i>Scanning homepage for cookie banners (DuckDuckGo 950+ catalog &amp; Silktide)...</div>';
            
            fetch('/api/detect_cookies.php?url=' + encodeURIComponent(targetUrl))
                .then(r => r.json())
                .then(data => {
                    this.disabled = false; 
                    this.innerHTML = '<i class="bi bi-magic me-1"></i>Re-Test Detection';
                    
                    if (data.success && data.platform) {
                        // Dynamically update Status Card
                        const card = document.getElementById('cookieDetectionCard');
                        const icon = document.getElementById('cookieStatusIcon');
                        const title = document.getElementById('cookieStatusTitle');
                        const details = document.getElementById('cookieStatusDetails');

                        if (card) {
                            card.className = 'card border-success-subtle bg-success-subtle bg-opacity-10 mb-3 shadow-none';
                        }
                        if (icon) {
                            icon.className = 'bi bi-check-circle-fill text-success';
                        }
                        if (title) {
                            title.textContent = 'Cookie Banner Managed Automatically';
                        }
                        if (details) {
                            details.innerHTML = '<span><strong>Detected Platform:</strong> <span class="badge bg-primary-subtle text-primary border border-primary-subtle">' + (data.platform || 'Commercial CMP') + '</span></span>' +
                                '<span class="mx-2 text-muted">&bull;</span>' +
                                '<span><strong>Action:</strong> <code class="font-monospace text-dark">' + (data.selector || 'Auto-Dismiss') + '</code></span>';
                        }
                        if (input && data.selector && !input.value) {
                            input.value = data.selector;
                        }

                        status.innerHTML = '<div class="alert alert-success py-2 small mb-0 mt-2"><i class="bi bi-check-circle-fill me-1"></i><strong>Detected ' + data.platform + '!</strong> Site Audit will automatically click and suppress this banner on all audits.</div>';
                        if (typeof window.showToast !== 'undefined') {
                            window.showToast('Detected ' + data.platform + '! Configured automatically.', 'success');
                        }
                    } else {
                        status.innerHTML = '<div class="alert alert-warning py-2 small mb-0 mt-2"><i class="bi bi-info-circle me-1"></i>No standard commercial banner detected on the home page. If your site uses a custom in-house modal, you can specify its button selector below.</div>';
                        
                        // Automatically open manual overrides so the user can easily provide custom selectors
                        const overridesEl = document.getElementById('cookieManualOverrides');
                        if (overridesEl && !overridesEl.classList.contains('show') && typeof bootstrap !== 'undefined') {
                            const collapseObj = bootstrap.Collapse.getOrCreateInstance(overridesEl);
                            collapseObj.show();
                        }
                    }
                })
                .catch(e => {
                    this.disabled = false; 
                    this.innerHTML = '<i class="bi bi-magic me-1"></i>Test Detection';
                    status.innerHTML = '<div class="alert alert-danger py-2 small mb-0 mt-2"><i class="bi bi-x-circle me-1"></i>Cookie detection request failed. Please check network/server logs.</div>';
                });
        });
    }

    // Toggle icon/text on manual overrides collapse
    const overridesCollapse = document.getElementById('cookieManualOverrides');
    if (overridesCollapse) {
        overridesCollapse.addEventListener('shown.bs.collapse', function() {
            const txt = document.getElementById('overrideToggleText');
            const ico = document.getElementById('overrideToggleIcon');
            if (txt) txt.textContent = 'Hide Details';
            if (ico) { ico.classList.remove('bi-chevron-down'); ico.classList.add('bi-chevron-up'); }
        });
        overridesCollapse.addEventListener('hidden.bs.collapse', function() {
            const txt = document.getElementById('overrideToggleText');
            const ico = document.getElementById('overrideToggleIcon');
            if (txt) txt.textContent = 'Configure';
            if (ico) { ico.classList.remove('bi-chevron-up'); ico.classList.add('bi-chevron-down'); }
        });
    }

    // --- SITE STORAGE LOGIC ---
    if (!window.SiteFormConfig.isNew) {
    function loadSiteStorage() {
        const siteId = window.SiteFormConfig.siteId;
        fetch('/api/storage.php?action=stats')
            .then(r => r.json())
            .then(data => {
                if (data.success && data.sites) {
                    const siteData = data.sites.find(s => s.id == siteId);
                    if (siteData) {
                        const fmtSize = (bytes) => {
                            if (!bytes || bytes === 0) return '0 B';
                            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                            let b = Math.max(bytes, 0);
                            let p = b > 0 ? Math.floor(Math.log(b) / Math.log(1024)) : 0;
                            p = Math.min(p, units.length - 1);
                            b /= Math.pow(1024, p);
                            return b.toFixed(2) + ' ' + units[p];
                        };

                        const elJourneySize = document.getElementById('siteJourneySize');
                        if (elJourneySize) elJourneySize.innerText = fmtSize(siteData.journey_size);
                        const elJourneyCount = document.getElementById('siteJourneyCount');
                        if (elJourneyCount) elJourneyCount.innerText = (siteData.journey_count || 0).toLocaleString() + ' files';

                        const elPageSize = document.getElementById('sitePageSize');
                        if (elPageSize) elPageSize.innerText = fmtSize(siteData.page_size);
                        const elPageCount = document.getElementById('sitePageCount');
                        if (elPageCount) elPageCount.innerText = (siteData.page_count || 0).toLocaleString() + ' files';

                        const elLhSize = document.getElementById('siteLighthouseSize');
                        if (elLhSize) elLhSize.innerText = fmtSize(siteData.lighthouse_size);
                        const elLhCount = document.getElementById('siteLighthouseCount');
                        if (elLhCount) elLhCount.innerText = (siteData.lighthouse_count || 0).toLocaleString() + ' snapshots available';

                        const elTotalSize = document.getElementById('siteTotalSize');
                        if (elTotalSize) elTotalSize.innerText = siteData.total_size_fmt || '0 B';
                        const elTotalCount = document.getElementById('siteTotalCount');
                        if (elTotalCount) elTotalCount.innerText = (siteData.total_count || 0).toLocaleString() + ' total deliverables across screenshots & snapshots';
                    }
                }
            })
            .catch(err => {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Error loading storage stats', { error: err.message });
            });
    }
    window.loadSiteStorage = loadSiteStorage;

    window.purgeSiteScreenshots = function() {
        if (confirm("Delete all screenshots for this site? Visual evidence will be removed until the next scan.")) {
            const siteId = window.SiteFormConfig.siteId;
            fetch(`/api/storage.php?action=clear_site&type=screenshots&site_id=${siteId}`)
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        loadSiteStorage();
                        if (typeof window.showToast !== 'undefined') window.showToast("Screenshots purged successfully.", 'success');
                    }
                });
        }
    };

    window.purgeSiteLighthouse = function() {
        if (confirm("Delete all compressed Lighthouse snapshots for this site? On-demand Lighthouse reports will require a rescan.")) {
            const siteId = window.SiteFormConfig.siteId;
            fetch(`/api/storage.php?action=clear_lighthouse&site_id=${siteId}`)
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        loadSiteStorage();
                        if (typeof window.showToast !== 'undefined') window.showToast("Lighthouse snapshots purged successfully.", 'success');
                    }
                });
        }
    };

    window.purgeAllSiteStorage = function() {
        if (confirm("Purge ALL deliverables (screenshots and Lighthouse snapshots) for this site?")) {
            const siteId = window.SiteFormConfig.siteId;
            fetch(`/api/storage.php?action=clear_site&site_id=${siteId}`)
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        loadSiteStorage();
                        if (typeof window.showToast !== 'undefined') window.showToast("All site deliverables purged successfully.", 'success');
                    }
                });
        }
    };

    const storageTabBtn = document.getElementById('site-storage-tab');
    if (storageTabBtn) {
        storageTabBtn.addEventListener('shown.bs.tab', loadSiteStorage);
        // Load immediately if already active
        if (storageTabBtn.classList.contains('active')) {
            loadSiteStorage();
        }
    }
    }

    document.addEventListener('DOMContentLoaded', () => {
        // --- BRAND VALUES MANAGER LOGIC ---
        const valuesList = document.getElementById('valuesList');
        const valuesHidden = document.getElementById('values_dictionary_hidden');
        const btnConfirmAddValue = document.getElementById('btnConfirmAddValue');
        const newValueTermInput = document.getElementById('newValueTerm');
        const newValueNotesInput = document.getElementById('newValueNotes');
        
        const btnConfirmEditValue = document.getElementById('btnConfirmEditValue');
        const editOldTermInput = document.getElementById('editOldTerm');
        const editValueTermInput = document.getElementById('editValueTerm');
        const editValueNotesInput = document.getElementById('editValueNotes');
        
        let addValueModal, editValueModal;
        try {
            addValueModal = new bootstrap.Modal(document.getElementById('addValueModal'));
            editValueModal = new bootstrap.Modal(document.getElementById('editValueModal'));
        } catch (e) {
            if (typeof window.Logger !== 'undefined') window.Logger.error('Bootstrap Modal initialization failed', { error: e.message });
        }

    let dictionary = {};
    try {
        dictionary = JSON.parse(valuesHidden.value || '{}');
        if (Array.isArray(dictionary)) dictionary = {}; // Ensure object
        
        // Migration: Convert old array-based entries to object-based
        Object.keys(dictionary).forEach(term => {
            if (Array.isArray(dictionary[term])) {
                dictionary[term] = {
                    keywords: dictionary[term],
                    notes: ''
                };
            }
        });
    } catch (e) {
        dictionary = {};
    }

        window.renderValues = function() {
            valuesList.innerHTML = '';
            const keys = Object.keys(dictionary);
            if (keys.length === 0) {
                valuesList.innerHTML = '<div class="col-12 text-center py-4 text-muted fst-italic">No values defined. Click the button below to add your first brand value.</div>';
                syncHidden();
                return;
            }

            keys.forEach(term => {
                const entry = dictionary[term];
                const keywords = entry.keywords || [];
                const notes = entry.notes || '';
                
                const col = document.createElement('div');
                col.className = 'col-md-6';
                col.innerHTML = `
                <div class="card h-100 shadow-sm border-0 border-top border-3 border-primary bg-white rounded-3 hover-lift">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center border-0 px-3 pt-3">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-star-fill text-warning me-2" style="font-size: 0.8rem;"></i>
                            <h6 class="mb-0 fw-bold text-dark">${term}</h6>
                            <button type="button" class="btn btn-link btn-sm text-muted p-0 ms-2 text-decoration-none" onclick="window.openEditModal('${term.replace(/'/g, "\\'")}')" title="Edit Value & Notes">
                                <i class="bi bi-pencil-square" style="font-size: 0.75rem;"></i>
                            </button>
                        </div>
                        <button type="button" class="btn btn-link text-danger p-0 text-decoration-none" onclick="window.removeValue('${term.replace(/'/g, "\\'")}')" title="Delete Value">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </div>
                    <div class="card-body px-3 pb-3">
                        ${notes ? `<p class="text-muted small mb-3 border-start ps-2" style="font-size: 0.7rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.4;">${notes}</p>` : ''}
                        <div class="mb-0">
                            <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.65rem;">Keywords & Phrases</label>
                            <div class="keywords-list d-flex flex-wrap gap-2 mb-2">
                                 ${keywords.length > 0 ? keywords.map((kw, i) => `
                                    <span class="badge rounded-pill bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 d-flex align-items-center py-1 ps-2 pe-1">
                                        <span class="me-1">${kw}</span>
                                        <button type="button" class="btn-close" style="font-size: 0.5rem;" onclick="window.removeKeyword('${term.replace(/'/g, "\\'")}', ${i})"></button>
                                    </span>
                                `).join('') : '<span class="text-muted small">No keywords added yet</span>'}
                            </div>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control bg-light border-0 shadow-none py-2 px-3 rounded-start-2" placeholder="Add keyword/phrase..." onkeydown="if(event.key==='Enter'){ event.preventDefault(); window.addKeyword('${term.replace(/'/g, "\\'")}', this.value); this.value=''; }">
                                <button class="btn btn-primary px-3 rounded-end-2" type="button" onclick="const input=this.previousElementSibling; window.addKeyword('${term.replace(/'/g, "\\'")}', input.value); input.value='';">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
                valuesList.appendChild(col);
            });
            syncHidden();
        }

    window.addKeyword = function(term, kw) {
        kw = kw.trim();
        if (!kw) return;
        if (!dictionary[term]) dictionary[term] = { keywords: [], notes: '' };
        if (!dictionary[term].keywords.includes(kw)) {
            dictionary[term].keywords.push(kw);
            renderValues();
        }
    };

    window.removeKeyword = function(term, index) {
        dictionary[term].keywords.splice(index, 1);
        renderValues();
    };



    window.removeValue = function(term) {
        if (confirm(`Remove the brand value "${term}" and all its keywords?`)) {
            delete dictionary[term];
            renderValues();
        }
    };

    window.openEditModal = function(term) {
        if (!dictionary[term]) return;
        editOldTermInput.value = term;
        editValueTermInput.value = term;
        editValueNotesInput.value = dictionary[term].notes || '';
        editValueModal.show();
    };

    btnConfirmEditValue?.addEventListener('click', () => {
        const oldTerm = editOldTermInput.value;
        const newTerm = editValueTermInput.value.trim();
        const newNotes = editValueNotesInput.value.trim();
        
        if (!newTerm) return;
        
        if (newTerm !== oldTerm && dictionary[newTerm]) {
            if (typeof window.showToast !== 'undefined') window.showToast("A value with this name already exists.", 'warning');
            return;
        }
        
        const entry = dictionary[oldTerm];
        entry.notes = newNotes;
        
        if (newTerm !== oldTerm) {
            dictionary[newTerm] = entry;
            delete dictionary[oldTerm];
        }
        
        editValueModal.hide();
        renderValues();
    });

    btnConfirmAddValue?.addEventListener('click', () => {
        const term = newValueTermInput.value.trim();
        const notes = newValueNotesInput.value.trim();
        if (!term) return;
        if (dictionary[term]) {
            if (typeof window.showToast !== 'undefined') window.showToast("This value term already exists.", 'warning');
            return;
        }
        dictionary[term] = { keywords: [], notes: notes };
        newValueTermInput.value = '';
        newValueNotesInput.value = '';
        addValueModal.hide();
        renderValues();
    });

    window.exportDictionary = function() {
        const dataStr = "data:text/json;charset=utf-8," + encodeURIComponent(JSON.stringify(dictionary, null, 2));
        const downloadAnchorNode = document.createElement('a');
        downloadAnchorNode.setAttribute("href",     dataStr);
        downloadAnchorNode.setAttribute("download", "brand_values_dictionary.json");
        document.body.appendChild(downloadAnchorNode);
        downloadAnchorNode.click();
        downloadAnchorNode.remove();
    };

    window.importDictionary = function(file) {
        if (!file) return;
        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const imported = JSON.parse(e.target.result);
                if (typeof imported !== 'object' || imported === null) throw new Error("Invalid format");
                
                // Confirm replacement
                if (confirm("Replace current dictionary with imported file? This will overwrite all existing values for this site.")) {
                    dictionary = imported;
                    // Reset file input so same file can be imported again if needed
                    document.getElementById('importValuesFile').value = '';
                    renderValues();
                }
            } catch (err) {
                if (typeof window.showToast !== 'undefined') window.showToast("Error importing JSON: " + err.message, 'danger');
                document.getElementById('importValuesFile').value = '';
            }
        };
        reader.readAsText(file);
    };

    function syncHidden() {
        valuesHidden.value = JSON.stringify(dictionary, null, 2);
        if (typeof renderValuesRules === 'function') {
            renderValuesRules();
        }
    }

    // --- Content Rules Prioritization & Config ---
    const defaultContentRules = [
        { code: 'coga-profane', name: 'Profanity Filter', desc: 'Remove inappropriate or profane language', severity: 'warning', wcag: 'Best Practice', enabled: true, priority: 1 },
        { code: 'coga-equality', name: 'Inclusive Language', desc: 'Use inclusive and sensitive language', severity: 'warning', wcag: 'Best Practice', enabled: true, priority: 2 },
        { code: 'coga-readability', name: 'Sentence Complexity', desc: 'Review complex sentence structure', severity: 'warning', wcag: 'WCAG 3.1.5 (AAA)', enabled: true, priority: 3 },
        { code: 'coga-simplify', name: 'Vocabulary Simplification', desc: 'Simplify complex vocabulary', severity: 'info', wcag: 'WCAG 3.1.3 (AAA)', enabled: true, priority: 4 },
        { code: 'coga-passive', name: 'Passive Voice', desc: 'Use active voice where possible', severity: 'info', wcag: 'Best Practice', enabled: true, priority: 5 },
        { code: 'coga-overuse', name: 'Word Overuse', desc: 'Avoid repetitive use of the same word', severity: 'info', wcag: 'WCAG 3.1.3 (AAA)', enabled: true, priority: 6 },
        { code: 'coga-intensify', name: 'Filler & Weasel Words', desc: 'Avoid weak, mitigating, or filler wording', severity: 'info', wcag: 'WCAG 3.1.3 (AAA)', enabled: true, priority: 7 },
        { code: 'coga-cliches', name: 'Clichés Filter', desc: 'Avoid clichés to improve clarity', severity: 'info', wcag: 'WCAG 3.1.3 (AAA)', enabled: true, priority: 8 }
    ];

    const contentRulesHidden = document.getElementById('content_rules_config_hidden');
    let contentRules = [];
    if (contentRulesHidden) {
        try {
            contentRules = JSON.parse(contentRulesHidden.value || '[]');
        } catch (e) {
            contentRules = [];
        }
        if (!Array.isArray(contentRules) || contentRules.length === 0) {
            contentRules = defaultContentRules;
        } else {
            // merge missing default rules just in case
            defaultContentRules.forEach(def => {
                const existing = contentRules.find(r => r.code === def.code);
                if (!existing) {
                    contentRules.push(def);
                } else {
                    existing.name = def.name;
                    existing.desc = def.desc;
                    existing.severity = def.severity;
                    existing.wcag = def.wcag;
                }
            });
        }
    }

    function renderContentRules() {
        const tbody = document.getElementById('contentRulesTableBody');
        if (!tbody) return;
        tbody.innerHTML = '';
        
        contentRules.sort((a, b) => a.priority - b.priority);
        
        contentRules.forEach(rule => {
            const tr = document.createElement('tr');
            
            let selectOptions = '';
            for (let p = 1; p <= 8; p++) {
                selectOptions += `<option value="${p}" ${rule.priority == p ? 'selected' : ''}>Priority ${p}</option>`;
            }
            
            tr.innerHTML = `
                <td class="text-center">
                    <input type="checkbox" class="form-check-input rule-enabled-chk" data-code="${rule.code}" ${rule.enabled ? 'checked' : ''}>
                </td>
                <td>
                    <select class="form-select form-select-sm rule-priority-sel" data-code="${rule.code}">
                        ${selectOptions}
                    </select>
                </td>
                <td>
                    <strong>${rule.name}</strong><br>
                    <span class="text-muted small">${rule.desc}</span>
                </td>
                <td>
                    <span class="badge bg-${rule.severity === 'warning' ? 'warning text-dark' : 'info'}">${rule.severity}</span>
                </td>
                <td>
                    <span class="text-muted small">${rule.wcag}</span>
                </td>
            `;
            tbody.appendChild(tr);
        });
        
        tbody.querySelectorAll('.rule-enabled-chk').forEach(chk => {
            chk.addEventListener('change', function() {
                const code = this.getAttribute('data-code');
                const rule = contentRules.find(r => r.code === code);
                if (rule) {
                    rule.enabled = this.checked;
                    syncContentRulesHidden();
                }
            });
        });
        
        tbody.querySelectorAll('.rule-priority-sel').forEach(sel => {
            sel.addEventListener('change', function() {
                const code = this.getAttribute('data-code');
                const rule = contentRules.find(r => r.code === code);
                if (rule) {
                    rule.priority = parseInt(this.value);
                    syncContentRulesHidden();
                    renderContentRules();
                }
            });
        });
        
        syncContentRulesHidden();
    }

    function syncContentRulesHidden() {
        if (contentRulesHidden) {
            contentRulesHidden.value = JSON.stringify(contentRules);
        }
    }

    // --- Brand Values Rules Prioritization & Config ---
    const valuesRulesHidden = document.getElementById('values_rules_config_hidden');
    let valuesRulesConfig = {};
    if (valuesRulesHidden) {
        try {
            valuesRulesConfig = JSON.parse(valuesRulesHidden.value || '{}');
            if (Array.isArray(valuesRulesConfig)) valuesRulesConfig = {};
        } catch (e) {
            valuesRulesConfig = {};
        }
    }

    function renderValuesRules() {
        const tbody = document.getElementById('valuesRulesTableBody');
        if (!tbody) return;
        tbody.innerHTML = '';
        
        const terms = Object.keys(dictionary);
        if (terms.length === 0) {
            tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3 fst-italic">No brand values defined in the dictionary yet. Add them above to configure rule settings.</td></tr>`;
            return;
        }
        
        const rules = terms.map(term => {
            const conf = valuesRulesConfig[term] || { enabled: true, priority: 1 };
            return {
                term: term,
                keywords: dictionary[term].keywords || [],
                enabled: conf.enabled !== false,
                priority: conf.priority !== undefined ? parseInt(conf.priority) : 1
            };
        });
        
        rules.sort((a, b) => {
            if (a.priority !== b.priority) return a.priority - b.priority;
            return a.term.localeCompare(b.term);
        });
        
        rules.forEach(rule => {
            const tr = document.createElement('tr');
            
            let selectOptions = '';
            for (let p = 1; p <= Math.max(10, rules.length); p++) {
                selectOptions += `<option value="${p}" ${rule.priority == p ? 'selected' : ''}>Priority ${p}</option>`;
            }
            
            tr.innerHTML = `
                <td class="text-center">
                    <input type="checkbox" class="form-check-input val-enabled-chk" data-term="${rule.term}" ${rule.enabled ? 'checked' : ''}>
                </td>
                <td>
                    <select class="form-select form-select-sm val-priority-sel" data-term="${rule.term}">
                        ${selectOptions}
                    </select>
                </td>
                <td>
                    <strong>${rule.term}</strong>
                </td>
                <td>
                    <span class="text-muted small">${rule.keywords.join(', ') || '<em>No keywords</em>'}</span>
                </td>
            `;
            tbody.appendChild(tr);
        });
        
        tbody.querySelectorAll('.val-enabled-chk').forEach(chk => {
            chk.addEventListener('change', function() {
                const term = this.getAttribute('data-term');
                if (!valuesRulesConfig[term]) valuesRulesConfig[term] = {};
                valuesRulesConfig[term].enabled = this.checked;
                syncValuesRulesHidden();
            });
        });
        
        tbody.querySelectorAll('.val-priority-sel').forEach(sel => {
            sel.addEventListener('change', function() {
                const term = this.getAttribute('data-term');
                if (!valuesRulesConfig[term]) valuesRulesConfig[term] = {};
                valuesRulesConfig[term].priority = parseInt(this.value);
                syncValuesRulesHidden();
                renderValuesRules();
            });
        });
        
        syncValuesRulesHidden();
    }

    function syncValuesRulesHidden() {
        if (valuesRulesHidden) {
            valuesRulesHidden.value = JSON.stringify(valuesRulesConfig);
        }
    }

    // Engine Toggles Logic
    document.querySelectorAll('.engine-toggle').forEach(toggle => {
        toggle.addEventListener('change', function() {
            const targetId = this.getAttribute('data-target');
            const targetEl = document.getElementById(targetId);
            if (targetEl) {
                if (this.checked) {
                    targetEl.classList.remove('opacity-50');
                    targetEl.style.pointerEvents = 'auto';
                    targetEl.querySelectorAll('input, select, textarea, button').forEach(el => el.disabled = false);
                } else {
                    targetEl.classList.add('opacity-50');
                    targetEl.style.pointerEvents = 'none';
                    targetEl.querySelectorAll('input, select, textarea, button').forEach(el => el.disabled = true);
                }
            }
        });
        // trigger on load
        toggle.dispatchEvent(new Event('change'));
    });

    // --- CONTENT WHITELIST MANAGEMENT ---
    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    const whitelistHidden = document.getElementById('content_whitelist_hidden');
    const whitelistInput = document.getElementById('whitelist_input');
    const whitelistScopeSelect = document.getElementById('whitelist_scope_select');
    const btnAddWhitelist = document.getElementById('btn_add_whitelist');
    const whitelistContainer = document.getElementById('whitelist_tags_container');

    let whitelistTerms = [];
    if (whitelistHidden && whitelistHidden.value) {
        const raw = whitelistHidden.value.trim();
        if (raw.startsWith('[') || raw.startsWith('{')) {
            try {
                const parsed = JSON.parse(raw);
                if (Array.isArray(parsed)) {
                    whitelistTerms = parsed.map(item => {
                        if (typeof item === 'string') return { word: item.trim(), scopes: ['all'] };
                        return { word: (item.word || '').trim(), scopes: Array.isArray(item.scopes) ? item.scopes : ['all'] };
                    }).filter(t => t.word.length > 0);
                }
            } catch (e) {
                whitelistTerms = [];
            }
        }
        if (whitelistTerms.length === 0 && raw) {
            whitelistTerms = raw
                .split(/[,\r\n]+/)
                .map(w => ({ word: w.trim(), scopes: ['all'] }))
                .filter(t => t.word.length > 0);
        }

        // De-duplicate case-insensitively while merging scopes
        const map = new Map();
        whitelistTerms.forEach(t => {
            const lower = t.word.toLowerCase();
            if (!map.has(lower)) {
                map.set(lower, { word: t.word, scopes: [...t.scopes] });
            } else {
                const existing = map.get(lower);
                t.scopes.forEach(sc => {
                    if (!existing.scopes.includes(sc)) existing.scopes.push(sc);
                });
            }
        });
        whitelistTerms = Array.from(map.values());
    }

    const scopeLabels = {
        'all': { label: 'Global', class: 'bg-primary-subtle text-primary border border-primary-subtle' },
        'overuse': { label: 'Overuse', class: 'bg-info-subtle text-info-emphasis border border-info-subtle' },
        'equality': { label: 'Inclusive', class: 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' },
        'profane': { label: 'Profanity', class: 'bg-danger-subtle text-danger-emphasis border border-danger-subtle' },
        'simplify': { label: 'Jargon', class: 'bg-success-subtle text-success-emphasis border border-success-subtle' },
        'cliches': { label: 'Clichés', class: 'bg-secondary-subtle text-secondary border border-secondary-subtle' },
        'intensify': { label: 'Filler', class: 'bg-dark-subtle text-dark border border-dark-subtle' }
    };

    function renderWhitelistTags() {
        if (!whitelistContainer) return;
        whitelistContainer.innerHTML = '';

        if (whitelistTerms.length === 0) {
            whitelistContainer.innerHTML = '<div class="text-muted small fst-italic"><i class="bi bi-info-circle me-1"></i>No custom allowed terms configured. Type a word above, pick a rule scope, and click "Add Term".</div>';
            syncWhitelistHidden();
            return;
        }

        whitelistTerms.forEach((entry, index) => {
            const tag = document.createElement('span');
            tag.className = 'badge bg-white text-dark border shadow-sm px-3 py-2 d-inline-flex align-items-center gap-2 fs-6';
            
            const scopesHtml = (entry.scopes || ['all']).map(sc => {
                const conf = scopeLabels[sc] || { label: sc, class: 'bg-light text-dark border' };
                return `<span class="badge ${conf.class} fw-normal" style="font-size: 0.7rem;">${escapeHtml(conf.label)}</span>`;
            }).join(' ');

            tag.innerHTML = `
                <span class="font-monospace fw-bold">${escapeHtml(entry.word)}</span>
                <span class="d-inline-flex gap-1">${scopesHtml}</span>
                <button type="button" class="btn-close js-remove-whitelist" data-index="${index}" aria-label="Remove '${escapeHtml(entry.word)}'" style="font-size: 0.65rem;"></button>
            `;
            whitelistContainer.appendChild(tag);
        });

        whitelistContainer.querySelectorAll('.js-remove-whitelist').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const idx = parseInt(this.getAttribute('data-index'));
                whitelistTerms.splice(idx, 1);
                renderWhitelistTags();
            });
        });

        syncWhitelistHidden();
    }

    function addWhitelistTerm() {
        if (!whitelistInput) return;
        const val = whitelistInput.value.trim();
        if (!val) return;
        const chosenScope = (whitelistScopeSelect && whitelistScopeSelect.value) ? whitelistScopeSelect.value : 'all';

        // Support comma or newline separated pasting
        const parts = val.split(/[,\r\n]+/).map(p => p.trim()).filter(p => p.length > 0);
        parts.forEach(term => {
            const existing = whitelistTerms.find(t => t.word.toLowerCase() === term.toLowerCase());
            if (existing) {
                if (chosenScope === 'all') {
                    existing.scopes = ['all'];
                } else if (!existing.scopes.includes('all') && !existing.scopes.includes(chosenScope)) {
                    existing.scopes.push(chosenScope);
                }
            } else {
                whitelistTerms.push({
                    word: term,
                    scopes: [chosenScope]
                });
            }
        });

        whitelistInput.value = '';
        renderWhitelistTags();
        whitelistInput.focus();
    }

    function syncWhitelistHidden() {
        if (whitelistHidden) {
            whitelistHidden.value = JSON.stringify(whitelistTerms);
        }
    }

    if (btnAddWhitelist) {
        btnAddWhitelist.addEventListener('click', (e) => {
            e.preventDefault();
            addWhitelistTerm();
        });
    }

    if (whitelistInput) {
        whitelistInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                addWhitelistTerm();
            }
        });
    }

    // --- Authentication UI Handling ---
    const authTypeSelect = document.getElementById('auth_type');
    const authCreds = document.getElementById('authCredentialsContainer');
    const formAuthSettings = document.getElementById('formAuthSettingsContainer');
    const togglePassBtn = document.getElementById('toggleAuthPasswordBtn');
    const passInput = document.getElementById('auth_password');
    const passIcon = document.getElementById('toggleAuthPasswordIcon');

    function updateAuthUI() {
        if (!authTypeSelect) return;
        const val = authTypeSelect.value;
        if (val === 'none') {
            if (authCreds) authCreds.style.display = 'none';
            if (formAuthSettings) formAuthSettings.style.display = 'none';
        } else if (val === 'basic') {
            if (authCreds) authCreds.style.display = 'block';
            if (formAuthSettings) formAuthSettings.style.display = 'none';
        } else if (val === 'form') {
            if (authCreds) authCreds.style.display = 'block';
            if (formAuthSettings) formAuthSettings.style.display = 'block';
        }
    }

    if (authTypeSelect) {
        authTypeSelect.addEventListener('change', updateAuthUI);
        updateAuthUI();
    }

    if (togglePassBtn && passInput && passIcon) {
        togglePassBtn.addEventListener('click', function(e) {
            e.preventDefault();
            if (passInput.type === 'password') {
                passInput.type = 'text';
                passIcon.classList.remove('bi-eye');
                passIcon.classList.add('bi-eye-slash');
            } else {
                passInput.type = 'password';
                passIcon.classList.remove('bi-eye-slash');
                passIcon.classList.add('bi-eye');
            }
        });
    }

    // --- Test Authentication Foreground Modal Logic ---
    const btnTestAuth = document.getElementById('btnTestAuth');
    const btnTestAuthIcon = document.getElementById('btnTestAuthIcon');
    const btnTestAuthText = document.getElementById('btnTestAuthText');
    const authTestResultsContainer = document.getElementById('authTestResultsContainer');
    const authTestUrlInput = document.getElementById('auth_test_url');
    const testAuthModalEl = document.getElementById('testAuthModal');
    const btnRetryAuthModal = document.getElementById('btnRetryAuthModal');
    const btnToggleAuthScreenshot = document.getElementById('btnToggleAuthScreenshot');

    if (btnTestAuth && testAuthModalEl) {
        let authModal = null;
        try {
            authModal = bootstrap.Modal.getOrCreateInstance(testAuthModalEl);
        } catch (e) {
            authModal = new bootstrap.Modal(testAuthModalEl);
        }

        let phaseInterval = null;

        function startAuthProgress(authType) {
            if (phaseInterval) clearInterval(phaseInterval);
            let elapsed = 0;
            const isForm = authType === 'form';
            const phases = isForm ? [
                { pct: 20, title: 'Mounting Persistent Chrome Profile...', sub: 'Initializing isolated session profile with cookies and LevelDB storage.' },
                { pct: 45, title: 'Navigating to Login Page...', sub: 'Detecting form inputs, username/password fields, and submit buttons.' },
                { pct: 70, title: 'Submitting Credentials & Authenticating...', sub: 'Entering credentials and waiting for session cookies and storage.' },
                { pct: 90, title: 'Verifying Protected Page Access...', sub: 'Requesting test route with active session and capturing viewport snapshot.' }
            ] : [
                { pct: 30, title: 'Configuring Authentication Headers...', sub: 'Applying HTTP headers and credentials.' },
                { pct: 65, title: 'Executing Connection Request...', sub: 'Dispatching network request to target URL.' },
                { pct: 85, title: 'Evaluating Server Response...', sub: 'Inspecting HTTP status code and response headers.' },
                { pct: 95, title: 'Finalizing Verification...', sub: 'Confirming permissions and route accessibility.' }
            ];

            const bar = document.getElementById('authProgressBar');
            const titleEl = document.getElementById('authLoadingTitle');
            const subEl = document.getElementById('authLoadingSubtitle');

            function applyPhase(idx) {
                if (idx >= phases.length) return;
                const p = phases[idx];
                if (bar) bar.style.width = p.pct + '%';
                if (titleEl) titleEl.textContent = p.title;
                if (subEl) subEl.textContent = p.sub;

                [1, 2, 3, 4].forEach(i => {
                    const phaseEl = document.getElementById('authPhase' + i);
                    if (phaseEl) {
                        if (i - 1 === idx) {
                            phaseEl.className = 'fw-bold text-primary';
                        } else if (i - 1 < idx) {
                            phaseEl.className = 'text-success fw-semibold';
                        } else {
                            phaseEl.className = 'text-muted';
                        }
                    }
                });
            }

            applyPhase(0);
            phaseInterval = setInterval(() => {
                elapsed++;
                if (elapsed === 3) applyPhase(1);
                else if (elapsed === 6) applyPhase(2);
                else if (elapsed === 10) applyPhase(3);
            }, 1000);
        }

        function stopAuthProgress() {
            if (phaseInterval) {
                clearInterval(phaseInterval);
                phaseInterval = null;
            }
            const bar = document.getElementById('authProgressBar');
            if (bar) bar.style.width = '100%';
        }

        async function executeAuthTest() {
            const baseUrlInput = document.getElementById('base_url') || document.querySelector('input[name="base_url"]') || document.querySelector('input[name="url"]');
            const baseUrl = baseUrlInput ? baseUrlInput.value.trim() : '';
            const testUrl = authTestUrlInput ? authTestUrlInput.value.trim() : '';
            const authType = authTypeSelect ? authTypeSelect.value : 'none';
            const username = document.getElementById('auth_username') ? document.getElementById('auth_username').value.trim() : '';
            const password = document.getElementById('auth_password') ? document.getElementById('auth_password').value : '';
            const loginUrl = document.getElementById('auth_login_url') ? document.getElementById('auth_login_url').value.trim() : '';
            const userSelector = document.getElementById('auth_user_selector') ? document.getElementById('auth_user_selector').value.trim() : '';
            const passSelector = document.getElementById('auth_pass_selector') ? document.getElementById('auth_pass_selector').value.trim() : '';
            const submitSelector = document.getElementById('auth_submit_selector') ? document.getElementById('auth_submit_selector').value.trim() : '';
            const headersInput = document.getElementById('crawler_headers') || document.querySelector('textarea[name="crawler_headers"]');
            const headers = headersInput ? headersInput.value.trim() : '';
            const siteId = window.SiteFormConfig ? window.SiteFormConfig.siteId : 0;

            const statusBadge = document.getElementById('authStatusBadge');
            const typeBadge = document.getElementById('authModalTypeBadge');
            const statsContainer = document.getElementById('authStatsContainer');
            const stepsContainer = document.getElementById('authStepsContainer');
            const loadingState = document.getElementById('authLoadingState');
            const messageAlert = document.getElementById('authMessageAlert');
            const cookiesContainer = document.getElementById('authCookiesContainer');
            const cookiesList = document.getElementById('authCookiesList');
            const screenshotContainer = document.getElementById('authScreenshotContainer');
            const screenshotImg = document.getElementById('authScreenshotImg');

            // Set modal type badge label
            if (typeBadge) {
                typeBadge.textContent = authType === 'form' ? 'Form Login' : (authType === 'basic' ? 'Basic Auth' : (authType === 'headers' ? 'Custom Headers' : 'Public / None'));
            }

            // Reset UI state
            if (statusBadge) statusBadge.innerHTML = '<span class="badge bg-primary"><span class="spinner-border spinner-border-sm me-1"></span>Testing...</span>';
            if (loadingState) loadingState.style.display = 'block';
            if (statsContainer) statsContainer.style.display = 'none';
            if (stepsContainer) stepsContainer.style.display = 'none';
            if (cookiesContainer) cookiesContainer.style.display = 'none';
            if (screenshotContainer) screenshotContainer.style.display = 'none';
            if (messageAlert) messageAlert.style.display = 'none';
            if (btnRetryAuthModal) btnRetryAuthModal.style.display = 'none';

            // Button loading state
            btnTestAuth.disabled = true;
            if (btnTestAuthIcon) btnTestAuthIcon.className = 'spinner-border spinner-border-sm';
            if (btnTestAuthText) btnTestAuthText.textContent = 'Testing...';

            startAuthProgress(authType);

            try {
                const response = await fetch('/api/test_auth.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        site_id: siteId,
                        auth_type: authType,
                        base_url: baseUrl,
                        test_url: testUrl,
                        auth_username: username,
                        auth_password: password,
                        auth_login_url: loginUrl,
                        auth_user_selector: userSelector,
                        auth_pass_selector: passSelector,
                        auth_submit_selector: submitSelector,
                        crawler_headers: headers
                    })
                });

                const data = await response.json();
                stopAuthProgress();
                if (loadingState) loadingState.style.display = 'none';

                // Header status badge
                if (statusBadge) {
                    if (data.success) {
                        statusBadge.innerHTML = '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Verified</span>';
                    } else {
                        statusBadge.innerHTML = '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Failed</span>';
                    }
                }

                // Stats Cards
                const httpCode = data.target_status || (data.success ? 200 : (data.landing_status || 0));
                const statHttp = document.getElementById('statAuthHttpCode');
                const statCookies = document.getElementById('statAuthCookies');
                const statRoute = document.getElementById('statAuthRouteStatus');
                const statProfile = document.getElementById('statAuthProfile');

                if (statHttp) {
                    statHttp.textContent = httpCode ? `HTTP ${httpCode}` : '-';
                    statHttp.className = `fs-4 fw-bold ${httpCode >= 200 && httpCode < 400 ? 'text-success' : 'text-danger'}`;
                }
                if (statCookies) {
                    statCookies.textContent = data.cookies ? data.cookies.length : 0;
                }
                if (statRoute) {
                    statRoute.textContent = data.success ? 'Accessible' : 'Blocked';
                    statRoute.className = `fs-4 fw-bold ${data.success ? 'text-success' : 'text-danger'}`;
                }
                if (statProfile) {
                    statProfile.textContent = siteId ? `Site #${siteId}` : 'Persistent';
                }
                if (statsContainer) statsContainer.style.display = 'flex';

                // Live Steps List
                if (data.steps && data.steps.length > 0 && stepsContainer) {
                    stepsContainer.style.display = 'block';
                    stepsContainer.innerHTML = data.steps.map((s, idx) => {
                        const icon = s.status === 'ok' 
                            ? '<i class="bi bi-check-circle-fill text-success me-2"></i>'
                            : (s.status === 'warning' 
                                ? '<i class="bi bi-exclamation-circle-fill text-warning me-2"></i>'
                                : '<i class="bi bi-x-circle-fill text-danger me-2"></i>');
                        const itemClass = s.status === 'error' ? 'list-group-item-danger' : (s.status === 'warning' ? 'list-group-item-warning' : '');
                        return `
                            <div class="list-group-item d-flex justify-content-between align-items-start py-2 ${itemClass}">
                                <div>
                                    <div class="fw-bold">${icon}${idx + 1}. ${s.name}</div>
                                    <div class="text-muted ps-4 small">${s.detail || ''}</div>
                                </div>
                            </div>
                        `;
                    }).join('');
                }

                // Message Alert Banner
                if (messageAlert) {
                    messageAlert.className = `alert ${data.success ? 'alert-success' : 'alert-danger'} mb-3`;
                    messageAlert.innerHTML = `
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-${data.success ? 'check-circle-fill' : 'exclamation-triangle-fill'} fs-5"></i>
                            <strong>${data.message || (data.success ? 'Authentication Verified' : 'Authentication Test Failed')}</strong>
                        </div>
                    `;
                    messageAlert.style.display = 'block';
                }

                // Session Cookies
                if (data.cookies && data.cookies.length > 0 && cookiesContainer && cookiesList) {
                    cookiesList.innerHTML = data.cookies.map(c => 
                        `<span class="badge bg-secondary font-monospace" title="${c.domain || ''}">${c.name}</span>`
                    ).join('');
                    cookiesContainer.style.display = 'block';
                }

                // Screenshot Preview
                if (data.screenshot && screenshotContainer && screenshotImg) {
                    screenshotImg.src = data.screenshot;
                    screenshotContainer.style.display = 'block';
                }

                // Allow retry
                if (btnRetryAuthModal) btnRetryAuthModal.style.display = 'inline-block';

                // Update in-card result preview
                if (authTestResultsContainer) {
                    authTestResultsContainer.style.display = 'block';
                    authTestResultsContainer.innerHTML = `
                        <div class="alert ${data.success ? 'alert-success' : 'alert-danger'} py-2 px-3 small mb-0 d-flex justify-content-between align-items-center shadow-sm">
                            <div class="d-flex align-items-center gap-2 text-truncate me-2">
                                <i class="bi bi-${data.success ? 'check-circle-fill text-success' : 'exclamation-circle-fill text-danger'}"></i>
                                <span class="text-truncate"><strong>${data.success ? 'Verified' : 'Failed'}:</strong> ${data.message || (data.success ? 'Authentication active' : 'Authentication failed')}</span>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 flex-shrink-0" id="btnReopenAuthModal">
                                Diagnostics
                            </button>
                        </div>
                    `;
                    const reopenBtn = document.getElementById('btnReopenAuthModal');
                    if (reopenBtn) {
                        reopenBtn.addEventListener('click', () => authModal.show());
                    }
                }

                if (typeof window.showToast !== 'undefined') {
                    window.showToast(data.success ? 'Authentication verified successfully!' : (data.message || 'Authentication test failed'), data.success ? 'success' : 'danger');
                }

            } catch (err) {
                stopAuthProgress();
                if (loadingState) loadingState.style.display = 'none';
                if (statusBadge) statusBadge.innerHTML = '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Network Error</span>';
                if (messageAlert) {
                    messageAlert.className = 'alert alert-danger mb-3';
                    messageAlert.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-2"></i><strong>Network or Server Error:</strong> ${err.message}`;
                    messageAlert.style.display = 'block';
                }
                if (btnRetryAuthModal) btnRetryAuthModal.style.display = 'inline-block';
            } finally {
                btnTestAuth.disabled = false;
                if (btnTestAuthIcon) btnTestAuthIcon.className = 'bi bi-play-circle-fill';
                if (btnTestAuthText) btnTestAuthText.textContent = 'Test Authentication';
            }
        }

        btnTestAuth.addEventListener('click', function(e) {
            e.preventDefault();
            authModal.show();
            executeAuthTest();
        });

        if (btnRetryAuthModal) {
            btnRetryAuthModal.addEventListener('click', function(e) {
                e.preventDefault();
                executeAuthTest();
            });
        }

        if (btnToggleAuthScreenshot) {
            btnToggleAuthScreenshot.addEventListener('click', function(e) {
                e.preventDefault();
                const card = document.getElementById('authScreenshotCard');
                if (!card) return;
                const isExpanded = card.style.maxHeight === 'none' || card.style.maxHeight === '800px';
                if (isExpanded) {
                    card.style.maxHeight = '250px';
                    btnToggleAuthScreenshot.innerHTML = '<i class="bi bi-arrows-expand me-1"></i> Expand Snapshot';
                } else {
                    card.style.maxHeight = '800px';
                    btnToggleAuthScreenshot.innerHTML = '<i class="bi bi-arrows-collapse me-1"></i> Collapse Snapshot';
                }
            });
        }
    }

    // Exclusions Preset Sync
    const excludedExtensionsInput = document.getElementById('excluded_extensions');
    const exclusionPresets = document.querySelectorAll('.exclusion-preset');

    function syncPresetsFromInput() {
        if (!excludedExtensionsInput) return;
        const currentExts = new Set(
            excludedExtensionsInput.value
                .toLowerCase()
                .split(',')
                .map(s => s.trim().replace(/^\./, ''))
                .filter(Boolean)
        );

        exclusionPresets.forEach(preset => {
            const presetExts = (preset.getAttribute('data-extensions') || '')
                .toLowerCase()
                .split(',')
                .map(s => s.trim().replace(/^\./, ''))
                .filter(Boolean);

            if (presetExts.length > 0) {
                const allPresent = presetExts.every(ext => currentExts.has(ext));
                preset.checked = allPresent;
            }
        });
    }

    if (excludedExtensionsInput && exclusionPresets.length > 0) {
        exclusionPresets.forEach(preset => {
            preset.addEventListener('change', () => {
                const presetExts = (preset.getAttribute('data-extensions') || '')
                    .toLowerCase()
                    .split(',')
                    .map(s => s.trim().replace(/^\./, ''))
                    .filter(Boolean);

                const currentExts = new Set(
                    excludedExtensionsInput.value
                        .toLowerCase()
                        .split(',')
                        .map(s => s.trim().replace(/^\./, ''))
                        .filter(Boolean)
                );

                if (preset.checked) {
                    presetExts.forEach(ext => currentExts.add(ext));
                } else {
                    presetExts.forEach(ext => currentExts.delete(ext));
                }

                excludedExtensionsInput.value = Array.from(currentExts).join(', ');
                syncPresetsFromInput();
            });
        });

        excludedExtensionsInput.addEventListener('input', syncPresetsFromInput);
    }

    // --- SITEMAP SYNC FOREGROUND MODAL LOGIC ---
    const btnOpenSyncSitemapModal = document.getElementById('btnOpenSyncSitemapModal');
    const syncSitemapModalEl = document.getElementById('syncSitemapModal');
    const btnStartSyncSitemap = document.getElementById('btnStartSyncSitemap');
    const btnRetrySyncModal = document.getElementById('btnRetrySyncModal');

    if (btnOpenSyncSitemapModal && syncSitemapModalEl) {
        let syncModal = null;
        try {
            syncModal = bootstrap.Modal.getOrCreateInstance(syncSitemapModalEl);
        } catch (e) {
            syncModal = new bootstrap.Modal(syncSitemapModalEl);
        }

        async function executeSitemapSync() {
            const siteId = window.SiteFormConfig ? window.SiteFormConfig.siteId : 0;
            const sitemapUrlInput = document.getElementById('sitemap_url');
            const customSitemapUrl = sitemapUrlInput ? sitemapUrlInput.value.trim() : '';

            const statusBadge = document.getElementById('syncStatusBadge');
            const stepsContainer = document.getElementById('syncStepsContainer');
            const statsContainer = document.getElementById('syncStatsContainer');
            const deltaContainer = document.getElementById('syncDeltaContainer');
            const deltaList = document.getElementById('syncDeltaList');
            const loadingState = document.getElementById('syncLoadingState');
            const btnViewPages = document.getElementById('btnViewSyncedPages');
            const exclusionNotice = document.getElementById('syncExclusionNotice');
            const exclusionText = document.getElementById('syncExclusionText');

            // Reset UI
            statusBadge.innerHTML = '<span class="badge bg-primary"><span class="spinner-border spinner-border-sm me-1"></span>Syncing...</span>';
            loadingState.style.display = 'block';
            stepsContainer.style.display = 'none';
            statsContainer.style.display = 'none';
            deltaContainer.style.display = 'none';
            exclusionNotice.style.display = 'none';
            btnViewPages.style.display = 'none';
            btnRetrySyncModal.style.display = 'none';

            try {
                const response = await fetch('/api/sync_sitemap.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        site_id: siteId,
                        sitemap_url: customSitemapUrl
                    })
                });

                const data = await response.json();
                loadingState.style.display = 'none';

                if (data.success) {
                    statusBadge.innerHTML = '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Completed</span>';

                    // Update sitemap_url input field on the page if newly resolved
                    if (data.resolved_sitemap_url && sitemapUrlInput) {
                        sitemapUrlInput.value = data.resolved_sitemap_url;
                    }

                    // Render Steps
                    if (data.steps && data.steps.length > 0) {
                        stepsContainer.style.display = 'block';
                        stepsContainer.innerHTML = data.steps.map((s, idx) => {
                            const icon = s.status === 'ok' ? '<i class="bi bi-check-circle-fill text-success me-2"></i>'
                                : (s.status === 'warning' ? '<i class="bi bi-exclamation-circle-fill text-warning me-2"></i>'
                                : '<i class="bi bi-x-circle-fill text-danger me-2"></i>');
                            return `
                                <div class="list-group-item d-flex justify-content-between align-items-start py-2">
                                    <div>
                                        <div class="fw-bold">${icon}${idx + 1}. ${s.name}</div>
                                        <div class="text-muted ps-4">${s.detail || ''}</div>
                                    </div>
                                </div>
                            `;
                        }).join('');
                    }

                    // Render Stats
                    const stats = data.stats || {};
                    document.getElementById('statTotalParsed').textContent = stats.total_parsed || 0;
                    document.getElementById('statNewAdded').textContent = `+${stats.new_added || 0}`;
                    document.getElementById('statExistingKept').textContent = stats.existing_kept || 0;
                    document.getElementById('statStaleRemoved').textContent = `-${stats.stale_removed || 0}`;
                    statsContainer.style.display = 'flex';

                    // Exclusions notice
                    if (stats.excluded_by_extension && stats.excluded_by_extension > 0) {
                        exclusionNotice.style.display = 'block';
                        exclusionText.textContent = `${stats.excluded_by_extension} URL(s) in the sitemap matched file extension exclusion rules and were marked as 'excluded'.`;
                    }

                    // Delta Details List
                    const preview = data.delta_preview || {};
                    let deltaHtml = '';
                    if (preview.added && preview.added.length > 0) {
                        deltaHtml += `<div class="text-success fw-bold mb-1">+ New Pages Added (${preview.total_added}):</div>`;
                        preview.added.forEach(u => {
                            deltaHtml += `<div class="text-success ps-2 text-truncate">+ ${u}</div>`;
                        });
                        if (preview.total_added > preview.added.length) {
                            deltaHtml += `<div class="text-muted ps-2 font-italic small">... and ${preview.total_added - preview.added.length} more new URLs</div>`;
                        }
                    }
                    if (preview.removed && preview.removed.length > 0) {
                        deltaHtml += `<div class="text-danger fw-bold mt-2 mb-1">- Stale Pages Pruned (${preview.total_removed}):</div>`;
                        preview.removed.forEach(u => {
                            deltaHtml += `<div class="text-danger ps-2 text-truncate">- ${u}</div>`;
                        });
                        if (preview.total_removed > preview.removed.length) {
                            deltaHtml += `<div class="text-muted ps-2 font-italic small">... and ${preview.total_removed - preview.removed.length} more stale URLs</div>`;
                        }
                    }
                    if (!preview.added?.length && !preview.removed?.length) {
                        deltaHtml = '<div class="text-muted py-2"><i class="bi bi-check2-all me-1 text-success"></i> Page inventory is already identical to the sitemap. No new or stale pages detected.</div>';
                    }

                    deltaList.innerHTML = deltaHtml;
                    deltaContainer.style.display = 'block';

                    // Enable "View Site Pages" button
                    btnViewPages.style.display = 'inline-block';

                    if (typeof window.showToast !== 'undefined') {
                        window.showToast(`Sitemap synced! +${stats.new_added || 0} pages added, -${stats.stale_removed || 0} pruned.`, 'success');
                    }
                } else {
                    statusBadge.innerHTML = '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Failed</span>';
                    stepsContainer.style.display = 'block';
                    stepsContainer.innerHTML = (data.steps || []).map((s, idx) => `
                        <div class="list-group-item list-group-item-danger d-flex justify-content-between align-items-start py-2">
                            <div>
                                <div class="fw-bold"><i class="bi bi-x-circle-fill text-danger me-2"></i>${idx + 1}. ${s.name}</div>
                                <div class="text-danger ps-4">${s.detail || ''}</div>
                            </div>
                        </div>
                    `).join('') || `<div class="alert alert-danger mb-0">${data.error || 'Unknown sitemap error'}</div>`;

                    btnRetrySyncModal.style.display = 'inline-block';
                    if (typeof window.showToast !== 'undefined') {
                        window.showToast(data.error || 'Failed to sync sitemap', 'danger');
                    }
                }
            } catch (err) {
                loadingState.style.display = 'none';
                statusBadge.innerHTML = '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Network Error</span>';
                stepsContainer.style.display = 'block';
                stepsContainer.innerHTML = `<div class="alert alert-danger mb-0">Connection or server error: ${err.message}</div>`;
                btnRetrySyncModal.style.display = 'inline-block';
            }
        }

        btnOpenSyncSitemapModal.addEventListener('click', function(e) {
            e.preventDefault();
            syncModal.show();
            executeSitemapSync();
        });

        if (btnStartSyncSitemap) {
            btnStartSyncSitemap.addEventListener('click', executeSitemapSync);
        }
        if (btnRetrySyncModal) {
            btnRetrySyncModal.addEventListener('click', executeSitemapSync);
        }
    }

    // --- Active Tab Persistence ---
    const siteTabsEl = document.getElementById('siteTabs');
    const activeTabInput = document.getElementById('activeTabInput');
    const siteId = window.SiteFormConfig ? window.SiteFormConfig.siteId : 0;

    if (siteTabsEl) {
        siteTabsEl.addEventListener('shown.bs.tab', function(e) {
            const target = e.target.getAttribute('data-bs-target');
            const tabId = target ? target.replace('#', '') : '';
            if (tabId) {
                if (activeTabInput) activeTabInput.value = tabId;
                history.replaceState(null, null, '#' + tabId);
                try { sessionStorage.setItem('site_form_active_tab_' + siteId, tabId); } catch(err){}
            }
        });

        // If page has a URL hash or sessionStorage, switch to it if not server-posted
        const hashTab = window.location.hash ? window.location.hash.replace('#', '') : '';
        let storedTab = '';
        try { storedTab = sessionStorage.getItem('site_form_active_tab_' + siteId); } catch(err){}
        const preferredTab = hashTab || storedTab;

        if (preferredTab && (!activeTabInput || activeTabInput.dataset.serverPosted !== '1')) {
            const tabBtn = siteTabsEl.querySelector(`[data-bs-target="#${preferredTab}"]`);
            if (tabBtn && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                bootstrap.Tab.getOrCreateInstance(tabBtn).show();
            }
        } else if (activeTabInput && activeTabInput.value && activeTabInput.dataset.serverPosted === '1') {
            history.replaceState(null, null, '#' + activeTabInput.value);
            try { sessionStorage.setItem('site_form_active_tab_' + siteId, activeTabInput.value); } catch(err){}
        }
    }

    // Initialize UI
    renderValues();
    renderContentRules();
    renderValuesRules();
    renderWhitelistTags();
    syncPresetsFromInput();
});