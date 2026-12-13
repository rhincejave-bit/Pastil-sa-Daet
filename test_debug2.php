<?php
$cookieFile = "C:/xampp/htdocs/Pastil sa Daet/debug_cookies.txt";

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

// Read cookie file contents
echo "\n--- Cookie file contents ---\n";
if (file_exists($cookieFile)) {
    echo file_get_contents($cookieFile) . "\n";
} else {
    echo "File not found\n";
}

// Check session via API
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_POST, false);
$sessionCheck = curl_exec($ch);
curl_close($ch);
echo "\nSession check after login: $sessionCheck\n";

// Clean up
unlink($cookieFile);
?>