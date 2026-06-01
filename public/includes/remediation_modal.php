<?php
/**
 * @file remediation_modal.php
 * @description Reusable modal for marking issues as remediated.
 */
?>
<div class="modal fade" id="remediationModal" tabindex="-1" aria-labelledby="remediationModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="remediationForm">
                <input type="hidden" name="site_id" id="rem_site_id">
                <input type="hidden" name="page_id" id="rem_page_id">
                <input type="hidden" name="hash" id="rem_hash">
                <input type="hidden" name="page_url" id="rem_page_url">
                <input type="hidden" name="instance_index" id="rem_instance_index">
                <input type="hidden" name="issue_code" id="rem_issue_code">
                <input type="hidden" name="action" value="add">

                <div class="modal-header">
                    <h5 class="modal-title" id="remediationModalLabel">Mark as Remediated</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Scope of Remediation</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="scope" id="scope_instance" value="instance" checked>
                            <label class="form-check-label" for="scope_instance">
                                <strong>This Instance Only</strong><br>
                                <small class="text-muted">Only this specific element on this page.</small>
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="scope" id="scope_page" value="page">
                            <label class="form-check-label" for="scope_page">
                                <strong>All Instances on this Page</strong><br>
                                <small class="text-muted">Every occurrence of this issue type on this URL.</small>
                            </label>
                        </div>
                        <div class="form-check mt-2" id="scope_site_container">
                            <input class="form-check-input" type="radio" name="scope" id="scope_site" value="site">
                            <label class="form-check-label" for="scope_site">
                                <strong>Site-wide (Domain)</strong><br>
                                <small class="text-muted">Every occurrence across the entire site (Best for shared templates).</small>
                            </label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Reason / Category</label>
                        <select class="form-select" name="status" id="rem_status">
                            <option value="remediated">Remediated / Content Updated</option>
                            <option value="false_positive">False Positive</option>
                            <option value="wont_fix">Won't Fix / Strategic Choice / Accepted Risk</option>
                            <option value="third_party">Third-Party / External Source</option>
                            <option value="misidentified">Misidentified</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Justification / Notes</label>
                        <textarea class="form-control" name="justification" rows="3" placeholder="Why is this being discounted? (Optional)"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="remediateSubmitBtn">Confirm Remediation</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const remediationModal = document.getElementById('remediationModal');
    const remediationForm = document.getElementById('remediationForm');
    
    if (remediationForm) {
        remediationForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = document.getElementById('remediateSubmitBtn');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Processing...';

            const formData = new FormData(this);
            const siteId = formData.get('site_id');
            const pageId = formData.get('page_id');
            const hash = formData.get('hash');

            if (typeof window.Logger !== 'undefined') window.Logger.info('Remediation Submission', {
                site_id: siteId,
                page_id: pageId,
                hash: hash,
                issue_code: formData.get('issue_code'),
                scope: formData.get('scope'),
                status: formData.get('status')
            });

            const scope = formData.get('scope');
            if (!siteId || (scope === 'instance' && !hash)) {
                if (typeof window.showToast !== 'undefined') window.showToast('Client-side Error: site_id or hash is missing. Please contact support or check the console.', 'danger');
                btn.disabled = false;
                btn.innerHTML = 'Confirm Remediation';
                return;
            }

            fetch('/api/remediate.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const modalEl = document.getElementById('remediationModal');
                    const bModal = bootstrap.Modal.getInstance(modalEl);
                    if (bModal) bModal.hide();

                    btn.disabled = false;
                    btn.innerHTML = 'Confirm Remediation';

                    const instanceIndex = formData.get('instance_index');

                    function checkEmptyState() {
                        const activeCards = document.querySelectorAll('.js-instance-card');
                        if (activeCards.length === 0) {
                            location.reload();
                        }
                    }

                    if (scope === 'instance' && instanceIndex !== '') {
                        const card = document.getElementById('instance-' + instanceIndex);
                        const nav = document.querySelector(`.js-instance-nav[href="#instance-${instanceIndex}"]`);
                        
                        if (card) {
                            card.style.transition = 'all 0.4s ease';
                            card.style.opacity = '0';
                            card.style.transform = 'translateY(-15px)';
                            setTimeout(() => {
                                card.remove();
                                checkEmptyState();
                            }, 450);
                        }
                        if (nav) {
                            nav.style.transition = 'all 0.4s ease';
                            nav.style.opacity = '0';
                            setTimeout(() => nav.remove(), 450);
                        }

                        const totalCount = document.getElementById('js-total-count');
                        const distinctCount = document.getElementById('js-distinct-count');
                        if (totalCount) totalCount.textContent = Math.max(0, parseInt(totalCount.textContent) - 1);
                        if (distinctCount) distinctCount.textContent = Math.max(0, parseInt(distinctCount.textContent) - 1);

                        if (typeof window.showToast !== 'undefined') {
                            window.showToast('Opportunity remediated successfully!', 'success');
                        }
                    } else if (scope === 'page') {
                        const isBrandValue = formData.get('issue_code').startsWith('brand-value-');
                        const cards = document.querySelectorAll('.js-instance-card');
                        const navs = document.querySelectorAll('.js-instance-nav');
                        let removedCount = 0;

                        cards.forEach((card, idx) => {
                            const issueType = card.getAttribute('data-issue-type');
                            if (!isBrandValue || issueType === 'recommendation') {
                                card.style.transition = 'all 0.4s ease';
                                card.style.opacity = '0';
                                card.style.transform = 'translateY(-15px)';
                                setTimeout(() => card.remove(), 450);
                                
                                const nav = navs[idx];
                                if (nav) {
                                    nav.style.transition = 'all 0.4s ease';
                                    nav.style.opacity = '0';
                                    setTimeout(() => nav.remove(), 450);
                                }
                                removedCount++;
                            }
                        });

                        const totalCount = document.getElementById('js-total-count');
                        const distinctCount = document.getElementById('js-distinct-count');
                        if (totalCount) totalCount.textContent = Math.max(0, parseInt(totalCount.textContent) - removedCount);
                        if (distinctCount) distinctCount.textContent = Math.max(0, parseInt(distinctCount.textContent) - removedCount);

                        setTimeout(() => {
                            checkEmptyState();
                        }, 500);

                        if (typeof window.showToast !== 'undefined') {
                            window.showToast('All opportunities on this page remediated successfully!', 'success');
                        }
                    } else {
                        location.reload();
                    }
                } else {
                    if (typeof window.Logger !== 'undefined') window.Logger.error('Server Remediation Error', { data: data });
                    btn.disabled = false;
                    btn.innerHTML = 'Confirm Remediation';
                }
            })
            .catch(error => {
                if (typeof window.Logger !== 'undefined') window.Logger.error('An unexpected error occurred', { error: error });
                btn.disabled = false;
                btn.innerHTML = 'Confirm Remediation';
            });
        });
    }
});

