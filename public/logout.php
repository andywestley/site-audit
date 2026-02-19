<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);

$auth->logout();

header('Location: /login.php');
exit;
