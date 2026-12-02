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
                <input type="hidden" name="css_selector" id="rem_css_selector">
                <input type="hidden" name="action" value="add">

                <div class="modal-header">
                    <h2 class="modal-title h5" id="remediationModalLabel">Mark as Remediated</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <fieldset class="border-0 p-0 m-0">
                        <legend class="visually-hidden">Remediation Scope and Justification</legend>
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

                        <div class="mb-3 d-none" id="css_selector_option_container">
                            <div class="card p-2 bg-light border-0">
                                <div class="form-check mb-1">
                                    <input class="form-check-input ms-0 me-2" type="checkbox" id="use_css_selector" name="use_css_selector">
                                    <label class="form-check-label ms-4 fw-bold" for="use_css_selector">
                                        Match by Custom CSS Path
                                    </label>
                                </div>
                                <div class="ms-4">
                                    <input type="text" class="form-control form-control-sm" id="txt_css_selector" placeholder="e.g. .rounded-circle">
                                    <small class="text-muted small">Target all elements matching this CSS selector path (useful for shared template issues).</small>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-info py-2 small mb-3" id="remediation_preview_alert" style="display:none;"></div>

                        <div class="mb-3">
                            <label class="form-label fw-bold" for="rem_status">Reason / Category</label>
                            <select class="form-select" name="status" id="rem_status">
                                <optgroup label="Remediation Actions">
                                    <option value="remediated">Remediated / Content Fixed</option>
                                    <option value="false_positive">False Positive / Scanner Inaccuracy</option>
                                    <option value="misidentified">Misidentified Element</option>
                                </optgroup>
                                <optgroup label="Accessibility Statement Exemptions (Public)">
                                    <option value="third_party">Third-Party Component / Hosted Platform (Section 6c)</option>
                                    <option value="user_generated">User-Generated Content (Section 6c)</option>
                                    <option value="disproportionate_burden">Disproportionate Burden (PSBAR Reg 7 - Section 6b)</option>
                                </optgroup>
                                <optgroup label="Internal Decisions">
                                    <option value="accepted_risk">Internal Accepted Risk (Do not claim in statement)</option>
                                </optgroup>
                            </select>
                        </div>

                        <!-- Third-Party Component Details -->
                        <div class="mb-3 d-none" id="rem_third_party_container">
                            <div class="card p-3 bg-light border-0">
                                <label class="form-label fw-bold mb-1" for="rem_vendor_name">Third-Party Service / App Name</label>
                                <input type="text" class="form-control form-control-sm mb-2" id="rem_vendor_name" name="vendor_name" list="vendor_suggestions" placeholder="e.g. JudgeMe Reviews, Shopify Core, Faire Widget">
                                <?php
                                $modalVendors = \App\ReportRepository::DEFAULT_THIRD_PARTY_SYSTEMS;
                                $modalSiteId = (int)($siteId ?? ($site['id'] ?? 0));
                                if ($modalSiteId > 0 && isset($db)) {
                                    try {
                                        $tempRepo = new \App\ReportRepository($db);
                                        $modalVendors = $tempRepo->getThirdPartySystems($modalSiteId);
                                    } catch (\Throwable $e) {}
                                }
                                ?>
                                <datalist id="vendor_suggestions">
                                    <?php foreach ($modalVendors as $mv): ?>
                                        <option value="<?= htmlspecialchars($mv) ?>">
                                    <?php endforeach; ?>
                                </datalist>
                                <div class="alert alert-info py-2 small mb-0">
                                    <i class="bi bi-info-circle me-1"></i><strong>Accessibility Statement Impact:</strong> Will be documented in <strong>Section 6(c) Content Out of Scope</strong> as third-party content outside direct editorial control.
                                </div>
                            </div>
                        </div>

                        <!-- Disproportionate Burden Notice -->
                        <div class="alert alert-warning py-2 small mb-3 d-none" id="rem_burden_alert">
                            <i class="bi bi-shield-exclamation me-1"></i><strong>Statutory Requirement (PSBAR Reg 7):</strong> Under Regulation 7, claiming disproportionate burden requires demonstrating that the cost/effort to remediate outweighs the benefit to disabled users. Please provide a clear technical or financial explanation in the justification below.
                        </div>

                        <!-- User-Generated Content Notice -->
                        <div class="alert alert-info py-2 small mb-3 d-none" id="rem_ugc_alert">
                            <i class="bi bi-info-circle me-1"></i><strong>Accessibility Statement Impact:</strong> Will be documented in <strong>Section 6(c) User-Generated & Archive Content</strong> as exempt user contributions.
                        </div>

                        <!-- Accepted Risk Notice -->
                        <div class="alert alert-secondary py-2 small mb-3 d-none" id="rem_risk_alert">
                            <i class="bi bi-check-circle me-1"></i><strong>Internal Decision:</strong> This issue will be discounted from active audit findings but will <strong>not</strong> be claimed as a statutory exemption in your public accessibility statement.
                        </div>

                        <!-- Non-Accessibility Item Notice -->
                        <div class="alert alert-light border py-1 small text-muted mb-3 d-none" id="rem_non_a11y_note">
                            <i class="bi bi-gear me-1"></i>Brand values, marketing guidance, and SEO items are excluded from statutory accessibility statements.
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold" for="rem_justification">Justification / Notes</label>
                            <textarea class="form-control" name="justification" id="rem_justification" rows="3" placeholder="Why is this being discounted? (Required for Disproportionate Burden / Third-Party exemptions)"></textarea>
                        </div>
                    </fieldset>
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
    const useCssSelectorCheckbox = document.getElementById('use_css_selector');
    const txtCssSelector = document.getElementById('txt_css_selector');
    const remCssSelectorHidden = document.getElementById('rem_css_selector');
    const previewAlert = document.getElementById('remediation_preview_alert');
    let previewTimeout = null;

    function updateRemediationPreview() {
        if (!remediationForm) return;
        const formData = new FormData(remediationForm);
        
        // Use CSS selector if checkbox is checked and visible
        const isSelectorChecked = useCssSelectorCheckbox && useCssSelectorCheckbox.checked && !useCssSelectorCheckbox.closest('#css_selector_option_container').classList.contains('d-none');
        if (!isSelectorChecked) {
            formData.set('css_selector', '');
        } else {
            formData.set('css_selector', txtCssSelector ? txtCssSelector.value : '');
        }

        formData.set('action', 'preview');

        fetch('/api/remediate.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success && typeof data.total !== 'undefined') {
                const scope = formData.get('scope');
                let msg = '';
                previewAlert.className = 'alert alert-info py-2 small mb-3';
                
                let impactHtml = '';
                if (data.score_impact && data.score_impact > 0) {
                    impactHtml = `<div class="mt-2 text-success fw-bold"><i class="bi bi-arrow-up-circle-fill me-1"></i>Estimated Page Score Lift: +${data.score_impact} pts</div>`;
                }

                if (data.total === 0) {
                    previewAlert.className = 'alert alert-warning py-2 small mb-3';
                    msg = `<strong>Warning:</strong> No active issues found matching this filter.`;
                } else if (scope === 'instance') {
                    msg = `This action affects <strong>1 issue</strong> (this instance only).${impactHtml}<span class="text-muted">(Note: There are ${data.total} total matching issues across the site.)</span>`;
                } else if (scope === 'page') {
                    msg = `This action affects <strong>${data.page} issue(s)</strong> on this page.${impactHtml}<span class="text-muted">(Note: There are ${data.other} matching issues on other pages.)</span>`;
                } else if (scope === 'site') {
                    msg = `This action affects <strong>${data.total} issue(s)</strong> site-wide.${impactHtml}<span class="text-muted">(${data.page} on this page, and ${data.other} on other pages.)</span>`;
                }
                
                previewAlert.innerHTML = msg;
                previewAlert.style.display = 'block';
            } else {
                previewAlert.style.display = 'none';
            }
        })
        .catch(err => {
            console.error('Preview error:', err);
            previewAlert.style.display = 'none';
        });
    }

    function debouncedUpdatePreview() {
        if (previewTimeout) clearTimeout(previewTimeout);
        previewTimeout = setTimeout(updateRemediationPreview, 250);
    }

    // Attach event listeners for updating preview live
    if (remediationForm) {
        remediationForm.querySelectorAll('input[name="scope"]').forEach(radio => {
            radio.addEventListener('change', function() {
                const cssContainer = document.getElementById('css_selector_option_container');
                const scopeSite = document.getElementById('scope_site');
                const hasSelector = document.getElementById('rem_css_selector').value.trim() !== '';
                if (cssContainer && scopeSite) {
                    if (hasSelector && scopeSite.checked) {
                        cssContainer.classList.remove('d-none');
                    } else {
                        cssContainer.classList.add('d-none');
                    }
                }
                updateRemediationPreview();
            });
        });
        if (useCssSelectorCheckbox) {
            useCssSelectorCheckbox.addEventListener('change', function() {
                if (txtCssSelector) {
                    txtCssSelector.disabled = !this.checked;
                    if (this.checked) {
                        remCssSelectorHidden.value = txtCssSelector.value;
                    } else {
                        remCssSelectorHidden.value = '';
                    }
                }
                updateRemediationPreview();
            });
        }
        if (txtCssSelector) {
            txtCssSelector.addEventListener('input', function() {
                if (remCssSelectorHidden) {
                    remCssSelectorHidden.value = this.value;
                }
                debouncedUpdatePreview();
            });
        }

        const remStatusSelect = document.getElementById('rem_status');
        const thirdPartyContainer = document.getElementById('rem_third_party_container');
        const burdenAlert = document.getElementById('rem_burden_alert');
        const ugcAlert = document.getElementById('rem_ugc_alert');
        const riskAlert = document.getElementById('rem_risk_alert');

        function updateStatusGuidance() {
            if (!remStatusSelect) return;
            const val = remStatusSelect.value;
            if (thirdPartyContainer) thirdPartyContainer.classList.toggle('d-none', val !== 'third_party');
            if (burdenAlert) burdenAlert.classList.toggle('d-none', val !== 'disproportionate_burden' && val !== 'wont_fix');
            if (ugcAlert) ugcAlert.classList.toggle('d-none', val !== 'user_generated');
            if (riskAlert) riskAlert.classList.toggle('d-none', val !== 'accepted_risk');
        }

        if (remStatusSelect) {
            remStatusSelect.addEventListener('change', function() {
                updateStatusGuidance();
                debouncedUpdatePreview();
            });
        }
    }
    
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

            const isSelectorChecked = useCssSelectorCheckbox && useCssSelectorCheckbox.checked && !useCssSelectorCheckbox.closest('#css_selector_option_container').classList.contains('d-none');
            if (!isSelectorChecked) {
                formData.set('css_selector', '');
            } else {
                formData.set('css_selector', txtCssSelector ? txtCssSelector.value : '');
            }

            if (typeof window.Logger !== 'undefined') window.Logger.info('Remediation Submission', {
                site_id: siteId,
                page_id: pageId,
                hash: hash,
                issue_code: formData.get('issue_code'),
                scope: formData.get('scope'),
                status: formData.get('status'),
                css_selector: formData.get('css_selector')
            });

            const remStatus = formData.get('status');
            const vendorInput = document.getElementById('rem_vendor_name');
            const vendorName = vendorInput ? vendorInput.value.trim() : '';
            let justification = (formData.get('justification') || '').trim();
            if (remStatus === 'third_party' && vendorName) {
                if (!justification.startsWith('[' + vendorName + ']')) {
                    justification = `[${vendorName}] ${justification}`.trim();
                    formData.set('justification', justification);
                }
            }

            const scope = formData.get('scope');
            if (!siteId || (scope === 'instance' && !hash)) {
                if (typeof window.showToast !== 'undefined') window.showToast('Client-side Error: site_id or hash is missing. Please contact support or check the console.', 'danger');
                btn.disabled = false;
                btn.innerHTML = 'Confirm Remediation';
                return;
            }

            formData.set('action', 'add'); // Ensure action is add

            fetch('/api/remediate.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (data.vendors && Array.isArray(data.vendors) && siteId) {
                        window.siteVendorsCache = window.siteVendorsCache || {};
                        window.siteVendorsCache[siteId] = data.vendors;
                        if (typeof updateVendorSuggestionsDatalist === 'function') {
                            updateVendorSuggestionsDatalist(data.vendors);
                        }
                    }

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

    // Global event delegation for remediation buttons
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('[data-remediate-btn]');
        if (btn) {
            e.preventDefault();
            const d = btn.dataset;
            if (typeof window.Logger !== 'undefined') {
                window.Logger.info('Opening remediation modal', { hash: d.hash, code: d.code });
            }
            openRemediationModal(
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

    // Expose the update function globally so it can be called on modal open
    window.updateRemediationPreview = updateRemediationPreview;
});

