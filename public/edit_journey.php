<?php
/**
 * Interactive Journey Builder.
 *
 * Visual builder for user journeys. Supports manual step creation 
 * and Chrome DevTools Recorder JSON imports.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
require_once 'includes/init.php';

use App\JourneyRepository;
use App\Database;
use App\Auth;

$db = getDatabase();
$auth = getAuth();
$auth->requireLogin();

$repo = new JourneyRepository($db->getPdo());

$site_id = filter_input(INPUT_GET, 'site_id', FILTER_SANITIZE_NUMBER_INT);
$id = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);

$journey = null;
if ($id) {
    $journey = $repo->getById($id);
    if (!$journey) {
        abort404("The user journey with ID #{$id} could not be found.", "Journey Not Found", "bi-signpost");
    }
    $site_id = $journey['site_id'];
}

if (!$site_id) {
    abort404("Site ID is required.", "Site Not Specified", "bi-globe");
}

// Handle Save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'] ?? 'Untitled Journey';
    $description = $_POST['description'] ?? '';
    // Steps come as a JSON string from the frontend builder
    $stepsJson = $_POST['steps_json'] ?? '[]';
    $cookieStrategy = $_POST['cookie_strategy'] ?? 'default';
    
    // Validate JSON
    $steps = json_decode($stepsJson, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $error = "Invalid JSON data.";
        debugLog("Error saving journey: Invalid JSON data provided.");
    } else {
        try {
            if ($id) {
                $repo->update($id, $name, $description, $steps, $cookieStrategy);
                debugLog("Journey updated: ID $id, Name: $name");
                header("Location: /site/$site_id/journeys/index.php?msg=updated");
            } else {
                $repo->create($site_id, $name, $description, $steps, $cookieStrategy);
                debugLog("Journey created for Site $site_id, Name: $name");
                header("Location: /site/$site_id/journeys/index.php?msg=created");
            }
            exit;
        } catch (Exception $e) {
            debugLog("Error saving journey: " . $e->getMessage());
            $error = "Error saving: " . $e->getMessage();
        }
    }
}

$pageTitle = $id ? "Edit Journey" : "New Journey";

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'] ?? 'Site', 'url' => "/site/$site_id/"],
    ['label' => 'Journeys', 'url' => "/site/$site_id/journeys/index.php"],
    ['label' => $id ? 'Edit' : 'New Journey']
];

include 'includes/header.php';
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><?= $pageTitle ?></h1>
        <a href="/site/<?= $site_id ?>/journeys/index.php" class="btn btn-outline-secondary">Back to List</a>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" id="journeyForm">
        <div class="row">
            <div class="col-md-4">
                <div class="card mb-3">
                    <div class="card-header">Details</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($journey['name'] ?? '') ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($journey['description'] ?? '') ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Start URL</label>
                            <input type="text" id="startUrlDisplay" class="form-control" readonly placeholder="Set via steps...">
                            <small class="text-muted">Extracted from the first 'navigate' step.</small>
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header">Cookie Handling</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Strategy</label>
                            <select name="cookie_strategy" class="form-select">
                                <option value="default" <?= ($journey['cookie_strategy'] ?? 'default') === 'default' ? 'selected' : '' ?>>Default (Use Site Settings)</option>
                                <option value="hide" <?= ($journey['cookie_strategy'] ?? 'default') === 'hide' ? 'selected' : '' ?>>Force Hide Banner (Inject CSS)</option>
                                <option value="none" <?= ($journey['cookie_strategy'] ?? 'default') === 'none' ? 'selected' : '' ?>>Leave Banner Visible</option>
                            </select>
                            <div class="form-text small mt-2">
                                <strong>Default:</strong> Tries to click the site's "Accept" button.<br>
                                <strong>Force Hide:</strong> Uses CSS to hide the banner. Best for avoiding "Ghost Modal" errors.<br>
                                <strong>Leave Visible:</strong> Does nothing.
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Save Journey</button>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <!-- Tabs -->
                <ul class="nav nav-tabs mb-3" id="journeyTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" id="builder-tab" data-bs-toggle="tab" data-bs-target="#builder" type="button">Step Builder</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="import-tab" data-bs-toggle="tab" data-bs-target="#import" type="button">Import from Chrome</button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- Builder Tab -->
                    <div class="tab-pane fade show active" id="builder">
                        <div id="stepList" class="list-group mb-3">
                            <!-- Steps injected by JS -->
                        </div>
                        <button type="button" class="btn btn-outline-primary" onclick="addStep()">+ Add Step</button>
                    </div>

                    <!-- Import Tab -->
                    <div class="tab-pane fade" id="import">
                        <div class="alert alert-info">
                            <h5><i class="bi bi-info-circle"></i> How to Record a Journey</h5>
                            <ol>
                                <li>Open <strong>Chrome DevTools</strong> (F12).</li>
                                <li>Go to the <strong>Recorder</strong> panel.</li>
                                <li>Click <strong>Create new recording</strong> and give it a name.</li>
                                <li>Click <strong>Start recording</strong> and perform your actions.</li>
                                <li>Click <strong>End recording</strong> when done.</li>
                                <li>Click the <strong>Download/Export</strong> icon and select <strong>Export as JSON</strong>.</li>
                                <li>Open the JSON file and paste the content below.</li>
                            </ol>
                            </ol>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Option 1: Upload File</label>
                                <div class="input-group">
                                    <input type="file" class="form-control" id="importFile" accept=".json">
                                    <button class="btn btn-outline-secondary" type="button" id="btnLoadFile">Load</button>
                                </div>
                                <div class="form-text">Select your exported <code>.json</code> file.</div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Option 2: Paste Content</label>
                            <textarea id="chromeJsonInput" class="form-control font-monospace" rows="10" placeholder='{"title": "Recording...", "steps": [...]}'></textarea>
                        </div>
                        <button type="button" class="btn btn-success" onclick="importChromeJson()">Import & Convert</button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Hidden input to store final JSON -->
        <input type="hidden" name="steps_json" id="stepsJsonInput">
    </form>
</div>

<!-- Template for a Step Item -->
<template id="stepTemplate">
    <div class="list-group-item">
        <div class="d-flex w-100 justify-content-between align-items-center mb-2">
            <h6 class="mb-1 step-title">Step #</h6>
            <div>
                <button type="button" class="btn btn-sm btn-outline-secondary btn-move-up" title="Move Up">&uarr;</button>
                <button type="button" class="btn btn-sm btn-outline-secondary btn-move-down" title="Move Down">&darr;</button>
                <button type="button" class="btn btn-sm btn-outline-danger btn-delete" title="Delete">&times;</button>
            </div>
        </div>
        <div class="row g-2">
            <div class="col-md-3">
                <select class="form-select form-select-sm step-type" onchange="updateStepInputs(this)">
                    <option value="navigate">Navigate (Start)</option>
                    <option value="click">Click</option>
                    <option value="doubleClick">Double Click</option>
                    <option value="type">Type (Input)</option>
                    <option value="change">Change</option>
                    <option value="wait">Wait</option>
                    <option value="scroll">Scroll</option>
                    <option value="hover">Hover</option>
                    <option value="keyDown">Key Press</option>
                    <option value="keyUp">Key Up</option>
                    <option value="setViewport">Set Viewport</option>
                </select>
            </div>
            <div class="col-md-9 step-inputs">
                <!-- Dynamic inputs based on type -->
                <input type="text" class="form-control form-control-sm step-selector mb-1" placeholder="Selector (e.g. #submit-btn)">
                <input type="text" class="form-control form-control-sm step-value" placeholder="Value (e.g. text to type)">
            </div>
        </div>
    </div>
</template>

<script>
let steps = <?= $journey['steps'] ?? '[]' ?>;

// Normalize old/empty data
if (!Array.isArray(steps)) steps = [];

function renderSteps() {
    const list = document.getElementById('stepList');
    list.innerHTML = '';
    const tmpl = document.getElementById('stepTemplate');

    steps.forEach((step, index) => {
        const clone = tmpl.content.cloneNode(true);
        const item = clone.querySelector('.list-group-item');
        
        clone.querySelector('.step-title').textContent = `Step ${index + 1}`;
        
        // Populate fields
        const typeSelect = clone.querySelector('.step-type');
        typeSelect.value = step.type || 'click';
        
        // Listeners for updates
        typeSelect.onchange = (e) => {
            step.type = e.target.value;
            renderSteps(); // Re-render to show correct inputs
        };

        const selectorInput = clone.querySelector('.step-selector');
        selectorInput.value = step.selector || '';
        selectorInput.oninput = (e) => { 
            step.selector = e.target.value; 
            // If user manually edits, clear the hidden backup selectors to avoid desync
            if(step.selectors) delete step.selectors; 
        };

        const valueInput = clone.querySelector('.step-value');
        valueInput.value = step.value || '';
        valueInput.oninput = (e) => step.value = e.target.value;

        // Visibility logic
        if (step.type === 'navigate') {
            selectorInput.style.display = 'none'; // Use value for URL
            valueInput.placeholder = "URL (https://...)";
            valueInput.value = step.url || step.value || ''; 
            valueInput.oninput = (e) => { step.url = e.target.value; step.value = e.target.value; updateStartUrl(); };
        } else if (step.type === 'wait') {
            selectorInput.style.display = 'none';
            valueInput.placeholder = "Duration (ms)";
            valueInput.type = "number";
            valueInput.value = step.duration || 1000;
            valueInput.oninput = (e) => { step.duration = parseInt(e.target.value); };
        } else if (step.type === 'scroll') {
            selectorInput.style.display = 'none';
            valueInput.style.display = 'none';
        } else if (step.type === 'setViewport') {
            selectorInput.style.display = 'none';
            valueInput.style.display = 'block';
            valueInput.readOnly = true;
            valueInput.value = `${step.width}x${step.height} (Mobile: ${step.isMobile})`;
        } else if (step.type === 'keyDown' || step.type === 'keyUp') {
             selectorInput.style.display = 'none';
             valueInput.style.display = 'block';
             valueInput.placeholder = "Key (e.g. Tab, Enter)";
             valueInput.value = step.key || step.value || '';
             valueInput.oninput = (e) => { step.key = e.target.value; step.value = e.target.value; };
        } else if (step.type === 'click' || step.type === 'doubleClick' || step.type === 'hover') {
             valueInput.style.display = 'none';
        } else {
             // Type / Change / Generic
             selectorInput.style.display = 'block';
             valueInput.style.display = 'block';
             valueInput.type = 'text';
             valueInput.placeholder = "Text value";
        }

        // Check if type exists in select, if not add it dynamically or warn
        if (![...typeSelect.options].some(o => o.value === step.type)) {
            const opt = document.createElement('option');
            opt.value = step.type;
            opt.text = step.type + ' (Custom)';
            typeSelect.add(opt);
            typeSelect.value = step.type;
        }

        // Actions
        clone.querySelector('.btn-delete').onclick = () => {
            steps.splice(index, 1);
            renderSteps();
        };
        clone.querySelector('.btn-move-up').onclick = () => {
            if (index > 0) {
                [steps[index], steps[index-1]] = [steps[index-1], steps[index]];
                renderSteps();
            }
        };
        clone.querySelector('.btn-move-down').onclick = () => {
             if (index < steps.length - 1) {
                [steps[index], steps[index+1]] = [steps[index+1], steps[index]];
                renderSteps();
            }
        };

        list.appendChild(clone);
    });

    updateStartUrl();
    document.getElementById('stepsJsonInput').value = JSON.stringify(steps);
}

function addStep() {
    steps.push({ type: 'click', selector: '', value: '' });
    renderSteps();
}

function updateStartUrl() {
    // Find first navigate step
    const navStep = steps.find(s => s.type === 'navigate');
    const display = document.getElementById('startUrlDisplay');
    if (navStep) {
        display.value = navStep.url || navStep.value;
    } else {
        display.value = "(No start URL set)";
    }
}

function importChromeJson() {
    const input = document.getElementById('chromeJsonInput').value;
    try {
        const json = JSON.parse(input);
        
        // Reset steps
        const newSteps = [];
        
        // Chrome JSON usually has a 'steps' array
        if (json.steps && Array.isArray(json.steps)) {
            json.steps.forEach(s => {
                if (s.type === 'navigate') {
                    newSteps.push({ type: 'navigate', url: s.url, value: s.url });
                } else if (s.type === 'click' || s.type === 'doubleClick') {
                    const selector = pickSelector(s.selectors);
                    newSteps.push({ type: s.type, selector: selector, selectors: s.selectors });
                } else if (s.type === 'change') {
                    const selector = pickSelector(s.selectors);
                    newSteps.push({ type: 'change', selector: selector, value: s.value, selectors: s.selectors });
                } else if (s.type === 'keyDown' || s.type === 'keyUp') {
                     if (s.key) {
                        newSteps.push({ type: s.type, key: s.key, value: s.key });
                     }
                } else if (s.type === 'wait') {
                     newSteps.push({ type: 'wait', duration: s.duration || 1000, value: s.duration || 1000 });
                } else if (s.type === 'scroll') {
                     newSteps.push({ type: 'scroll' });
                } else if (s.type === 'setViewport') {
                     newSteps.push({ type: 'setViewport', width: s.width, height: s.height, isMobile: s.isMobile });
                } else {
                     // Catch-all: Preserve unknown steps
                     newSteps.push({ ...s });
                }
            });
        }
        
        steps = newSteps;
        renderSteps();
        
        // Fill name if empty
        const nameInput = document.querySelector('input[name="name"]');
        if (nameInput.value === 'Untitled Journey' && json.title) {
            nameInput.value = json.title;
        }

        // Switch tab
        const builderTab = new bootstrap.Tab(document.querySelector('#builder-tab'));
        builderTab.show();

        if (typeof window.showToast !== 'undefined') window.showToast("Import successful! Please review the converted steps.", 'success');

    } catch (e) {
        if (typeof window.showToast !== 'undefined') window.showToast("Error parsing JSON: " + e.message, 'danger');
    }
}

function pickSelector(selectors) {
    if (!selectors || !selectors.length) return 'body';
    // Chrome returns array of arrays (frames) or simple array of strings
    // Flatten if needed
    const flat = selectors.flat();
    // Prefer ID
    const idSel = flat.find(s => s.startsWith('#'));
    if (idSel) return idSel;
    // Prefer class
    const classSel = flat.find(s => s.startsWith('.'));
    if (classSel) return classSel;
    // Fallback to first
    return flat[0];
}

// Init
document.getElementById('journeyForm').onsubmit = () => {
    // Final sync
    document.getElementById('stepsJsonInput').value = JSON.stringify(steps);
};
renderSteps();

// File Import Handler
document.getElementById('btnLoadFile')?.addEventListener('click', () => {
    const fileInput = document.getElementById('importFile');
    const file = fileInput.files[0];
    if (!file) {
        if (typeof window.showToast !== 'undefined') window.showToast("Please select a file first.", 'warning');
        return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
        document.getElementById('chromeJsonInput').value = e.target.result;
        // Optional: clear file input so same file can be re-selected if cleared manually?
        // fileInput.value = ''; 
        if (typeof window.showToast !== 'undefined') window.showToast("File loaded into the text area below. Click 'Import & Convert' to parse it.", 'info');
    };
    reader.onerror = function() {
        if (typeof window.showToast !== 'undefined') window.showToast("Failed to read file!", 'danger');
    };
    reader.readAsText(file);
});
</script>

<?php include 'includes/footer.php'; ?>
