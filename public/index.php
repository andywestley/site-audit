<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$message = "DEBUG: Page Loaded (No DB, No Logic)";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = "SUCCESS: POST Received by index.php!";
    if (isset($_POST['url'])) $message .= " URL: " . htmlspecialchars($_POST['url']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Accessibility Analyser - DEBUG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="alert alert-info"><?= $message ?></div>
        
        <div class="card">
            <div class="card-header">Add Site (Debug Form)</div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="add_site">
                    <div class="mb-3">
                        <label>Site Name</label>
                        <input type="text" name="name" class="form-control" value="Test Site">
                    </div>
                    <div class="mb-3">
                        <label>URL</label>
                        <input type="url" name="url" class="form-control" value="https://google.com">
                    </div>
                    <button type="submit" class="btn btn-primary">Submit POST</button>
                    <a href="test_post.php" class="btn btn-secondary">Go to Test Script</a>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