function openRemediationModal(siteId, pageId, code, hash, url, scope = 'instance', instanceIndex = null, cssSelector = null) {
    document.getElementById('rem_site_id').value = siteId;
    document.getElementById('rem_page_id').value = pageId;
    document.getElementById('rem_issue_code').value = code;
    document.getElementById('rem_hash').value = hash;
    document.getElementById('rem_page_url').value = url;
    document.getElementById('rem_instance_index').value = instanceIndex !== null ? instanceIndex : '';
    
    // Set CSS selector
    const cssSelField = document.getElementById('rem_css_selector');
    const cssContainer = document.getElementById('css_selector_option_container');
    const cssInput = document.getElementById('txt_css_selector');
    const cssCheckbox = document.getElementById('use_css_selector');

    const hasSelector = cssSelector && cssSelector.trim() !== '';
    if (hasSelector) {
        cssSelField.value = cssSelector;
        if (cssInput) {
            cssInput.value = cssSelector;
            cssInput.disabled = false;
        }
        cssCheckbox.checked = true; // Default to checked if present
    } else {
        cssSelField.value = '';
        if (cssInput) {
            cssInput.value = '';
            cssInput.disabled = true;
        }
        cssCheckbox.checked = false;
    }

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

    // Set initial visibility of CSS selector option container
    if (hasSelector && scopeSite.checked) {
        cssContainer.classList.remove('d-none');
    } else {
        cssContainer.classList.add('d-none');
    }
    
    // Reset status and justification fields
    const remStatusSelect = document.getElementById('rem_status');
    if (remStatusSelect) {
        remStatusSelect.value = 'remediated';
    }
    const remVendorInput = document.getElementById('rem_vendor_name');
    if (remVendorInput) remVendorInput.value = '';
    const remJustification = document.getElementById('rem_justification');
    if (remJustification) remJustification.value = '';

    const thirdPartyContainer = document.getElementById('rem_third_party_container');
    if (thirdPartyContainer) thirdPartyContainer.classList.add('d-none');
    const burdenAlert = document.getElementById('rem_burden_alert');
    if (burdenAlert) burdenAlert.classList.add('d-none');
    const ugcAlert = document.getElementById('rem_ugc_alert');
    if (ugcAlert) ugcAlert.classList.add('d-none');
    const riskAlert = document.getElementById('rem_risk_alert');
    if (riskAlert) riskAlert.classList.add('d-none');

    const nonA11yNote = document.getElementById('rem_non_a11y_note');
    if (nonA11yNote) {
        const isNonA11y = /^(brand-|brand-value-|seo-|meta-|og-|nlp-|content-|render-blocking|lighthouse-|insights?-)/i.test(code);
        nonA11yNote.classList.toggle('d-none', !isNonA11y);
    }

    // Hide preview alert initially and trigger live preview update
    const previewAlert = document.getElementById('remediation_preview_alert');
    if (previewAlert) previewAlert.style.display = 'none';
    
    // Dynamically refresh vendor suggestions for this site
    window.siteVendorsCache = window.siteVendorsCache || {};
    if (window.siteVendorsCache[siteId]) {
        updateVendorSuggestionsDatalist(window.siteVendorsCache[siteId]);
    } else if (siteId) {
        fetch(`/api/site_vendors.php?site_id=${siteId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success && Array.isArray(data.vendors)) {
                    window.siteVendorsCache[siteId] = data.vendors;
                    updateVendorSuggestionsDatalist(data.vendors);
                }
            })
            .catch(() => {});
    }

    const myModal = new bootstrap.Modal(document.getElementById('remediationModal'));
    myModal.show();

    // Trigger update preview on open
    setTimeout(() => {
        if (window.updateRemediationPreview) window.updateRemediationPreview();
    }, 200);
}

function updateVendorSuggestionsDatalist(vendors) {
    const datalist = document.getElementById('vendor_suggestions');
    if (!datalist || !Array.isArray(vendors)) return;
    datalist.innerHTML = '';
    vendors.forEach(v => {
        const opt = document.createElement('option');
        opt.value = v;
        datalist.appendChild(opt);
    });
}
</script>
