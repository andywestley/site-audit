<?php
/**
 * Migration v73: Add Accessibility Statement Governance & Assessment Columns to Sites Table
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v73 (Statement Governance & Assessment Columns)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $existingCols = [];
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($columns as $col) {
            $existingCols[$col['Field']] = true;
        }
        $columnsToAdd = [
            'statement_approved_by' => "VARCHAR(255) DEFAULT ''",
            'statement_approver_role' => "VARCHAR(255) DEFAULT ''",
            'statement_approver_org' => "VARCHAR(255) DEFAULT ''",
            'statement_review_date' => "VARCHAR(64) DEFAULT ''",
            'statement_contact_name' => "VARCHAR(255) DEFAULT ''",
            'statement_contact_email' => "VARCHAR(255) DEFAULT ''",
            'statement_contact_phone' => "VARCHAR(255) DEFAULT ''",
            'statement_contact_address' => "TEXT DEFAULT NULL",
            'statement_contact_social' => "VARCHAR(255) DEFAULT ''",
            'statement_response_days' => "VARCHAR(255) DEFAULT ''",
            'statement_feedback_contact' => "VARCHAR(255) DEFAULT ''",
            'statement_fix_date' => "VARCHAR(255) DEFAULT ''",
            'statement_assessment_approach' => "TEXT DEFAULT NULL",
            'statement_tech_spec' => "TEXT DEFAULT NULL",
            'statement_assess_automated' => 'INT DEFAULT 1',
            'statement_assess_manual' => 'INT DEFAULT 1',
            'statement_assess_user_testing' => 'INT DEFAULT 0',
            'statement_assess_external_audit' => 'INT DEFAULT 0',
            'export_tools_enabled' => 'INT DEFAULT 1',
            'export_ai_prompts_enabled' => 'INT DEFAULT 1',
            'export_tickets_enabled' => 'INT DEFAULT 1',
            'export_devtools_enabled' => 'INT DEFAULT 1'
        ];
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($columns as $col) {
            $existingCols[$col['name']] = true;
        }
        $columnsToAdd = [
            'statement_approved_by' => "TEXT DEFAULT ''",
            'statement_approver_role' => "TEXT DEFAULT ''",
            'statement_approver_org' => "TEXT DEFAULT ''",
            'statement_review_date' => "TEXT DEFAULT ''",
            'statement_contact_name' => "TEXT DEFAULT ''",
            'statement_contact_email' => "TEXT DEFAULT ''",
            'statement_contact_phone' => "TEXT DEFAULT ''",
            'statement_contact_address' => "TEXT DEFAULT ''",
            'statement_contact_social' => "TEXT DEFAULT ''",
            'statement_response_days' => "TEXT DEFAULT ''",
            'statement_feedback_contact' => "TEXT DEFAULT ''",
            'statement_fix_date' => "TEXT DEFAULT ''",
            'statement_assessment_approach' => "TEXT DEFAULT ''",
            'statement_tech_spec' => "TEXT DEFAULT ''",
            'statement_assess_automated' => 'INTEGER DEFAULT 1',
            'statement_assess_manual' => 'INTEGER DEFAULT 1',
            'statement_assess_user_testing' => 'INTEGER DEFAULT 0',
            'statement_assess_external_audit' => 'INTEGER DEFAULT 0',
            'export_tools_enabled' => 'INTEGER DEFAULT 1',
            'export_ai_prompts_enabled' => 'INTEGER DEFAULT 1',
            'export_tickets_enabled' => 'INTEGER DEFAULT 1',
            'export_devtools_enabled' => 'INTEGER DEFAULT 1'
        ];
    }

    foreach ($columnsToAdd as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            $pdo->exec("ALTER TABLE sites ADD COLUMN `$colName` $colDef");
            echo "Added column $colName to sites table.\n";
        } else {
            echo "Column $colName already exists in sites table.\n";
        }
    }

    echo "Update v73 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
