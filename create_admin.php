<?php
if (php_sapi_name() !== 'cli' && $_SERVER['REMOTE_ADDR'] !== '127.0.0.1' && $_SERVER['REMOTE_ADDR'] !== '::1') {
    die("This script can only be run from CLI or localhost for security.");
}

require_once __DIR__ . '/vendor/autoload.php';
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/db/database.sqlite');
$auth = new Auth($db);

$username = 'admin';
$password = 'password'; // Default password

if ($argc > 2) {
    $username = $argv[1];
    $password = $argv[2];
}

echo "Creating user '$username'...\n";
$auth->createUser($username, $password);
echo "User created. You can now log in.\n";
echo "Note: If running on a public server, delete this file or ensure it's restricted.\n";
