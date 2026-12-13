<?php
// End-to-end email verification workflow test
// Uses proper cookie jar handling across multiple curl requests

$cookieFile = tempnam(sys_get_temp_dir(), 'pst_cookie');
if (!$cookieFile) { die("Failed to create cookie file\n"); }

// Step 1: Get fresh CSRF token
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/csrf-token.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
$tokenResp = curl_exec($ch);
curl_close($ch);
if (!$tokenResp) { die("CSRF token request failed\n"); }
$tokenData = json_decode($tokenResp, true);
$csrfToken = $tokenData["csrf_token"] ?? '';
echo "1. Got CSRF token: $csrfToken\n";

// Step 2: Register a new test user
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "action" => "register",
    "username" => "e2e_test_user",
    "email" => "e2e_test_" . time() . "@test.com",
    "fullName" => "E2E Test User",
    "mobile" => "09171234567",
    "password" => "TestPass123!",
    "confirmPassword" => "TestPass123!",
    "agree" => "on",
    "csrf_token" => $csrfToken
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
$registerResp = curl_exec($ch);
curl_close($ch);
echo "2. Register: $registerResp\n";

// Step 3: Login
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "action" => "login",
    "identity" => "e2e_test_" . time() . "@test.com",
    "password" => "TestPass123!",
    "csrf_token" => $csrfToken
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
$loginResp = curl_exec($ch);
curl_close($ch);
echo "3. Login: $loginResp\n";

// Step 4: Check session state
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/customer-auth.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
$sessionCheck = curl_exec($ch);
curl_close($ch);
echo "4. Session check: $sessionCheck\n";

// Step 5: Place order (this requires email_verified=1)
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/place_order.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "action" => "place_order",
    "csrf_token" => $csrfToken,
    "submission_token" => bin2hex(random_bytes(32)),
    "name" => "E2E Test User",
    "mobile" => "09171234567",
    "pickupTime" => "14:00:00",
    "items" => ["1" => 1],
    "total" => 58.00,
    "service" => "take-out"
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
$orderResp = curl_exec($ch);
curl_close($ch);
echo "5. Place order: $orderResp\n";

// Step 6: Check order status
$ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/order-status.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
$statusResp = curl_exec($ch);
curl_close($ch);
echo "6. Order status: $statusResp\n";

// Cleanup
unlink($cookieFile);
echo "\n--- Test complete ---\n";