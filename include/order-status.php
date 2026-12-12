<?php
// Order status endpoint for frontend polling with ownership verification
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../db/pastil_db.php';

// Allow AJAX polling from any origin
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$orderId = (int)($_GET['order_id'] ?? 0);
if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid order ID']);
    exit;
}

$orderNumber = 'PD-' . $orderId;

// Fetch order (LEFT JOIN so guest orders without a user still resolve)
$stmt = $pdo->prepare('SELECT o.* FROM orders o WHERE o.order_number = ?');
$stmt->execute([$orderNumber]);
$order = $stmt->fetch();

// Ownership / authorization check
$userCanAccess = false;

if (!empty($_SESSION['user_logged_in']) && !empty($_SESSION['user_id'])) {
    // Customer logged in: only return orders belonging to this user
    if ($order['user_id'] == $_SESSION['user_id']) {
        $userCanAccess = true;
    }
    // If order doesn't belong to logged-in user, still don't expose it
} elseif (empty($order['user_id'])) {
    // No user logged in and the order has no owner (guest order):
    // allow limited polling since no account data can be leaked
    $userCanAccess = true;
}

if (!$order || !$userCanAccess) {
    http_response_code(404);
    echo json_encode(['status' => 'Not found']);
    exit;
}

// Return order status (DB enum value; frontend maps it to display labels)
$status = $order['status'] ?? 'awaiting_confirmation';

echo json_encode([
    'status' => $status,
    'order_number' => $order['order_number'],
    'customer_name' => $order['customer_name'] ?? '',
    'total_amount' => $order['total_amount'] ?? 0,
]);