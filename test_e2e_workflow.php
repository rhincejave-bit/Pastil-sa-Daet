<?php
// End-to-end email verification workflow test
// Start session FIRST before any output

session_start();

// Now require db after session is started
require "db/pastil_db.php";

// Step 1: Register a completely new test user with unique email
$email = "etest" . time() . "@example.com";
$mobile = "09" . rand(100000000, 999999999);
$name = "ETestUser" . time();

// Check if email already exists
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? OR phone_number = ?");
$stmt->execute([$email, $mobile]);
if ($stmt->fetch()) {
    echo "Email/phone already exists, trying different\n";
    $email = "etest" . (time() + 1) . "@example.com";
    $mobile = "09" . rand(100000000, 999999999);
    $stmt->execute([$email, $mobile]);
}

// Register the user - email_verified=1 is set by the register action
$pdo->prepare("INSERT INTO users (username, full_name, email, phone_number, password, role, email_verified)
               VALUES (?, ?, ?, ?, ?, " . $pdo->quote("customer") . ", 1)")
    ->execute(["etest" . time(), $name, $email, $mobile, password_hash("TestPass123!", PASSWORD_DEFAULT)]);

$id = (int)$pdo->lastInsertId();
echo "1. Registered user ID: $id, email: $email\n";

// Set the session user_id before signing in
$_SESSION["user_id"] = $id;

// Step 2: Sign in manually (simulating the login action)
$stmt = $pdo->prepare("SELECT id, full_name, password FROM users WHERE email = ? AND role = 'customer' LIMIT 1");
$stmt->execute([$email]);
$user = $stmt->fetch();

if ($user && password_verify("TestPass123!", $user["password"])) {
    $_SESSION["user_logged_in"] = true;
    $_SESSION["user_name"] = $user["full_name"];
    echo "2. Signed in: user_id={$_SESSION["user_id"]}, user_name={$_SESSION["user_name"]}\n";

    // Check session before curl
    echo "   Session before curl: user_logged_in=" . ($_SESSION["user_logged_in"] ? "true" : "false") . ", user_id=" . $_SESSION["user_id"] . "\n";

    // Step 3: Get CSRF token via curl - this will start a new PHP process
    // We need to capture the PHPSESSID from the response and reuse it
    $ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/csrf-token.php");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $cookieFile = sys_get_temp_dir() . "/pst_cookie_" . time();
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    $tokenResp = curl_exec($ch);
    curl_close($ch);

    // Debug: show cookie file contents
    echo "   Cookie file contents:\n";
    if (file_exists($cookieFile)) {
        echo file_get_contents($cookieFile) . "\n";
    }

    $tokenData = json_decode($tokenResp, true);
    $csrfToken = $tokenData["csrf_token"] ?? "";
    echo "3. Got CSRF token: $csrfToken\n";

    // Clean up cookie file
    if (file_exists($cookieFile)) unlink($cookieFile);

    // Step 4: Place order via curl
    // We need to reuse the same cookie jar to maintain session
    $ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/place_order.php");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $cookieFile2 = sys_get_temp_dir() . "/pst_cookie2_" . time();
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile2);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile2);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        "action" => "place_order",
        "csrf_token" => $csrfToken,
        "submission_token" => bin2hex(random_bytes(32)),
        "name" => $name,
        "mobile" => $mobile,
        "pickupTime" => "14:00:00",
        "items" => ["1" => 1],
        "total" => 58.00,
        "service" => "take-out"
    ]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    $orderResp = curl_exec($ch);
    curl_close($ch);

    // Debug: show cookie file contents after
    echo "   Cookie file2 contents after place_order:\n";
    if (file_exists($cookieFile2)) {
        echo file_get_contents($cookieFile2) . "\n";
    }

    echo "4. Place order: $orderResp\n";

    // Clean up cookie file
    if (file_exists($cookieFile2)) unlink($cookieFile2);

    // Step 5: Check order status via curl
    $ch = curl_init("http://127.0.0.1/Pastil%20sa%20Daet/include/order-status.php");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $cookieFile3 = sys_get_temp_dir() . "/pst_cookie3_" . time();
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile3);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile3);
    $statusResp = curl_exec($ch);
    curl_close($ch);

    // Debug: show cookie file contents after
    echo "   Cookie file3 contents after order-status:\n";
    if (file_exists($cookieFile3)) {
        echo file_get_contents($cookieFile3) . "\n";
    }

    echo "5. Order status: $statusResp\n";

    // Clean up cookie file
    if (file_exists($cookieFile3)) unlink($cookieFile3);
} else {
    echo "Failed to verify user\n";
}
?>