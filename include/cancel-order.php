<?php
// Customer endpoint for cancelling their own order with CSRF protection
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/csrf.php';

// --- CSRF Validation ---
if (!csrf_validate()) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid or missing CSRF token']);
    exit;
}

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

// --- Read order ID: prefer JSON body (consistent with admin-order-status.php),
//   fall back to form-encoded order_id for admin HTML form submissions ---
$orderId = 0;
$rawBody = file_get_contents('php://input');
if ($rawBody) {
    $body = json_decode($rawBody, true) ?? [];
    if (isset($body['order_id'])) {
        $orderId = (int)$body['order_id'];
    }
}
if ($orderId === 0) {
    $orderId = (int)($_POST['order_id'] ?? 0);
}
$orderNumber = 'PD-' . $orderId;

// Verify user is logged in
if (empty($_SESSION['user_logged_in'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Please sign in first']);
    exit;
}

// Verify the order belongs to this user
$stmt = $pdo->prepare('SELECT id, user_id, status, customer_name FROM orders WHERE order_number = ?');
$stmt->execute([$orderNumber]);
$order = $stmt->fetch();

// Check ownership
if (!$order || $order['user_id'] != $_SESSION['user_id']) {
    http_response_code(403);
    echo json_encode(['error' => 'Order not found or access denied']);
    exit;
}

// Check if order can be cancelled (only awaiting_confirmation or confirmed can be cancelled)
// Statuses are stored as the DB enum's lowercase values
$status = $order['status'] ?? '';
$validCancelStatuses = ['awaiting_confirmation', 'confirmed'];
if (!in_array($status, $validCancelStatuses, true)) {
    http_response_code(400);
    echo json_encode(['error' => "Cannot cancel order with status '{$status}'. Only orders that are Awaiting Confirmation or Confirmed can be cancelled."]);
    exit;
}

// Update status to customer_cancelled
$pdo->prepare('UPDATE orders SET status = ?, customer_cancelled_at = NOW() WHERE order_number = ?')
    ->execute(['customer_cancelled', $orderNumber]);

// Log the cancellation
$pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)')
    ->execute(['admin', $_SESSION['user_id'], 'order_cancelled', "order:{$orderNumber},cancelled_by:{$_SESSION['user_id']}", date('Y-m-d H:i:s')]);

echo json_encode(['success' => true, 'new_status' => 'Customer Cancelled']);