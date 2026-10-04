// Theme Toggle
function initTheme() {
    const saved = localStorage.getItem('site_audit_docs_theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    const theme = saved || (prefersDark ? 'dark' : 'light');
    setTheme(theme);
}

function setTheme(theme) {
    document.documentElement.setAttribute('data-bs-theme', theme);
    localStorage.setItem('site_audit_docs_theme', theme);
    const icon = document.getElementById('theme-icon');
    if (icon) {
        icon.className = theme === 'dark' ? 'bi bi-moon-stars-fill' : 'bi bi-sun-fill';
    }
}

function toggleTheme() {
    const current = document.documentElement.getAttribute('data-bs-theme') || 'dark';
    setTheme(current === 'dark' ? 'light' : 'dark');
}

// Copy Code
function copyCode(button) {
    const pre = button.closest('.code-block-wrapper').querySelector('pre code');
    if (!pre) return;
    navigator.clipboard.writeText(pre.innerText).then(() => {
        const originalHtml = button.innerHTML;
        button.innerHTML = '<i class="bi bi-check2"></i> Copied!';
        button.classList.replace('btn-outline-light', 'btn-success');
        setTimeout(() => {
            button.innerHTML = originalHtml;
            button.classList.replace('btn-success', 'btn-outline-light');
        }, 2000);
    });
}

// Image Lightbox
document.addEventListener('DOMContentLoaded', () => {
    initTheme();

    // Attach click to image triggers
    document.querySelectorAll('.image-lightbox-trigger').forEach(anchor => {
        anchor.addEventListener('click', (e) => {
            e.preventDefault();
            const imgSrc = anchor.getAttribute('href');
            const imgAlt = anchor.querySelector('img')?.getAttribute('alt') || 'Screenshot Preview';
            
            let modal = document.getElementById('lightboxModal');
            if (!modal) {
                modal = document.createElement('div');
                modal.id = 'lightboxModal';
                modal.className = 'modal fade';
                modal.tabIndex = -1;
                modal.innerHTML = `
                    <div class="modal-dialog modal-dialog-centered modal-xl">
                        <div class="modal-content bg-transparent border-0">
                            <div class="modal-body p-0 text-center position-relative">
                                <button type="button" class="btn btn-dark position-absolute top-0 end-0 m-3 shadow" data-bs-dismiss="modal"><i class="bi bi-x-lg"></i></button>
                                <img src="" id="lightboxImg" class="img-fluid rounded-3 shadow-lg border border-secondary">
                                <div id="lightboxCaption" class="text-white mt-2 small fw-semibold"></div>
                            </div>
                        </div>
                    </div>
                `;
                document.body.appendChild(modal);
            }
            
            document.getElementById('lightboxImg').src = imgSrc;
            document.getElementById('lightboxCaption').innerText = imgAlt;
            const bsModal = new bootstrap.Modal(modal);
            bsModal.show();
        });
    });
});
