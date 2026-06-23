<?php
// public/admin/tabs/config.php
?>
<div class="tab-pane fade show active" id="config" role="tabpanel">
    <form method="post">
        <input type="hidden" name="action" value="config">
        <h5>Global Exclusions</h5>
        <p class="text-muted small">Select file types to automatically exclude from all scans.</p>
        
        <?php 
            $savedExclusions = explode(',', $settings['excluded_extensions'] ?? '');
            $hasDocs = count(array_intersect(['pdf','doc'], $savedExclusions)) > 0;
            $hasImages = count(array_intersect(['jpg','png'], $savedExclusions)) > 0;
            $hasMedia = count(array_intersect(['mp4','mp3'], $savedExclusions)) > 0;
            $hasArchives = count(array_intersect(['zip','rar'], $savedExclusions)) > 0;
        ?>

        <div class="row mb-3">
            <div class="col-md-6">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="exclude_docs" id="exclude_docs" <?= $hasDocs ? 'checked' : '' ?>>
                    <label class="form-check-label" for="exclude_docs">Documents (PDF, Office)</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="exclude_images" id="exclude_images" <?= $hasImages ? 'checked' : '' ?>>
                    <label class="form-check-label" for="exclude_images">Images (JPG, PNG, SVG)</label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="exclude_media" id="exclude_media" <?= $hasMedia ? 'checked' : '' ?>>
                    <label class="form-check-label" for="exclude_media">Media (MP3, MP4, AVI)</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="exclude_archives" id="exclude_archives" <?= $hasArchives ? 'checked' : '' ?>>
                    <label class="form-check-label" for="exclude_archives">Archives (ZIP, RAR)</label>
                </div>
            </div>
        </div>

         <div class="mb-4">
             <label class="form-label fw-bold small text-uppercase">Additional Extensions</label>
             <input type="text" name="custom_exclusions" class="form-control form-control-sm" placeholder="e.g. xml, css, js" value="<?= htmlspecialchars($settings['excluded_extensions'] ?? '') ?>">
             <div class="form-text extra-small">Comma-separated list of file extensions to always ignore.</div>
         </div>
        
        <hr>
        <h5>Reporting Thresholds</h5>
        <p class="text-muted small">Define when an issue is flagged as "Systemic / Template" vs "Isolated / Content".</p>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-bold small text-uppercase">Template Threshold (%)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="template_threshold" class="form-control" value="<?= $settings['template_threshold'] ?? 80 ?>" min="1" max="100">
                    <span class="input-group-text px-2">%</span>
                </div>
                <div class="form-text extra-small">Issues appearing on more than this % of pages.</div>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-bold small text-uppercase">Content Threshold (%)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="content_threshold" class="form-control" value="<?= $settings['content_threshold'] ?? 10 ?>" min="1" max="100">
                    <span class="input-group-text px-2">%</span>
                </div>
                <div class="form-text extra-small">Issues appearing on fewer than this % of pages.</div>
            </div>
        </div>

        <hr>
        <h5>Scan Criteria</h5>
        <p class="text-muted small">Global defaults for all scans.</p>
        <div class="mb-3">
            <label class="form-label fw-bold small text-uppercase">WCAG Level</label>
            <select name="wcag_level" class="form-select form-select-sm">
                <option value="AA" <?= ($settings['wcag_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>Level AA (Standard)</option>
                <option value="AAA" <?= ($settings['wcag_level'] ?? 'AA') === 'AAA' ? 'selected' : '' ?>>Level AAA (Strict)</option>
            </select>
        </div>

        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="include_neurodivergence_checks" id="include_neurodivergence_checks" <?= ($settings['include_neurodivergence_checks'] ?? 1) == 1 ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold small text-uppercase" for="include_neurodivergence_checks">
                Include Neurodivergence Checks
            </label>
            <div class="form-text extra-small">Check for small target sizes, justified text, reading level, blocked paste, and other cognitive barriers.</div>
        </div>
        
        <button type="submit" class="btn btn-primary mt-2">Save Configuration</button>
    </form>
</div>
