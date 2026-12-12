<?php
// Order helpers

$statuses = ['new' => 'Order placed', 'awaiting_confirmation' => 'Awaiting Confirmation', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing', 'ready_for_pickup' => 'Ready for Pickup', 'completed' => 'Completed', 'customer_cancelled' => 'Customer Cancelled', 'expired' => 'Expired', 'no_show' => 'No-Show'];
$steps    = ['new' => 'Order placed', 'awaiting_confirmation' => 'Awaiting Confirmation', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing', 'ready_for_pickup' => 'Ready for Pickup', 'completed' => 'Completed', 'customer_cancelled' => 'Customer Cancelled', 'expired' => 'Expired', 'no_show' => 'No-Show'];

function for_service(array $labels, string $service): array {
    if ($service !== 'dine-in') return $labels;
    return str_replace(['Ready for pick-up', 'Picked up'], ['Ready to serve', 'Served'], $labels);
}

function time_label(string $service): string {
    return $service === 'dine-in' ? 'Arrival time' : 'Pick-up time';
}

function e($text): string { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
function peso($amount): string { return '₱' . number_format((float)$amount, 2); }

function placed_label(int $time): string {
    $zone   = new DateTimeZone('Asia/Manila');
    $placed = (new DateTime('@' . $time))->setTimezone($zone);
    $today  = new DateTime('now', $zone);
    $clock  = $placed->format('g:i A');
    if ($placed->format('Y-m-d') === $today->format('Y-m-d')) return "Today · placed $clock";
    if ($placed->format('Y-m-d') === (clone $today)->modify('-1 day')->format('Y-m-d')) return "Yesterday · $clock";
    $format = $placed->format('Y') === $today->format('Y') ? 'D, M j' : 'D, M j, Y';
    return $placed->format($format) . " · $clock";
}

function placed_time(int $time): string {
    return (new DateTime('@' . $time))->setTimezone(new DateTimeZone('Asia/Manila'))->format('g:i A');
}

function pickup_label(string $text): string {
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $text) ? date('g:i A', strtotime($text)) : $text;
}

function load_order(PDO $pdo, int $orderId): ?array {
    $stmt = $pdo->prepare('SELECT id, order_number, user_id, customer_name, customer_phone, service_type, pickup_time,
                                  total_amount, status, UNIX_TIMESTAMP(created_at) AS placed
                           FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) return null;

    $isOwner  = !empty($_SESSION['user_id']) && (int)$order['user_id'] === (int)$_SESSION['user_id'];
    $isPlacer = in_array($orderId, $_SESSION['placed_orders'] ?? [], true);
    if (!$isOwner && !$isPlacer) return null;

    $stmt = $pdo->prepare('SELECT item_name, quantity, unit_price, subtotal FROM order_items WHERE order_id = ? ORDER BY id');
    $stmt->execute([$orderId]);
    $order['items'] = $stmt->fetchAll();
    return $order;
}
