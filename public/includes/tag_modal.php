<?php
/**
 * @file tag_modal.php
 * @description Reusable modal for assigning custom tags to issue occurrences and creating new system or site tags.
 */
?>
<div class="modal fade" id="tagModal" tabindex="-1" aria-labelledby="tagModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form id="tagForm">
                <input type="hidden" name="site_id" id="tag_site_id">
                <input type="hidden" name="page_id" id="tag_page_id">
                <input type="hidden" name="hash" id="tag_hash">
                <input type="hidden" name="page_url" id="tag_page_url">
                <input type="hidden" name="instance_index" id="tag_instance_index">
                <input type="hidden" name="issue_code" id="tag_issue_code">
                <input type="hidden" name="css_selector" id="tag_css_selector">

                <div class="modal-header bg-light">
                    <h2 class="modal-title h5 mb-0" id="tagModalLabel">
                        <i class="bi bi-tag-fill text-primary me-2"></i>Classify &amp; Tag Issue
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <!-- Step 1: Select Tag -->
                    <div class="mb-3">
                        <label class="form-label fw-bold d-flex justify-content-between align-items-center">
                            <span>Select Classification Tag</span>
                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" id="btnToggleNewTagForm" style="font-size: 0.8rem;">
                                <i class="bi bi-plus-lg me-1"></i>New Tag
                            </button>
                        </label>

                        <!-- Tag List Container -->
                        <div id="tagOptionsContainer" class="d-flex flex-column gap-2" style="max-height: 220px; overflow-y: auto;">
                            <!-- Populated dynamically via JS or server -->
                            <div class="text-center text-muted py-3">
                                <span class="spinner-border spinner-border-sm me-1" role="status"></span> Loading tags...
                            </div>
                        </div>
                    </div>

                    <!-- Collapsible Inline New Tag Creator -->
                    <div class="card bg-light border-0 p-3 mb-3 d-none" id="newTagCreatorCard">
                        <h6 class="fw-bold mb-2 small text-uppercase text-muted">Create New Tag</h6>
                        <div class="mb-2">
                            <label class="form-label small mb-1 fw-bold">Tag Name</label>
                            <input type="text" class="form-control form-control-sm" id="newTagName" placeholder="e.g. Content Review, UX Polish">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small mb-1 fw-bold">Color Theme</label>
                            <div class="d-flex gap-2 align-items-center flex-wrap" id="newTagColorPicker">
                                <button type="button" class="btn btn-sm rounded-circle p-0 border border-2 border-dark" data-color="#0d6efd" style="width:24px;height:24px;background-color:#0d6efd;" title="Blue"></button>
                                <button type="button" class="btn btn-sm rounded-circle p-0 border" data-color="#6f42c1" style="width:24px;height:24px;background-color:#6f42c1;" title="Purple"></button>
                                <button type="button" class="btn btn-sm rounded-circle p-0 border" data-color="#fd7e14" style="width:24px;height:24px;background-color:#fd7e14;" title="Orange"></button>
                                <button type="button" class="btn btn-sm rounded-circle p-0 border" data-color="#198754" style="width:24px;height:24px;background-color:#198754;" title="Green"></button>
                                <button type="button" class="btn btn-sm rounded-circle p-0 border" data-color="#d63384" style="width:24px;height:24px;background-color:#d63384;" title="Pink"></button>
                                <button type="button" class="btn btn-sm rounded-circle p-0 border" data-color="#0dcaf0" style="width:24px;height:24px;background-color:#0dcaf0;" title="Cyan"></button>
                                <button type="button" class="btn btn-sm rounded-circle p-0 border" data-color="#6c757d" style="width:24px;height:24px;background-color:#6c757d;" title="Gray"></button>
                                <input type="hidden" id="newTagColor" value="#0d6efd">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small mb-1 fw-bold">Tag Availability Scope</label>
                            <div class="d-flex gap-3">
                                <div class="form-check form-check-inline mb-0">
                                    <input class="form-check-input" type="radio" name="new_tag_scope" id="scope_tag_site" value="site" checked>
                                    <label class="form-check-label small" for="scope_tag_site">This site only</label>
                                </div>
                                <div class="form-check form-check-inline mb-0">
                                    <input class="form-check-input" type="radio" name="new_tag_scope" id="scope_tag_system" value="system">
                                    <label class="form-check-label small" for="scope_tag_system">All sites (System)</label>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-sm btn-light" id="btnCancelNewTag">Cancel</button>
                            <button type="button" class="btn btn-sm btn-primary" id="btnSaveNewTag">Save &amp; Select</button>
                        </div>
                    </div>

                    <!-- Step 2: Scope of Rule -->
                    <div class="mb-3 border-top pt-3">
                        <label class="form-label fw-bold">Scope of Tagging Rule</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="tag_scope" id="tag_scope_instance" value="instance" checked>
                            <label class="form-check-label small" for="tag_scope_instance">
                                <strong>This Instance Only</strong><br>
                                <span class="text-muted">Only this exact element on this page (persists across rescans).</span>
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="tag_scope" id="tag_scope_page" value="page">
                            <label class="form-check-label small" for="tag_scope_page">
                                <strong>All Instances on this Page</strong><br>
                                <span class="text-muted">Every occurrence of this issue code on this page.</span>
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="tag_scope" id="tag_scope_site" value="site">
                            <label class="form-check-label small" for="tag_scope_site">
                                <strong>Site-wide (Domain)</strong><br>
                                <span class="text-muted">Every occurrence of this issue code across the whole site.</span>
                            </label>
                        </div>
                    </div>

                    <!-- CSS Selector Option -->
                    <div class="mb-3 d-none" id="tag_css_selector_container">
                        <div class="card p-2 bg-light border-0">
                            <div class="form-check mb-1">
                                <input class="form-check-input ms-0 me-2" type="checkbox" id="tag_use_css_selector" name="use_css_selector">
                                <label class="form-check-label ms-4 fw-bold small" for="tag_use_css_selector">
                                    Match by Custom CSS Path (Template Scope)
                                </label>
                            </div>
                            <div class="ms-4">
                                <input type="text" class="form-control form-control-sm" id="tag_txt_css_selector" placeholder="e.g. .site-header .nav-link">
                                <small class="text-muted" style="font-size: 0.75rem;">Tag all occurrences matching this CSS selector path across the site.</small>
                            </div>
                        </div>
                    </div>

                    <!-- Live Preview Alert -->
                    <div class="alert alert-info py-2 small mb-0" id="tag_preview_alert" style="display:none;"></div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary" id="tagSubmitBtn">
                        <i class="bi bi-check2 me-1"></i>Apply Tag
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
window.siteCustomTags = window.siteCustomTags || [];

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function loadSiteCustomTags(siteId, callback) {
    const container = document.getElementById('tagOptionsContainer');
    fetch(`/api/tags.php?action=list&site_id=${encodeURIComponent(siteId || '')}`)
        .then(res => {
            if (!res.ok) throw new Error(`HTTP ${res.status}: ${res.statusText}`);
            return res.json();
        })
        .then(data => {
            if (data.success && Array.isArray(data.tags)) {
                window.siteCustomTags = data.tags;
                if (callback) callback(data.tags);
            } else {
                throw new Error(data.error || 'Failed to load tags');
            }
        })
        .catch(err => {
            console.error('Error fetching tags:', err);
            if (container) {
                container.innerHTML = `<div class="alert alert-danger py-2 px-3 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i>Error loading tags: ${escapeHtml(err.message)}</div>`;
            }
        });
}

