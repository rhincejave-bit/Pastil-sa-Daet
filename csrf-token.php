<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$token = $_SESSION['csrf_token'] ?? '';
if ($token === '') {
    $token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $token;
}

header('Content-Type: application/json');
echo json_encode(['csrf_token' => $token]);