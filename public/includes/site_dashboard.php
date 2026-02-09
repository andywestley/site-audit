<?php if ($view === 'issues' || $view === 'pages' || $view === 'journeys'): ?>
    <div class="row g-3 mb-4">
        <!-- TRINITY SCORE ROW -->
        <?php 
            // Prepare segments for the Trinity view
            $segments = [
                ['val' => $unifiedScore['static_score'], 'label' => 'Static', 'id' => 'staticScoreModal'],
                ['val' => $unifiedScore['heuristic_score'], 'label' => 'Heuristic', 'id' => 'heuristicScoreModal'],
                ['val' => $unifiedScore['journey_score'], 'label' => 'Journey', 'id' => 'journeyScoreModal']
            ];
        ?>
        <?php foreach ($segments as $seg): ?>
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small"><?= $seg['label'] ?> Analysis
                            <i class="bi bi-info-circle ms-1" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#<?= $seg['id'] ?>"></i>
                        </h6>
                        <?php if ($seg['val'] !== null): ?>
                            <?php 
                                $val = $seg['val'];
                                $textClass = $val >= 80 ? 'text-success' : ($val >= 50 ? 'text-warning' : 'text-danger'); 
                                $badgeClass = $val >= 80 ? 'bg-success' : ($val >= 50 ? 'bg-warning' : 'bg-danger'); 
                            ?>
                            <div class="display-4 fw-bold my-1 <?= $textClass ?>"><?= $val ?></div>
                            <div>
                                <span class="badge <?= $badgeClass ?>"><?= $val >= 90 ? 'Excellent' : ($val >= 80 ? 'Good' : ($val >= 50 ? 'Needs Work' : 'Critical')) ?></span>
                            </div>
                        <?php else: ?>
                            <div class="display-4 fw-bold my-2 text-secondary opacity-50">--</div>
                            <span class="badge bg-light text-muted">Untested</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 mb-4">
        <!-- 2. UNIQUE ISSUES -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Unique Issues (<?= ucwords($view) ?>)</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= number_format($dashUnique) ?></div>
                    <small class="text-muted">Distinct Violation Types</small>
                </div>
            </div>
        </div>

        <!-- 3. TOTAL INSTANCES -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Total Instances (<?= ucwords($view) ?>)</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= number_format($dashInstances) ?></div>
                    <small class="text-muted">Total Occurrences Found</small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- EAA Info Row -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="alert alert-light border d-flex align-items-center justify-content-between py-2 m-0 shadow-sm">
                <span class="small text-muted"><i class="bi bi-info-circle me-2"></i><strong>EAA / EN 301 549 Compliance:</strong> This standard maps equivalent to <strong>WCAG 2.1 Level AA</strong>. If you have 0 errors in Level A and AA columns below, you are likely compliant.</span>
            </div>
        </div>
    </div>

    <!-- ROW 2: Breakdown Cards (WCAG 2.2) -->
    <div class="row g-3 mb-4">
        <?php
        $c = $currentStats['counts'];
        
        // Calculate Unique Counts per Category from $allStats if not already ready?
        // Note: For Journeys, $allStats isn't used the same way.
        // We need to ensure variables are set correctly in Controller.
        // In Journey Mode, $dashUnique is pre-calced.
        // But the Breakdown Cards below use $allStats for standard view.
        
        // Let's rely on what was previously there.
        // Standard View uses $allStats to calculate Unique Breakdown.
        // Journey View didn't use this section in the original code? 
        // Wait, looking at original code (Step 301), line 301 starts the context dashboard.
        // Then line 366 starts Breakdown Cards.
        // LINE 372: `foreach ($allStats as $issue)`
        // $allStats is Global Static Violations.
        // If we are in Journey View, this Breakdown might show Static stats even if we are in Journey Mode?
        // Let's check `site.php` again.
        
        // In Step 252 (MultiReplace), I modified Line 259 to include 'journeys'.
        // But I didn't verify if Breakdown Cards logic supports Journey Data.
        // In Journey View, `currentStats` IS `interactiveStats`.
        // BUT $allStats is still Static Violations.
        // So the Breakdown Cards might show mismatched data (Interactive Totals but Static Uniques).
        // I should fix this in the Controller or here.
        
        // Decision: In Controller, ensure $uCounts is prepared correctly for the active view.
        // For now, I will extract exactly what is there to conserve behavior, then refactor Controller to provide the data cleanly.
        
        // Actually, I'll calculate $uCounts here locally to keep logic isolated if possible, OR expect it from Controller.
        // The original code calculated it inline.
        
        $uCounts = ['A'=>0, 'AA'=>0, 'AAA'=>0, 'BP'=>0, '508'=>0, 'Review'=>0];
        
        $sourceIssues = $view === 'journeys' ? [] : ($allStats ?? []); 
        // If Journeys, we need a different source for Uniques in Breakdown?
        // In the previous file state, Journey View had its OWN Breakdown section (lines 574+ in Step 301 output).
        // Wait.
        // The Dashboard (301-354) is shared.
        // The Breakdown Cards (366-416) seem to be Static-Specific in the original code?
        // Because they loop $allStats.
        // JOURNEY VIEW has its own Breakdown at line 574 (Step 301).
        
        // Logic:
        // If (Static), show Static Breakdown (366-416).
        // If (Journey), show Journey Breakdown (574-600+).
        
        // The Shared Dashboard block I am extracting includes simpler Score Cards.
        // I should probably ONLY extract the Score Row (302-354) and Chart?
        // The Breakdown Rows differ.
        
        // Let's look closer.
        // Line 301: `if ($view === 'issues' || $view === 'pages' || $view === 'journeys')`
        // Line 366: Breakdown Cards.
        // Line 441: End of IF.
        
        // This implies the Static Breakdown Cards are shown for Journeys too?
        // If so, that's a bug I introduced or existing behavior.
        // If $view === 'journeys', $allStats is still Static. 
        // So User sees Interactive Score, but Static Breakdown? That's confusing.
        // JOURNEY VIEW had its own cards below the dashboard in the original code (Line 574).
        
        // Correction:
        // Include only the Top Row (Score, Unique, Instances, Pages) and Chart in `site_dashboard.php`.
        // Move the Breakdown Cards into the specific Views (`site_issues.php` / `site_journeys.php`)? 
        // Or make `site_dashboard.php` smart.
        
        // Let's make `site_dashboard.php` smart.
        // It will take `$cardsData` as input.
        ?>
        
        <?php
        // If cards are passed in:
        if (isset($cardsData) && is_array($cardsData)) {
             $cards = $cardsData;
        } else {
             // Fallback calculation for Static (legacy inline logic)
             // We'll move this calculation to Controller preferably.
             $cards = []; 
        }
        ?>

        <?php foreach ($cards as $c): ?>
        <div class="col-md-2">
            <div class="card h-100 shadow-sm border-0 <?= $c['border'] ?? '' ?> <?= ($c['is_beyond'] ?? false) ? 'opacity-50' : '' ?>" 
                 style="<?= ($c['is_beyond'] ?? false) ? 'filter: grayscale(1); transition: opacity 0.3s;' : '' ?>">
                <div class="card-body text-center p-3">
                     <h6 class="card-subtitle mb-3 text-muted text-uppercase d-flex align-items-center justify-content-center" style="font-size: 0.75rem;">
                         <?= $c['title'] ?>
                         <?php if ($c['is_beyond'] ?? false): ?>
                             <i class="bi bi-info-circle ms-1 cursor-pointer" 
                                data-bs-toggle="tooltip" 
                                title="This category is beyond your current target. Issues here lower your 'Excellence' score but do not penalize primary compliance."></i>
                         <?php endif; ?>
                     </h6>
                     
                     <div class="mb-3">
                        <div class="fs-2 fw-bold text-dark"><?= number_format($c['unique']) ?></div>
                        <div class="small text-muted text-uppercase">Unique Issues</div>
                     </div>
                     <div>
                        <div class="fs-2 fw-bold <?= $c['text'] === 'text-white' ? 'text-dark' : 'text-dark' ?>"><?= number_format($c['count']) ?></div>
                        <div class="small text-muted text-uppercase">Total Instances</div>
                     </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- CHART SECTION -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-muted">Performance Trend</span>
                </div>
                <div class="card-body">
                    <?php if (!empty($historyData)): ?>
                        <canvas id="complianceChart" style="width: 100%; height: 200px;"></canvas>
                    <?php else: ?>
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted" style="min-height: 200px;">
                            <div class="text-center">
                                <i class="bi bi-bar-chart fs-1 opacity-25"></i>
                                <p class="mb-0 mt-2">Not enough data for trend analysis.</p>
                                <small>Waiting for background worker snapshots...</small>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
