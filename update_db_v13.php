<?php
// update_db_v13.php
// Add columns for Accessibility Statement details

$dbPath = __DIR__ . '/../db/database.sqlite';
$db = new PDO("sqlite:$dbPath");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Adding statement columns to sites table...\n";

$columns = [
    'org_name' => 'TEXT',
    'statement_contact_email' => 'TEXT',
    'statement_contact_phone' => 'TEXT',
    'statement_response_days' => 'TEXT',
    'statement_feedback_contact' => 'TEXT',
    'statement_fix_date' => 'TEXT'
];

foreach ($columns as $col => $type) {
    try {
        $db->exec("ALTER TABLE sites ADD COLUMN $col $type DEFAULT ''");
        echo "Added column: $col\n";
    } catch (PDOException $e) {
        // Ignore if error is likely "duplicate column name"
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
             echo "Column $col already exists.\n";
        } else {
             echo "Error adding $col: " . $e->getMessage() . "\n";
        }
    }
}

echo "Migration v13 complete.\n";
