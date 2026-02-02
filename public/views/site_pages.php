<div class="card-body p-0">
    <table class="table table-hover mb-0">
        <thead class="table-light">
            <tr>
                <th data-type="text">URL</th>
                <th data-type="numeric">Issues</th>
                <th data-type="text">Issue breakdown</th>
                <th data-type="text">Last Checked</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($pages) > 0): ?>
                <?php foreach ($pages as $page): ?>
                <tr>
                    <td>
                        <a href="page.php?id=<?= $page['id'] ?>" class="text-decoration-none fw-bold">
                            <?= htmlspecialchars($page['url']) ?>
                        </a>
                    </td>
                    <td>
                        <?php if ($page['status'] === 'scanned'): ?>
                            <a href="page.php?id=<?= $page['id'] ?>" class="text-decoration-none">
                                <?= $page['issue_count'] ?>
                            </a>
                        <?php else: ?>
                            <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php 
                        // Process aggregated tags for the page
                        if (!empty($page['all_tags'])) {
                            $rawTags = explode(',', $page['all_tags']);
                            $uniqueTags = array_unique(array_map('trim', $rawTags));
                            $displayBadges = [];

                            foreach ($uniqueTags as $t) {
                                if (empty($t)) continue;
                                
                                $label = $t;
                                $badgeClass = 'bg-secondary';
                                
                                // Map to readable labels
                                if (str_contains($t, 'wcag')) {
                                    $ver = str_contains($t, '21') ? '2.1' : (str_contains($t, '22') ? '2.2' : '2.0');
                                    if (str_ends_with($t, 'aaa')) { $label = "Level AAA"; $badgeClass = 'bg-primary'; }
                                    elseif (str_ends_with($t, 'aa')) { $label = "Level AA"; $badgeClass = 'bg-warning text-dark'; }
                                    elseif (str_ends_with($t, 'a')) { $label = "Level A"; $badgeClass = 'bg-danger'; }
                                    else continue; // Skip SC numbers if they leak in
                                    
                                    // Deduplicate Levels if multiple? (e.g. A and A?)
                                    // array_unique handles strings, but we might have "wcag2a" and "wcag21a" both mapping to "Level A".
                                    // We should collect labels and dedupe those.

                                } elseif ($t === 'best-practice') { $label = 'Best Practice'; $badgeClass = 'bg-success'; }
                                elseif ($t === 'section508') { $label = 'Section 508'; }
                                elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                elseif (str_starts_with($t, 'cat.')) continue;
                                
                                $displayBadges[$label] = $badgeClass; // Key by label to dedupe
                            }

                            if (!empty($displayBadges)) {
                                foreach ($displayBadges as $lbl => $cls) {
                                    echo "<span class=\"badge $cls me-1\">" . htmlspecialchars($lbl) . "</span>";
                                }
                            } else {
                                 echo '<span class="text-muted">-</span>';
                            }
                        } else {
                            echo '<span class="text-muted">-</span>';
                        }
                        ?>
                    </td>
                    <td><?= $page['last_checked'] ? htmlspecialchars($page['last_checked']) : '<span class="text-muted">Never</span>' ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" class="text-center py-4 text-muted">No pages found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
