<?php
$cookieFile = "C:/xampp/htdocs/Pastil sa Daet/debug3_cookies.txt";

// Step 1: Get fresh CSRF token
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/csrf-token.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
$tokenResp = curl_exec($ch);
curl_close($ch);
$tokenData = json_decode($tokenResp, true);
$csrfToken = $tokenData['csrf_token'];
echo "Got CSRF token: $csrfToken\n";

// Step 2: Login with CSRF token
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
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

// Read the cookie file to see what was saved
echo "\n--- Cookie file contents ---\n";
if (file_exists($cookieFile)) {
    echo "Cookie file exists, size: " . filesize($cookieFile) . " bytes\n";
    $contents = file_get_contents($cookieFile);
    echo substr($contents, 0, 500) . "\n";
} else {
    echo "File not found\n";
}

// Check session via API - read page without POST
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_POST, false);
$sessionCheck = curl_exec($ch);
curl_close($ch);
echo "\nSession check after login: $sessionCheck\n";

// Step 3: Place order
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/place_order.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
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
unlink($cookieFile);
?>