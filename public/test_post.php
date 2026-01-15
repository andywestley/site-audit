<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$message = "Waiting for POST...";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = "SUCCESS: POST Received!<br>";
    $message .= "Data: " . print_r($_POST, true);
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>POST Test</title>
</head>
<body>
    <h1>POST Diagnostics</h1>
    <div style="background: #eee; padding: 20px; border: 1px solid #ccc;">
        <strong>Status:</strong> <?= $message ?>
    </div>
    <hr>
    <form method="post">
        <label>Test Input (Safe):</label>
        <input type="text" name="test_value" value="Hello World">
        <br><br>
        <label>Test URL (Risky):</label>
        <input type="text" name="url" value="https://google.com">
        <br><br>
        <button type="submit">Submit POST</button>
    </form>
</body>
</html>
