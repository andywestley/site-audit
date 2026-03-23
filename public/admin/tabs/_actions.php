<?php
// public/admin/tabs/_actions.php

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'config') {
        // Exclusions
        $exclusions = [];
        if (isset($_POST['exclude_docs'])) $exclusions = array_merge($exclusions, ['pdf','doc','docx','xls','xlsx','ppt','pptx']);
        if (isset($_POST['exclude_images'])) $exclusions = array_merge($exclusions, ['jpg','jpeg','png','gif','svg','webp','ico','tif','tiff']);
        if (isset($_POST['exclude_media'])) $exclusions = array_merge($exclusions, ['mp3','mp4','wav','avi','mov']);
        if (isset($_POST['exclude_archives'])) $exclusions = array_merge($exclusions, ['zip','rar','7z','tar','gz']);
        
        // Custom
        if (!empty($_POST['custom_exclusions'])) {
            $custom = explode(',', $_POST['custom_exclusions']);
            $custom = array_map('trim', $custom);
            $custom = array_map('strtolower', $custom);
            $exclusions = array_merge($exclusions, $custom);
        }
        
        $exclusionString = implode(',', array_unique($exclusions));
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('excluded_extensions', ?)")->execute([$exclusionString]);

        // Heuristic Thresholds
        $tmplThresh = (int) ($_POST['template_threshold'] ?? 80);
        $contThresh = (int) ($_POST['content_threshold'] ?? 10);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('template_threshold', ?)")->execute([$tmplThresh]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('content_threshold', ?)")->execute([$contThresh]);

        // Scan Criteria
        $wcagLevel = $_POST['wcag_level'] ?? 'AA';
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('wcag_level', ?)")->execute([$wcagLevel]);

        $success = "General configuration saved.";
    } elseif ($action === 'workers') {
        $limit = (int) ($_POST['worker_limit'] ?? 10);
        $maxScanner = (int) ($_POST['max_scanner_workers'] ?? 3);
        $maxExporter = (int) ($_POST['max_exporter_workers'] ?? 1);
        $delay = (int) ($_POST['scan_delay'] ?? 1);
        $logSize = (int) ($_POST['log_max_size'] ?? 5);

        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_limit', ?)")->execute([$limit]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('max_scanner_workers', ?)")->execute([$maxScanner]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('max_exporter_workers', ?)")->execute([$maxExporter]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('scan_delay', ?)")->execute([$delay]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('log_max_size', ?)")->execute([$logSize]);
        
        $nodePath = trim($_POST['node_binary_path'] ?? '');
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('node_binary_path', ?)")->execute([$nodePath]);
        
        $phpPath = trim($_POST['php_binary_path'] ?? '');
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('php_binary_path', ?)")->execute([$phpPath]);
        $success = "Worker settings updated.";
    } elseif ($action === 'validate_template') {
        $templateName = $_POST['template_name'] ?? '';
        $type = $_POST['template_type'] ?? 'overview';
        $path = __DIR__ . '/../../../templates/' . $templateName;
        
        if (file_exists($path)) {
            try {
                $processor = new \PhpOffice\PhpWord\TemplateProcessor($path);
                $found = $processor->getVariables();
                
                // Master list of standard placeholders from DOCX_TEMPLATE_GUIDE.md
                $standard = [
                    'site_name', 'site_url', 'date', 'audit_target', 'health_score', 'status',
                    'total_issues', 'total_unique_issues', 'pages_scanned', 
                    'count_a', 'count_aa', 'count_aaa', 'unique_a', 'unique_aa', 'unique_aaa', 
                    'wcag22a_total', 'wcag22aa_total', 'wcag22aaa_total', 
                    'wcag22a_unique', 'wcag22aa_unique', 'wcag22aaa_unique',
                    'wcag3_avg_score', 'wcag3_status', 'wcag3_is_bronze',
                    'wcag3_vision', 'wcag3_visual', 'wcag3_hearing', 'wcag3_motor', 
                    'wcag3_keyboard', 'wcag3_cognitive', 'wcag3_language'
                ];
                
                if ($type === 'overview') {
                    $standard = array_merge($standard, ['i_message', 'i_code', 'i_level', 'i_pages', 'i_total', 'p_url', 'p_issues', 'p_resonance', 'e_label', 'e_unique', 'e_total', 'e_coverage', 'e_score']);
                } elseif ($type === 'engine') {
                    $standard = array_merge($standard, ['engine_name', 'ei_message', 'ei_code', 'ei_remediation', 'ei_page_count', 'ei_total_instances']);
                } elseif ($type === 'page') {
                    $standard = array_merge($standard, ['p_url', 'pe_label', 'pi_message', 'pi_count', 'pi_code', 'pi_wcag', 'pi_remediation']);
                }

                $missing = array_diff($standard, $found);
                $extra = array_diff($found, $standard);
                
                // Structural Validation: Check for mismatched block tags directly in the XML
                $mismatched = [];
                $zip = new \ZipArchive();
                if ($zip->open($path) === TRUE) {
                    $xml = $zip->getFromName('word/document.xml');
                    $zip->close();
                    
                    $blocksToCheck = ['PAGE_BLOCK', 'ENGINE_BLOCK', 'EI_BLOCK', 'PI_BLOCK'];
                    foreach ($blocksToCheck as $bt) {
                        $openCount = substr_count($xml, "\${{$bt}}");
                        $closeCount = substr_count($xml, "\${/{$bt}}");
                        if ($openCount !== $closeCount) {
                            $mismatched[] = [
                                'tag' => $bt,
                                'open' => $openCount,
                                'close' => $closeCount
                            ];
                        }
                    }
                }

                $validationResult = [
                    'name' => $templateName,
                    'found' => count($found),
                    'missing' => $missing,
                    'extra' => $extra,
                    'mismatched' => $mismatched
                ];
                $success = "Template '$templateName' validated. Results shown below.";
            } catch (\Exception $e) {
                $error = "Failed to load template: " . $e->getMessage();
            }
        } else {
            $error = "Template file not found.";
        }
    } elseif ($action === 'password') {
        // Legacy single password field update
        $pw = $_POST['new_password'] ?? '';
        $cpw = $_POST['confirm_password'] ?? '';
        if (!empty($pw)) {
            if ($pw === $cpw) {
                $auth = new \App\Auth($db);
                $username = $_SESSION['username'] ?? 'admin';
                if ($auth->changePassword($username, $pw)) {
                    $success = "Password updated successfully.";
                } else {
                    $error = "Failed to update password.";
                }
            } else {
                $error = "Passwords do not match.";
            }
        }
    } elseif ($action === 'repair_worker') {
        set_time_limit(300);
        $root = realpath(__DIR__ . '/../../../');
        $nodeBinPath = '/opt/plesk/node/24/bin';
        $pathEnv = "export PATH=$nodeBinPath:\$PATH;";
        $cmd = "cd $root && $pathEnv rm -rf node_modules package-lock.json && $pathEnv npm install 2>&1";
        $repairOutput = shell_exec($cmd);
        $success = "Worker repair command executed.";
    } elseif ($action === 'test_worker') {
        $nodePath = '/opt/plesk/node/24/bin/node';
        $workerDir = realpath(__DIR__ . '/../../worker');
        $schedulerPath = $workerDir . '/scheduler.js';
        $indexPath = $workerDir . '/index.js';
        
        $out = [];
        $out[] = "=== Node Configuration Test ===";
        $out[] = "Node Path: " . $nodePath;
        $out[] = "Worker Dir: " . $workerDir;
        
        if (file_exists($schedulerPath)) {
            $check = shell_exec("$nodePath -c \"$schedulerPath\" 2>&1");
            $out[] = "Syntax Check (scheduler.js): " . ($check ?: "OK");
        } else {
            $out[] = "Error: scheduler.js not found!";
        }
        
        if (file_exists($indexPath)) {
            $check = shell_exec("$nodePath -c \"$indexPath\" 2>&1");
            $out[] = "Syntax Check (index.js): " . ($check ?: "OK");
        } else {
             $out[] = "Error: index.js not found!";
        }
        
        $out[] = "\n=== Dry Run (5s Timeout) ===";
        $cmd = "cd \"$workerDir\" && timeout 2s $nodePath index.js 2>&1";
        $runOut = shell_exec($cmd);
        $out[] = $runOut ?: "(No Output captured or Timed Out)";
        
        $debugOutput = implode("\n", $out);
        $success = "Worker configuration test completed.";
    } elseif ($action === 'kill_node') {
        $output = [];
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            exec("taskkill /F /IM node.exe /T 2>&1", $output);
        } else {
            exec("pkill -9 -f node 2>&1", $output); 
            exec("killall -9 node 2>&1", $output);
        }
        $killOutput = implode("\n", $output) ?: "Command executed (no output).";
        $success = "Sent kill signal to all Node processes.";
    } elseif ($action === 'create_user') {
        $auth = new \App\Auth($db);
        $newJson = $_POST['new_username'] ?? '';
        $newPw = $_POST['new_password'] ?? '';
        if ($newJson && $newPw) {
            $auth->createUser($newJson, $newPw);
            $success = "User '$newJson' created.";
        }
    } elseif ($action === 'delete_user') {
        $auth = new \App\Auth($db);
        $delUser = $_POST['username'] ?? '';
        if ($delUser && $delUser !== ($_SESSION['username'] ?? '')) {
            $auth->deleteUser($delUser);
            $success = "User '$delUser' deleted.";
        } else {
            $error = "Cannot delete yourself or empty user.";
        }
    } elseif ($action === 'change_password') {
         $auth = new \App\Auth($db);
         $pw = $_POST['new_password'] ?? '';
         $cpw = $_POST['confirm_password'] ?? '';
         if ($pw === $cpw && !empty($pw)) {
             $auth->changePassword($_SESSION['username'], $pw);
             $success = "Your password has been updated.";
         } else {
             $error = "Passwords do not match.";
         }
    } elseif ($action === 'normalize_tags') {
        $migrationScript = __DIR__ . '/../../../db/updates/update_db_v26_normalize_tags.php';
        if (file_exists($migrationScript)) {
            ob_start();
            include $migrationScript;
            $migrationOutput = ob_get_clean();
            $success = "Tag normalization complete. Check output below.";
        } else {
            $error = "Migration script not found.";
        }
    } elseif ($action === 'fix_brand_values') {
        $migrationScript = __DIR__ . '/../../../db/updates/update_db_v49_brand_values_fix.php';
        if (file_exists($migrationScript)) {
            ob_start();
            include $migrationScript;
            $migrationOutput = ob_get_clean();
            $success = "Brand Values data fix complete. Check output below.";
        } else {
            $error = "Migration script not found.";
        }
    } elseif ($action === 'prune_orphans') {
        $orphans = $pdo->query("SELECT COUNT(*) FROM issues WHERE page_id NOT IN (SELECT id FROM pages)")->fetchColumn();
        if ($orphans > 0) {
            $pdo->exec("DELETE FROM issues WHERE page_id NOT IN (SELECT id FROM pages)");
            $success = "Successfully removed $orphans orphaned issues (Ghost Data).";
        } else {
            $success = "No orphaned issues found.";
        }
    }
}
