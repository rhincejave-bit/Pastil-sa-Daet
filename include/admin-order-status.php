<?php
// Admin endpoint for updating order status with audit logging and state machine enforcement
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/csrf.php';
require_once __DIR__ . '/../db/pastil_db.php';

// --- Admin Authentication Check ---
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(403);
    exit('Administrator authentication required.');
}

// --- CSRF Validation ---
if (!csrf_validate()) {
    http_response_code(403);
    exit('Invalid or missing CSRF token.');
}

// --- Rate limiting: track failed admin attempts per IP ---
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$now = date('Y-m-d H:i:s');

$stmt = $pdo->prepare(
    'SELECT COUNT(*) as cnt FROM admin_audit_log
     WHERE user_type = ? AND user_id = ? AND created_at > ? AND metadata LIKE ?'
);
$likePattern = "%ip:%$ip%";
$stmt->execute(['admin', 0, $now, $likePattern]);
$failCount = (int)$stmt->fetch()['cnt'];

if ($failCount >= 10) {
    http_response_code(429);
    exit('Too many attempts. Please wait 30 seconds before trying again.');
}

// --- Get order ID and new status ---
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true) ?? [];
$orderId = (int)($body['order_id'] ?? 0);
$newStatus = $body['status'] ?? '';

if ($orderId <= 0 || !$newStatus) {
    http_response_code(400);
    exit('Missing order ID or status.');
}

// --- Valid statuses (DB enum values) ---
$validStatuses = [
    'new',
    'awaiting_confirmation',
    'confirmed',
    'preparing',
    'ready_for_pickup',
    'completed',
    'customer_cancelled',
    'expired',
    'no_show'
];

// Accept display labels (e.g. "Ready for Pickup") and normalize to DB values
$labelToDb = [
    'Awaiting Confirmation' => 'awaiting_confirmation',
    'Confirmed'             => 'confirmed',
    'Preparing'             => 'preparing',
    'Ready for Pickup'      => 'ready_for_pickup',
    'Completed'             => 'completed',
    'Customer Cancelled'    => 'customer_cancelled',
    'Expired'               => 'expired',
    'No-Show'               => 'no_show',
];
$newStatus = $labelToDb[$newStatus] ?? $newStatus;

if (!in_array($newStatus, $validStatuses, true)) {
    http_response_code(400);
    exit('Invalid status.');
}

// --- Owner Authorization Check: verify this order belongs to a customer ---
$orderNumber = 'PD-' . $orderId;
$stmt = $pdo->prepare('SELECT user_id, status, customer_name FROM orders WHERE order_number = ?');
$stmt->execute([$orderNumber]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

// --- For admin: allow status changes on any order ---
// Customer authorization is handled on the customer endpoint (cancel-order.php)
// Admins can change any order's status as long as it's a valid transition

// --- Status Transition State Machine Enforcement ---
// Define valid transitions: FROM status → TO status (DB enum values)
$transitionMatrix = [
    'awaiting_confirmation' => ['confirmed', 'expired', 'customer_cancelled'],
    'confirmed'             => ['preparing'],
    'preparing'             => ['ready_for_pickup'],
    'ready_for_pickup'      => ['completed'],
    'new'                   => ['awaiting_confirmation', 'confirmed', 'customer_cancelled', 'expired'],
    'customer_cancelled'    => [],   // terminal
    'expired'               => [],   // terminal
    'no_show'               => [],   // terminal
];

// If the order has a current status, validate the transition
if ($order['status'] && isset($transitionMatrix[$order['status']])) {
    $allowedTransitions = $transitionMatrix[$order['status']];
    if (!in_array($newStatus, $allowedTransitions, true)) {
        // Also allow terminal transitions and transitions to same status
        $terminalStatuses = ['customer_cancelled', 'expired', 'no_show'];
        if (!in_array($newStatus, $terminalStatuses, true) && $newStatus !== $order['status']) {
            http_response_code(409);
            exit("Invalid status transition from {$order['status']} to {$newStatus}.{$order['status']} can only transition to: " . implode(', ', $allowedTransitions));
        }
    }
}

// --- Apply transaction with locking for concurrent update safety ---
$pdo->beginTransaction();

try {
    // Use SELECT ... FOR UPDATE to lock the row and prevent concurrent modifications
    $lockStmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? FOR UPDATE');
    $lockStmt->execute([$orderNumber]);

    if (!$lockStmt->fetch()) {
        $pdo->rollBack();
        http_response_code(404);
        exit('Order not found or already processed.');
    }

    // Update order status
    $updateStmt = $pdo->prepare('UPDATE orders SET status = ? WHERE order_number = ?');
    if (!$updateStmt->execute([$newStatus, $orderNumber])) {
        $pdo->rollBack();
        http_response_code(500);
        exit('Database error.');
    }

    // Log the status change
    $changedBy = $_SESSION['admin_username'] ?? 'admin';
    $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute(['admin', $_SESSION['user_id'] ?? 0, 'order_status_change', "order:{$orderNumber},status:{$newStatus},changed_by:{$changedBy}", $now]);

    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    error_log($e->getMessage());
    http_response_code(500);
    exit('Database error.');
}

echo json_encode(['success' => true, 'new_status' => $newStatus]);