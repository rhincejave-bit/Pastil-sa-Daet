<?php

// Session security: configure cookie flags BEFORE session_start
$cookieParams = [
    'lifetime' => 0,
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Strict',
];
session_set_cookie_params($cookieParams);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Regenerate session ID after starting
if (isset($_SESSION['admin_logged_in'])) {
    session_regenerate_id(true);
}

if (empty($_SESSION['admin_logged_in'])) {
    header("Location: ../admin-login.php");
    exit;
}
