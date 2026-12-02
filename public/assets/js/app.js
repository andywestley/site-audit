/**
 * Global Toast Helper (Accessibility Enhanced)
 * @param {string} msg 
 * @param {string} type 'primary', 'success', 'danger', 'warning'
 */
window.showToast = function(msg, type = 'primary') {
    const container = document.getElementById('toastPlacement');
    if (!container) return;

    const toastId = 'toast-' + Date.now();
    
    // Determine accessibility attributes
    // Success/Info are polite, Errors/Warnings are assertive
    const isAssertive = (type === 'danger' || type === 'warning');
    const role = isAssertive ? 'alert' : 'status';
    const ariaLive = isAssertive ? 'assertive' : 'polite';
    
    // Icon mapping
    const icons = {
        success: { class: 'bi-check-circle', label: 'Success' },
        danger: { class: 'bi-exclamation-octagon', label: 'Error' },
        warning: { class: 'bi-exclamation-triangle', label: 'Warning' },
        primary: { class: 'bi-info-circle', label: 'Notification' }
    };
    const icon = icons[type] || icons.primary;

    // Template for the toast
    const toastHtml = `
        <div id="${toastId}" class="toast align-items-center text-white bg-${type} border-0 mb-2" 
             role="${role}" aria-live="${ariaLive}" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center">
                    <span class="visually-hidden">${icon.label}: </span>
                    <i class="bi ${icon.class} me-2" aria-hidden="true"></i>
                    <span>${msg}</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close Notification"></button>
            </div>
        </div>
    `;

    // Inject and show
    container.insertAdjacentHTML('beforeend', toastHtml);
    const toastEl = document.getElementById(toastId);
    
    if (typeof bootstrap !== 'undefined') {
        // WCAG 2.2.1 / COGA: Keep toasts visible until user explicitly dismisses them to prevent vanishing-content time-limit issues
        const bToast = new bootstrap.Toast(toastEl, { autohide: false });
        bToast.show();
        
        // Cleanup DOM after hidden
        toastEl.addEventListener('hidden.bs.toast', () => {
            toastEl.remove();
        });
    } else {
        console.warn("Bootstrap not loaded yet for toast:", msg);
        // Fallback cleanup if bootstrap fails
        setTimeout(() => toastEl.remove(), 6000);
    }
};
 
document.addEventListener('DOMContentLoaded', function() {  
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));  
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {  
            return new bootstrap.Tooltip(tooltipTriggerEl);  
        });  
});