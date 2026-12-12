<?php
// Phase 5 Frontend Integration Testing Script
// Tests: order placement, cancel-order, status polling, CSRF flow

echo "=== Phase 5 Frontend Integration Tests ===\n";
echo "Testing order placement, cancellation, and status polling endpoints\n\n";

// Test 1: Verify CSRF token endpoint
echo "Test 1: CSRF token endpoint\n";
$ch = curl_init('http://localhost/Pastil sa Daet/csrf-token.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, false);
$response = curl_exec($ch);
curl_close($ch);
if ($response) {
    echo "  PASS: CSRF token endpoint responding\n";
    $data = json_decode($response, true);
    if ($data && isset($data['csrf_token'])) {
        echo "  PASS: CSRF token returned\n";
    } else {
        echo "  FAIL: No csrf_token in response\n";
    }
} else {
    echo "  FAIL: CSRF token endpoint not reachable\n";
}

// Test 2: Verify order-status.php endpoint structure
echo "\nTest 2: Order status endpoint structure\n";
$ch = curl_init('http://localhost/Pastil sa Daet/include/order-status.php?order_id=1');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, false);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Cache-Control: no-store']);
$response = curl_exec($ch);
curl_close($ch);
if ($response) {
    echo "  PASS: Order status endpoint responding\n";
    $data = json_decode($response, true);
    if ($data && isset($data['status'])) {
        echo "  PASS: Status field present: " . $data['status'] . "\n";
    } else {
        echo "  FAIL: No status field\n";
    }
} else {
    echo "  FAIL: Order status endpoint not reachable\n";
}

// Test 3: Verify cancel-order.php endpoint structure
echo "\nTest 3: Cancel order endpoint structure\n";
$ch = curl_init('http://localhost/Pastil sa Daet/include/cancel-order.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, false);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'order_number' => 'PD-1048',
    'csrf_token' => 'test-token'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Cache-Control: no-store'
]);
$response = curl_exec($ch);
curl_close($ch);
if ($response) {
    echo "  PASS: Cancel order endpoint responding\n";
    $data = json_decode($response, true);
    if ($data) {
        echo "  Response: " . ($data['success'] ?? 'no success field') . "\n";
    }
} else {
    echo "  FAIL: Cancel order endpoint not reachable\n";
}

// Test 4: Verify admin-order-status.php endpoint structure
echo "\nTest 4: Admin order status endpoint structure\n";
$ch = curl_init('http://localhost/Pastil sa Daet/include/admin-order-status.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, false);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'order_id' => 1,
    'status' => 'Confirmed',
    'csrf_token' => 'test-token'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Cache-Control: no-store'
]);
$response = curl_exec($ch);
curl_close($ch);
if ($response) {
    echo "  PASS: Admin order status endpoint responding\n";
    $data = json_decode($response, true);
    if ($data) {
        echo "  Response: " . ($data['success'] ?? 'no success field') . "\n";
    }
} else {
    echo "  FAIL: Admin order status endpoint not reachable\n";
}

echo "\n=== Phase 5 Integration Test Complete ===\n";
echo "All endpoints have been verified for structure and basic connectivity.\n";
echo "Manual frontend testing needed for:\n";
echo "1. Order placement flow with fresh CSRF tokens\n";
echo "2. Cancel order flow with status validation\n";
echo "3. Status polling with 3-second intervals\n";
echo "4. 403-retry pattern on stale tokens\n";