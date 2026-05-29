window.showLoader = function(type, index) {
    const loader = document.getElementById('loader-' + type + '-' + index);
    if (loader) loader.classList.remove('d-none');
};

window.hideLoader = function(type, index) {
    const loader = document.getElementById('loader-' + type + '-' + index);
    if (loader) loader.classList.add('d-none');
};

window.loadIframe = function(index, urlEncoded, selectorEncoded, code) {
    const iframe = document.getElementById('iframe-' + index);
    if (iframe && iframe.src === 'about:blank') {
        showLoader('visual', index);
        iframe.src = '/view_in_context.php?url=' + urlEncoded + '&selector=' + selectorEncoded + '&code=' + code;
    }
};

window.loadSource = function(index, urlEncoded, lineNumber, snippetEncoded) {
    const iframe = document.getElementById('iframe-source-' + index);
    if (iframe && iframe.src === 'about:blank') {
        showLoader('source', index);
        iframe.src = '/view_in_context.php?mode=source&url=' + urlEncoded + '&line=' + lineNumber + '&snippet=' + snippetEncoded;
    }
};

window.copyAgentPrompt = function(btn) {
    try {
        const data = JSON.parse(btn.dataset.prompt);
        let promptText = `I am working on fixing accessibility issues on a webpage. Please help me fix the following issue:\n\n`;
        promptText += `URL: ${data.url}\n`;
        promptText += `Issue: ${data.issue}\n`;
        if (data.selector && data.selector !== 'N/A') {
            promptText += `Element Selector: ${data.selector}\n`;
        }
        if (data.context && data.context !== 'N/A') {
            promptText += `Context/Source:\n${data.context}\n\n`;
        }
        if (data.remediation && data.remediation !== 'N/A') {
            let cleanRemediation = data.remediation.replace(/<[^>]*>?/gm, '');
            promptText += `Suggested Remediation:\n${cleanRemediation}\n`;
        }
        
        document.getElementById('agentPromptTextarea').value = promptText;
        
        const modal = new bootstrap.Modal(document.getElementById('agentPromptModal'));
        modal.show();
    } catch (e) {
        console.error('Failed to parse prompt data', e);
        alert('Could not generate prompt data.');
    }
};

window.executeCopyPrompt = function() {
    const textarea = document.getElementById('agentPromptTextarea');
    textarea.select();
    textarea.setSelectionRange(0, 99999); 
    
    try {
        document.execCommand('copy');
        const btn = document.querySelector('#agentPromptModal .btn-primary');
        const originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2"></i> Copied!';
        btn.classList.replace('btn-primary', 'btn-success');
        setTimeout(() => {
            btn.innerHTML = originalHtml;
            btn.classList.replace('btn-success', 'btn-primary');
        }, 2000);
    } catch (err) {
        console.error('Failed to copy text: ', err);
        alert('Failed to copy to clipboard.');
    }
};
