<?php
$pdo = new PDO("mysql:host=localhost;dbname=pastil_db", "root", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Step 1: Get fresh CSRF token
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/csrf-token.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEJAR, "debug_cookies.txt");
curl_setopt($ch, CURLOPT_COOKIEFILE, "debug_cookies.txt");
$tokenResp = curl_exec($ch);
curl_close($ch);
$tokenData = json_decode($tokenResp, true);
$csrfToken = $tokenData['csrf_token'];
echo "Got CSRF token: $csrfToken\n";

// Step 2: Login with existing account
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, "debug_cookies.txt");
curl_setopt($ch, CURLOPT_COOKIEFILE, "debug_cookies.txt");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "action" => "login",
    "identity" => "verify2@test.com",
    "password" => "TestPass123!",
    "csrf_token" => $csrfToken
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
$loginResp = curl_exec($ch);
curl_close($ch);
echo "Login: $loginResp\n";

// Debug: Read session contents
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, "debug_cookies.txt");
curl_setopt($ch, CURLOPT_COOKIEFILE, "debug_cookies.txt");
curl_setopt($ch, CURLOPT_POST, false);
$sessionCheck = curl_exec($ch);
curl_close($ch);
echo "Session check: $sessionCheck\n";

// Step 3: Place order
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/place_order.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, "debug_cookies.txt");
curl_setopt($ch, CURLOPT_COOKIEFILE, "debug_cookies.txt");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "action" => "place_order",
    "csrf_token" => $csrfToken,
    "submission_token" => bin2hex(random_bytes(32)),
    "items" => ["pastil" => 1],
    "total" => 58.00,
    "pickupTime" => "2026-12-13 14:00:00"
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
$orderResp = curl_exec($ch);
curl_close($ch);
echo "Place order: $orderResp\n";

// Clean up
unlink("debug_cookies.txt");
?>