function renderTagOptions(tags, selectedSlug) {
    const container = document.getElementById('tagOptionsContainer');
    if (!container) return;

    if (!tags || tags.length === 0) {
        container.innerHTML = '<div class="text-muted small p-3 text-center bg-light rounded">No tags available. Click "+ New Tag" above to create one.</div>';
        return;
    }

    let html = '';
    tags.forEach((t, idx) => {
        const isChecked = selectedSlug ? (t.slug === selectedSlug) : (idx === 0);
        const scopeBadge = t.site_id ? '<span class="badge bg-secondary-subtle text-secondary border px-1" style="font-size:0.65rem;">Site</span>' : '<span class="badge bg-primary-subtle text-primary border px-1" style="font-size:0.65rem;">System</span>';
        
        html += `
            <label class="card p-2 border shadow-sm cursor-pointer mb-1 text-start" style="cursor: pointer;">
                <div class="d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-2">
                        <input class="form-check-input m-0" type="radio" name="selected_tag_slug" value="${escapeHtml(t.slug)}" ${isChecked ? 'checked' : ''}>
                        <span class="badge" style="background-color: ${escapeHtml(t.color)}; color: #fff; font-size: 0.85rem;">
                            ${escapeHtml(t.name)}
                        </span>
                        ${scopeBadge}
                    </div>
                    ${t.description ? `<small class="text-muted text-truncate ms-2" style="font-size:0.75rem; max-width: 200px;">${escapeHtml(t.description)}</small>` : ''}
                </div>
            </label>
        `;
    });
    container.innerHTML = html;

    // Attach change listeners to trigger preview
    container.querySelectorAll('input[name="selected_tag_slug"]').forEach(radio => {
        radio.addEventListener('change', updateTagPreview);
    });
}

