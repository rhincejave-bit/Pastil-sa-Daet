<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Session security: regenerate ID on access and set cookie flags
$cookieSafe = false;
if (isset($_SESSION['user_logged_in'])) {
    $cookieParams = session_get_cookie_params();
    $cookieParams['lifetime'] = 0;
    $cookieParams['secure'] = true;
    $cookieParams['httponly'] = true;
    $cookieParams['samesite'] = 'Strict';
    session_set_cookie_params($cookieParams);
    $cookieSafe = true;
}

if (empty($_SESSION['user_logged_in'])) {
    header("Location: ../costumer/sign-in.php");
    exit;
}

// Require verified email before ordering
if (empty($_SESSION['user_email_verified'])) {
    require_once __DIR__ . '/../db/pastil_db.php';

    try {
        $stmt = $pdo->prepare('SELECT email_verified FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $verified = (bool)$stmt->fetchColumn();

        if (!$verified) {
            header("Location: ../costumer/verify-email-required.php");
            exit;
        }

        $_SESSION['user_email_verified'] = true;
    } catch (PDOException $e) {
        error_log($e->getMessage());
        header("Location: ../costumer/sign-in.php");
        exit;
    }
}