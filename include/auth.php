<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Session security: set cookie flags and regenerate ID
$cookieSafe = false;
if (isset($_SESSION['admin_logged_in'])) {
    $cookieParams = session_get_cookie_params();
    $cookieParams['lifetime'] = 0;
    $cookieParams['secure'] = true;
    $cookieParams['httponly'] = true;
    $cookieParams['samesite'] = 'Strict';
    session_set_cookie_params($cookieParams);
    $cookieSafe = true;
}

if (empty($_SESSION['admin_logged_in'])) {
    header("Location: ../admin-login.php");
    exit;
}
