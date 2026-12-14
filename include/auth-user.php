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
if (isset($_SESSION['user_logged_in'])) {
    session_regenerate_id(true);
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
            header("Location: ../costumer/verify-email-required.html");
            exit;
        }

        $_SESSION['user_email_verified'] = true;
    } catch (PDOException $e) {
        error_log($e->getMessage());
        header("Location: ../costumer/sign-in.php");
        exit;
    }
}