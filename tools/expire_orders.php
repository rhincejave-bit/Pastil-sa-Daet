<?php
// Automatic order expiration processor
// Converts stale awaiting_confirmation orders to expired after 24 hours
// Usage: php tools/expire_orders.php
// Can be scheduled via Windows Task Scheduler or cron

if (session_status() === PHP_SESSION_NONE) session_start();

require __DIR__ . '/../include/db/pastil_db.php';

$pdo = $db ?? new PDO('mysql:host=localhost;dbname=pastil_db;charset=utf8mb4', 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$now = date('Y-m-d H:i:s');
$cutoff = date('Y-m-d H:i:s', strtotime('-1 hour')); // process orders expired 1+ hour ago

// Find all awaiting_confirmation orders older than 24 hours
$stmt = $pdo->prepare('
    SELECT id, order_number, user_id, order_expires_at
    FROM orders
    WHERE status = "awaiting_confirmation"
    AND order_expires_at IS NOT NULL
    AND order_expires_at < ?
    ORDER BY created_at ASC
');
$stmt->execute([$cutoff]);
$staleOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$processed = 0;
foreach ($staleOrders as $order) {
    // Skip if already has a non-expired expiry (shouldn't happen, but safety)
    if ($order['order_expires_at'] && strtotime($order['order_expires_at']) > time()) {
        continue;
    }

    $pdo->prepare('UPDATE orders SET status = "expired", order_expires_at = NULL WHERE id = ?')
        ->execute([$order['id']]);
    $processed++;

    // Log the expiry
    $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute(['system', $order['user_id'] ?? 0, 'order_expired', "order:{$order['order_number']},auto_expired", $now]);
}

echo "Processed {$processed} orders from awaiting_confirmation to expired.\n";

// Also clean up old placed_orders from session if needed (no-op without a browser session)
// Remove orders that have been expired for more than 30 days from session tracking
if (isset($_SESSION['placed_orders'])) {
    $_SESSION['placed_orders'] = array_filter($_SESSION['placed_orders'], function($oid) use ($pdo) {
        $check = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
        $check->execute([$oid]);
        return $check->fetchColumn() !== 'expired';
    });
}

echo "Session cleanup complete.\n";