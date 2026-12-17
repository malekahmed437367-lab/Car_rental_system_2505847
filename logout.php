<?php
require 'db.php';

// Require POST + valid CSRF token to prevent Logout-CSRF attacks
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
verify_csrf();

// Clear session data and expire session cookie
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

// Start fresh session for flash feedback
session_start();
session_regenerate_id(true);
set_flash('You have been logged out securely.');
header('Location: index.php');
exit;
