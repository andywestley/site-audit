<!-- Reusable Multi-Format Export Modal -->
<div class="modal fade" id="agentPromptModal" tabindex="-1" aria-labelledby="agentPromptModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-light">
        <h2 class="modal-title h5 d-flex align-items-center mb-0" id="agentPromptModalLabel">
            <i class="bi bi-box-arrow-up-right text-primary me-2"></i> Export Diagnostic & Remediation Report
        </h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      
      <!-- Nav Tabs -->
      <div class="border-bottom px-3 pt-2 bg-light">
        <ul class="nav nav-tabs card-header-tabs border-bottom-0" id="exportFormatTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active fw-medium" id="tab-btn-markdown" data-bs-toggle="tab" data-bs-target="#export-pane-markdown" type="button" role="tab" aria-controls="export-pane-markdown" aria-selected="true" onclick="onExportTabChanged('markdown')">
              <i class="bi bi-markdown me-1 text-primary"></i> Markdown Ticket
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link fw-medium" id="tab-btn-plain" data-bs-toggle="tab" data-bs-target="#export-pane-plain" type="button" role="tab" aria-controls="export-pane-plain" aria-selected="false" onclick="onExportTabChanged('plain')">
              <i class="bi bi-envelope-paper me-1 text-success"></i> Plain Text (Email)
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link fw-medium" id="tab-btn-json" data-bs-toggle="tab" data-bs-target="#export-pane-json" type="button" role="tab" aria-controls="export-pane-json" aria-selected="false" onclick="onExportTabChanged('json')">
              <i class="bi bi-cpu me-1 text-info"></i> AI Prompt (JSON)
            </button>
          </li>
        </ul>
      </div>

      <div class="modal-body p-3">
        <div class="tab-content" id="exportFormatTabContent">
          <!-- Markdown Pane -->
          <div class="tab-pane fade show active" id="export-pane-markdown" role="tabpanel" aria-labelledby="tab-btn-markdown">
            <p class="text-muted small mb-2">
              Ready-to-paste format for <strong>Jira</strong>, <strong>GitHub Issues</strong>, <strong>GitLab</strong>, <strong>Linear</strong>, or <strong>Azure DevOps</strong> with formatted code blocks, user impact analysis, and acceptance checklists.
            </p>
            <textarea id="exportMarkdownTextarea" class="form-control font-monospace bg-light" rows="15" readonly style="font-size: 0.85rem; line-height: 1.4;"></textarea>
          </div>

          <!-- Plain Text Pane -->
          <div class="tab-pane fade" id="export-pane-plain" role="tabpanel" aria-labelledby="tab-btn-plain">
            <p class="text-muted small mb-2">
              Clean, human-readable ASCII layout formatted for <strong>Emails</strong>, <strong>Slack</strong>, <strong>Microsoft Teams</strong>, or developer ticketing notes.
            </p>
            <textarea id="exportPlainTextarea" class="form-control font-monospace bg-light" rows="15" readonly style="font-size: 0.85rem; line-height: 1.4;"></textarea>
          </div>

          <!-- JSON Pane -->
          <div class="tab-pane fade" id="export-pane-json" role="tabpanel" aria-labelledby="tab-btn-json">
            <p class="text-muted small mb-2">
              Structured diagnostic JSON payload for <strong>AI coding assistants</strong> (Google Antigravity, Claude, ChatGPT, Cursor) and automated CI/CD tooling.
            </p>
            <textarea id="agentPromptTextarea" class="form-control font-monospace bg-light" rows="15" readonly style="font-size: 0.85rem; line-height: 1.4;"></textarea>
          </div>
        </div>
      </div>

      <div class="modal-footer bg-light d-flex justify-content-between">
        <div class="small text-muted" id="exportCopyHint">
          <i class="bi bi-info-circle me-1"></i> Click below to copy the selected format.
        </div>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
          <button type="button" class="btn btn-primary" id="exportCopyBtn" onclick="executeCopyPrompt()">
              <i class="bi bi-clipboard me-1"></i> Copy to Clipboard
          </button>
        </div>
      </div>
    </div>
  </div>
</div>
