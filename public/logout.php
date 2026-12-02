<?php
/**
 * User Logout.
 *
 * Session termination service. Clears authentication state and 
 * redirects to the login page.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);

$auth->logout();

header('Location: /login.php');
exit;