function updateTagPreview() {
    const siteId = document.getElementById('tag_site_id').value;
    const pageId = document.getElementById('tag_page_id').value;
    const hash = document.getElementById('tag_hash').value;
    const pageUrl = document.getElementById('tag_page_url').value;
    const issueCode = document.getElementById('tag_issue_code').value;
    const scope = document.querySelector('input[name="tag_scope"]:checked')?.value || 'instance';
    const useCss = document.getElementById('tag_use_css_selector')?.checked;
    const cssSelector = useCss ? document.getElementById('tag_txt_css_selector')?.value : '';
    const selectedTag = document.querySelector('input[name="selected_tag_slug"]:checked')?.value;
    const alertBox = document.getElementById('tag_preview_alert');

    if (!siteId || !hash || !selectedTag || !alertBox) return;

    const formData = new FormData();
    formData.append('action', 'preview');
    formData.append('site_id', siteId);
    formData.append('page_id', pageId);
    formData.append('hash', hash);
    formData.append('page_url', pageUrl);
    formData.append('issue_code', issueCode);
    formData.append('scope', scope);
    formData.append('tag_slug', selectedTag);
    if (cssSelector) formData.append('css_selector', cssSelector);

    fetch('/api/tags.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const count = data.affected_issues || 1;
            alertBox.style.display = 'block';
            alertBox.innerHTML = `<i class="bi bi-info-circle me-1"></i>This rule will tag <strong>${count} occurrence(s)</strong> across the site.`;
        }
    })
    .catch(() => {
        alertBox.style.display = 'none';
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const tagModal = document.getElementById('tagModal');
    if (!tagModal) return;

    // Global event delegation for tag buttons
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('[data-tag-btn]');
        if (btn) {
            e.preventDefault();
            const d = btn.dataset;
            openTagModal(
                d.siteId || '',
                d.pageId || null,
                d.code || '',
                d.hash || '',
                d.url || '',
                d.scope || 'instance',
                (d.index !== undefined && d.index !== '') ? parseInt(d.index, 10) : null,
                d.selector || null
            );
        }
    });

    const btnToggleNew = document.getElementById('btnToggleNewTagForm');
    const newTagCard = document.getElementById('newTagCreatorCard');
    const btnCancelNew = document.getElementById('btnCancelNewTag');
    const btnSaveNew = document.getElementById('btnSaveNewTag');
    const colorPicker = document.getElementById('newTagColorPicker');
    const newTagColorInput = document.getElementById('newTagColor');
    const useCssSelectorCheckbox = document.getElementById('tag_use_css_selector');
    const txtCssSelector = document.getElementById('tag_txt_css_selector');
    const cssContainer = document.getElementById('tag_css_selector_container');

    if (btnToggleNew && newTagCard) {
        btnToggleNew.addEventListener('click', () => {
            newTagCard.classList.toggle('d-none');
            if (!newTagCard.classList.contains('d-none')) {
                document.getElementById('newTagName')?.focus();
            }
        });
    }

    if (btnCancelNew && newTagCard) {
        btnCancelNew.addEventListener('click', () => {
            newTagCard.classList.add('d-none');
        });
    }

    if (colorPicker) {
        colorPicker.querySelectorAll('button[data-color]').forEach(btn => {
            btn.addEventListener('click', () => {
                colorPicker.querySelectorAll('button').forEach(b => b.classList.remove('border-dark', 'border-2'));
                btn.classList.add('border-dark', 'border-2');
                if (newTagColorInput) newTagColorInput.value = btn.dataset.color;
            });
        });
    }

    if (btnSaveNew) {
        btnSaveNew.addEventListener('click', () => {
            const name = document.getElementById('newTagName')?.value.trim();
            const color = newTagColorInput?.value || '#0d6efd';
            const scope = document.querySelector('input[name="new_tag_scope"]:checked')?.value || 'site';
            const siteId = document.getElementById('tag_site_id')?.value;

            if (!name) {
                alert('Please enter a tag name');
                return;
            }

            const fd = new FormData();
            fd.append('action', 'create_tag');
            fd.append('name', name);
            fd.append('color', color);
            fd.append('tag_scope', scope);
            fd.append('site_id', siteId);

            fetch('/api/tags.php', {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(res => {
                if (res.success && res.tag) {
                    loadSiteCustomTags(siteId, (tags) => {
                        renderTagOptions(tags, res.tag.slug);
                        newTagCard.classList.add('d-none');
                        document.getElementById('newTagName').value = '';
                        updateTagPreview();
                    });
                } else {
                    alert(res.error || 'Failed to create tag');
                }
            })
            .catch(err => alert('Network error creating tag: ' + err.message));
        });
    }

    // Scope change events
    document.querySelectorAll('input[name="tag_scope"]').forEach(r => {
        r.addEventListener('change', function() {
            if (this.value === 'site') {
                if (cssContainer) cssContainer.classList.remove('d-none');
            } else {
                if (cssContainer) cssContainer.classList.add('d-none');
                if (useCssSelectorCheckbox) useCssSelectorCheckbox.checked = false;
            }
            updateTagPreview();
        });
    });

    if (useCssSelectorCheckbox && txtCssSelector) {
        useCssSelectorCheckbox.addEventListener('change', function() {
            txtCssSelector.disabled = !this.checked;
            updateTagPreview();
        });
        txtCssSelector.addEventListener('input', updateTagPreview);
    }

    // Tag Form Submit
    const tagForm = document.getElementById('tagForm');
    if (tagForm) {
        tagForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const submitBtn = document.getElementById('tagSubmitBtn');
            const selectedTag = document.querySelector('input[name="selected_tag_slug"]:checked')?.value;
            if (!selectedTag) {
                alert('Please select a tag');
                return;
            }

            const siteId = document.getElementById('tag_site_id').value;
            const pageId = document.getElementById('tag_page_id').value;
            const hash = document.getElementById('tag_hash').value;
            const pageUrl = document.getElementById('tag_page_url').value;
            const issueCode = document.getElementById('tag_issue_code').value;
            const scope = document.querySelector('input[name="tag_scope"]:checked')?.value || 'instance';
            const useCss = document.getElementById('tag_use_css_selector')?.checked;
            const cssSelector = useCss ? document.getElementById('tag_txt_css_selector')?.value : '';
            const instanceIndex = document.getElementById('tag_instance_index')?.value;

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Applying...';

            const fd = new FormData();
            fd.append('action', 'add_rule');
            fd.append('site_id', siteId);
            fd.append('page_id', pageId);
            fd.append('hash', hash);
            fd.append('page_url', pageUrl);
            fd.append('issue_code', issueCode);
            fd.append('scope', scope);
            fd.append('tag_slug', selectedTag);
            if (cssSelector) fd.append('css_selector', cssSelector);

            fetch('/api/tags.php', {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(res => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>Apply Tag';
                if (res.success) {
                    // Update DOM badge on instance card
                    const tagObj = (window.siteCustomTags || []).find(t => t.slug === selectedTag);
                    if (instanceIndex !== undefined && instanceIndex !== '') {
                        const instanceCard = document.getElementById(`instance-${instanceIndex}`);
                        if (instanceCard && tagObj) {
                            const badgeContainer = instanceCard.querySelector('.js-instance-tag-container');
                            if (badgeContainer) {
                                const newBadge = document.createElement('span');
                                newBadge.className = 'badge me-1';
                                newBadge.style.backgroundColor = tagObj.color;
                                newBadge.style.color = '#fff';
                                newBadge.innerHTML = `<i class="bi bi-tag-fill me-1"></i>${escapeHtml(tagObj.name)}`;
                                badgeContainer.appendChild(newBadge);
                            }
                        }
                    }
                    const modalInst = bootstrap.Modal.getInstance(tagModal);
                    if (modalInst) modalInst.hide();
                    // If on details/occurrences view, reload or show toast
                    if (typeof window.showToast === 'function') {
                        window.showToast(`Issue tagged as "${tagObj ? tagObj.name : selectedTag}"`);
                    } else {
                        window.location.reload();
                    }
                } else {
                    alert(res.error || 'Failed to apply tag');
                }
            })
            .catch(err => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>Apply Tag';
                alert('Error applying tag: ' + err.message);
            });
        });
    }
});