function openRemediationModal(siteId, pageId, code, hash, url, scope = 'instance', instanceIndex = null) {
    document.getElementById('rem_site_id').value = siteId;
    document.getElementById('rem_page_id').value = pageId;
    document.getElementById('rem_issue_code').value = code;
    document.getElementById('rem_hash').value = hash;
    document.getElementById('rem_page_url').value = url;
    document.getElementById('rem_instance_index').value = instanceIndex !== null ? instanceIndex : '';
    
    const isBrandValue = code.startsWith('brand-value-');
    const scopeSiteContainer = document.getElementById('scope_site_container');
    if (scopeSiteContainer) {
        if (isBrandValue) {
            scopeSiteContainer.style.display = 'none';
            if (scope === 'site') scope = 'instance';
        } else {
            scopeSiteContainer.style.display = '';
        }
    }

    // Set scope
    const scopeInstance = document.getElementById('scope_instance');
    const scopePage = document.getElementById('scope_page');
    const scopeSite = document.getElementById('scope_site');
    
    if (scope === 'site') scopeSite.checked = true;
    else if (scope === 'page') scopePage.checked = true;
    else scopeInstance.checked = true;
    
    const myModal = new bootstrap.Modal(document.getElementById('remediationModal'));
    myModal.show();
}
</script>
