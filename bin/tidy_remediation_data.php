<?php
/**
 * @file tidy_remediation_data.php
 * @description CLI migration utility to inspect and clean up legacy remediation data.
 *
 * Usage:
 *   php bin/tidy_remediation_data.php              # Safe dry-run preview for all sites
 *   php bin/tidy_remediation_data.php --apply      # Apply changes to all sites
 *   php bin/tidy_remediation_data.php --site-id=5  # Dry-run preview for Site 5
 *   php bin/tidy_remediation_data.php --site-id=5 --apply # Apply changes to Site 5
 */

require_once __DIR__ . '/../public/includes/init.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/RemediationTidyService.php';

$options = getopt('', ['apply', 'site-id:', 'help']);

if (isset($options['help'])) {
    echo "Usage:\n";
    echo "  php bin/tidy_remediation_data.php [options]\n\n";
    echo "Options:\n";
    echo "  --apply        Execute and persist the updates in database (defaults to dry-run preview)\n";
    echo "  --site-id=ID   Only audit and update rules for a specific site ID\n";
    echo "  --help         Show this help message\n";
    exit(0);
}

$isApply = isset($options['apply']);
$siteId = isset($options['site-id']) ? (int)$options['site-id'] : null;

$dbFile = __DIR__ . '/../db/database.sqlite';
$db = new \App\Database($dbFile);
$service = new \App\RemediationTidyService($db);

echo "\n======================================================================\n";
echo "           REMEDIATION DATA TIDY & MIGRATION UTILITY                  \n";
echo "======================================================================\n";
echo "Mode:    " . ($isApply ? "\033[32mAPPLY (Live Updates)\033[0m" : "\033[33mDRY-RUN (Preview Only)\033[0m") . "\n";
echo "Target:  " . ($siteId ? "Site #{$siteId}" : "All Sites") . "\n";
echo "----------------------------------------------------------------------\n\n";

$changes = $service->analyze($siteId);

if (empty($changes)) {
    echo "No legacy remediation rules need updating. Everything is clean!\n\n";
    exit(0);
}

echo "Found " . count($changes) . " remediation rule(s) requiring cleanup:\n\n";

foreach ($changes as $idx => $c) {
    $num = $idx + 1;
    echo "[$num] Rule ID: {$c['id']} | Site: {$c['site_name']} (#{$c['site_id']}) | Code: {$c['issue_code']}\n";
    echo "    Reasons: " . implode(', ', $c['reasons']) . "\n";
    if ($c['old_status'] !== $c['new_status']) {
        echo "    Status:        \033[31m{$c['old_status']}\033[0m -> \033[32m{$c['new_status']}\033[0m\n";
    }
    if ($c['old_justification'] !== $c['new_justification']) {
        echo "    Justification: \033[31m\"{$c['old_justification']}\"\033[0m\n";
        echo "                -> \033[32m\"{$c['new_justification']}\"\033[0m\n";
    }
    echo "\n";
}

if (!$isApply) {
    echo "----------------------------------------------------------------------\n";
    echo "\033[33mNOTE: This was a preview (DRY-RUN). No data was modified in the database.\033[0m\n";
    echo "To execute these updates, run:\n";
    $cmd = "php bin/tidy_remediation_data.php --apply";
    if ($siteId) $cmd .= " --site-id={$siteId}";
    echo "  {$cmd}\n\n";
} else {
    echo "Applying updates to database...\n";
    $result = $service->apply($siteId);
    if ($result['success']) {
        echo "\033[32mSUCCESS: " . $result['message'] . "\033[0m\n\n";
    } else {
        echo "\033[31mERROR: " . $result['error'] . "\033[0m\n\n";
        exit(1);
    }
}