function openTagModal(siteId, pageId, code, hash, url, scope = 'instance', instanceIndex = null, cssSelector = null) {
    const siteInput = document.getElementById('tag_site_id');
    if (!siteInput) return;

    siteInput.value = siteId;
    document.getElementById('tag_page_id').value = pageId || '';
    document.getElementById('tag_issue_code').value = code || '';
    document.getElementById('tag_hash').value = hash || '';
    document.getElementById('tag_page_url').value = url || '';
    document.getElementById('tag_instance_index').value = (instanceIndex !== null && instanceIndex !== undefined) ? instanceIndex : '';

    const cssSelField = document.getElementById('tag_css_selector');
    const cssInput = document.getElementById('tag_txt_css_selector');
    const cssContainer = document.getElementById('tag_css_selector_container');
    const useCssCheckbox = document.getElementById('tag_use_css_selector');

    if (cssSelector && cssSelector.trim() !== '') {
        if (cssSelField) cssSelField.value = cssSelector;
        if (cssInput) cssInput.value = cssSelector;
    } else {
        if (cssSelField) cssSelField.value = '';
        if (cssInput) cssInput.value = '';
    }

    if (scope === 'site' && cssContainer) {
        cssContainer.classList.remove('d-none');
    }

    const scopeRadio = document.getElementById(`tag_scope_${scope}`) || document.getElementById('tag_scope_instance');
    if (scopeRadio) scopeRadio.checked = true;

    const container = document.getElementById('tagOptionsContainer');
    if (container) {
        container.innerHTML = `
            <div class="text-center text-muted py-3">
                <span class="spinner-border spinner-border-sm me-1" role="status"></span> Loading tags...
            </div>
        `;
    }

    loadSiteCustomTags(siteId, (tags) => {
        renderTagOptions(tags);
        updateTagPreview();
    });

    const modalEl = document.getElementById('tagModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }
}
</script>
