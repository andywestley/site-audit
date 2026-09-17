<!-- Reusable Agent Prompt Modal -->
<div class="modal fade" id="agentPromptModal" tabindex="-1" aria-labelledby="agentPromptModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-light">
        <h2 class="modal-title h5 d-flex align-items-center" id="agentPromptModalLabel">
            <i class="bi bi-cpu text-primary me-2"></i> AI Remediation Prompt (JSON)
        </h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-2">
            Structured diagnostic payload with DOM targets, template scope analysis, and WCAG remediation guidance. Copy and paste directly into AI coding assistants (Google Antigravity, Claude, ChatGPT, Cursor) to resolve issues in your codebase.
        </p>
        <textarea id="agentPromptTextarea" class="form-control font-monospace bg-light" rows="15" readonly style="font-size: 0.85rem; line-height: 1.4;"></textarea>
      </div>
      <div class="modal-footer bg-light">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary" onclick="executeCopyPrompt()">
            <i class="bi bi-clipboard me-1"></i> Copy JSON to Clipboard
        </button>
      </div>
    </div>
  </div>
</div>
