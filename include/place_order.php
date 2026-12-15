<?php
// Place order with CSRF protection and identity verification
ini_set('display_errors', '0');
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) session_start();

// Require login before allowing orders
if (empty($_SESSION['user_logged_in'])) {
    fail('Please sign in first.', 403);
}

// Require verified email before ordering (phone policy configurable via env)
require_once __DIR__ . '/mailer.php';
env_load(__DIR__ . '/../.env');
require_once __DIR__ . '/../db/pastil_db.php';
try {
    $stmt = $pdo->prepare('SELECT email_verified, phone_verified FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Account not found. Please sign in again.', 403);
    }
    if (!(int)$row['email_verified']) {
        fail('Your email must be verified before placing an order. Please verify your email first.', 403);
    }
    if (require_phone_verification() && !(int)$row['phone_verified']) {
        fail('Your phone number must be verified before placing an order. Please verify your phone first.', 403);
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    fail('Something went wrong. Please try again.', 500);
}

// Generate CSRF token if not already set
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Generate submission token if not already set (for duplicate order prevention)
if (empty($_SESSION['submission_token'])) {
    $_SESSION['submission_token'] = bin2hex(random_bytes(32));
}

function fail(string $message, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

// Admin-configurable policy: set REQUIRE_PHONE_VERIFICATION=1 in .env to block
// orders until the customer's phone is verified. Default is off.
function require_phone_verification(): bool {
    return in_array(strtolower(trim($_ENV['REQUIRE_PHONE_VERIFICATION'] ?? '')), ['1', 'true', 'yes'], true);
}

// CSRF token validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    fail('Invalid request.', 400);
}

// Decode input first before CSRF validation
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) fail('Invalid request.', 400);

$csrfToken = is_string($input['csrf_token'] ?? null) ? $input['csrf_token'] : '';
$sessionCsrf = $_SESSION['csrf_token'] ?? '';
if ($sessionCsrf === '' || !hash_equals($sessionCsrf, $csrfToken)) {
    fail('Invalid or missing CSRF token. Refresh the page and try again.', 403);
}

$submissionToken = is_string($input['submission_token'] ?? null) ? $input['submission_token'] : '';

$text = fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';

$name       = $text('name');
$mobile     = $text('mobile');
$pickupTime = $text('pickupTime');

if ($name === '' || mb_strlen($name) > 100) fail('Enter your name (up to 100 characters).');
if (!preg_match('/^[0-9+()\- ]{7,20}$/', $mobile)) fail('Enter a valid mobile number.');
if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $pickupTime)) fail('Choose a pick-up time.');


$serviceMap = ['takeout' => 'take-out', 'dine-in' => 'dine-in'];
$service = $serviceMap[$text('service')] ?? 'take-out';

if ($service === 'dine-in') {
    $guests = filter_var($input['guests'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
    if (!$guests) fail('Enter the number of guests (1 to 20).');
    $pickupTime = date('g:i A', strtotime($pickupTime)) . ', ' . $guests . ($guests === 1 ? ' guest' : ' guests');
}

$items = $input['items'] ?? null;
if (!is_array($items) || !$items || count($items) > 50) fail('Your order is empty or too large.');

$quantities = [];
foreach ($items as $item) {
    $id  = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $qty = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
    if ($id === false || $qty === false) fail('Check your order. Each item can have 1 to 99 pieces.');
    $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
    if ($quantities[$id] > 99) fail('Check your order. Each item can have 1 to 99 pieces.');
}

require __DIR__ . '/../db/pastil_db.php';

try {
    $marks = implode(',', array_fill(0, count($quantities), '?'));
    $stmt  = $pdo->prepare("SELECT id, name, price, is_available FROM products WHERE id IN ($marks)");
    $stmt->execute(array_keys($quantities));

    $products = [];
    foreach ($stmt->fetchAll() as $product) {
        $products[(int)$product['id']] = $product;
    }

    $lines = [];
    $totalCents = 0;
    foreach ($quantities as $id => $qty) {
        if (!isset($products[$id])) {
            fail('An item is no longer on the menu. Refresh the page and try again.');
        }
        if (!$products[$id]['is_available']) {
            fail($products[$id]['name'] . ' is not available right now. Refresh the page and try again.');
        }
        $cents = (int)round($products[$id]['price'] * 100);   // whole centavos avoid rounding errors
        $totalCents += $cents * $qty;
        $lines[] = [$id, $products[$id]['name'], $qty, $cents / 100, $cents * $qty / 100];
    }
    $total = $totalCents / 100;

    $userId = null;
    if (!empty($_SESSION['user_id'])) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $userId = $stmt->fetchColumn() ?: null;
    }

    // The browser may only submit the token this session was issued. A token
    // that no longer matches the session is either a genuine double-click
    // replay (return the original order) or a stale page (reject).
    $sessionToken = $_SESSION['submission_token'] ?? '';
    $tokenOk = $sessionToken !== '' && $submissionToken !== ''
        && hash_equals($sessionToken, $submissionToken);
    if (!$tokenOk) {
        $tokenCheck = $pdo->prepare('SELECT id, order_number, total_amount, status FROM orders WHERE user_id = ? AND submission_token = ? AND status = "awaiting_confirmation"');
        $tokenCheck->execute([$userId, $submissionToken]);
        $existingOrder = $tokenCheck->fetch();
        if ($existingOrder) {
            // Return existing order instead of creating duplicate
            $_SESSION['last_order_id'] = (int)$existingOrder['id'];
            $_SESSION['placed_orders'] = array_slice(array_merge($placedOrders ?? [], [(int)$existingOrder['id']]), -20);
            echo json_encode(['success' => true, 'redirect' => 'order-placed.php', 'order_number' => $existingOrder['order_number'], 'total' => $existingOrder['total_amount'], 'signed_in' => $userId !== null, 'status' => $existingOrder['status']]);
            exit;
        }
        fail('Your order session expired. Refresh the page and try again.', 409);
    }

    // Also check DB for very recent orders (within 1 minute) as extra guard
    $recentCheck = $pdo->prepare('SELECT id FROM orders WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
    $recentCheck->execute([$userId]);
    if ($recentCheck->fetch()) {
        fail('You just placed an order very recently. Please wait before placing another.', 403);
    }

    // Set new order status to awaiting_confirmation (DB enum value) by default
    $_SESSION['order_status'] = 'awaiting_confirmation';

    // Check order expiration: only awaiting_confirmation orders can expire
    $expiryCheck = $pdo->prepare('SELECT id, status, order_expires_at FROM orders WHERE user_id = ? AND status = "awaiting_confirmation" ORDER BY created_at DESC LIMIT 1');
    $expiryCheck->execute([$userId]);
    $recentExpiry = $expiryCheck->fetch();
    if ($recentExpiry && $recentExpiry['order_expires_at'] && strtotime($recentExpiry['order_expires_at']) < time()) {
        // Order has expired, update status to expired
        $pdo->prepare('UPDATE orders SET status = "expired", order_expires_at = NULL WHERE id = ?')->execute([$recentExpiry['id']]);
        fail('This order has expired and cannot be placed. A new order may be created.', 403);
    }

    for ($attempt = 1; ; $attempt++) {
        try {
            $pdo->beginTransaction();

            $last = (int)$pdo->query("SELECT MAX(CAST(SUBSTRING(order_number, 4) AS UNSIGNED)) FROM orders")->fetchColumn();
            $orderNumber = 'PD-' . ($last ? $last + 1 : 1048);

            // Schedule automatic expiry for unconfirmed orders (24 hours from
            // creation) BEFORE the insert so the row is persisted complete.
            $orderExpiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));

            $pdo->prepare('INSERT INTO orders (order_number, user_id, customer_name, customer_phone, service_type, pickup_time, total_amount, submission_token, order_expires_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$orderNumber, $userId, $name, $mobile, $service, $pickupTime, $total, $submissionToken, $orderExpiresAt]);
            $orderId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare('INSERT INTO order_items (order_id, product_id, item_name, quantity, unit_price, subtotal)
                                   VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($lines as $line) {
                $stmt->execute(array_merge([$orderId], $line));
            }

            // Rotate the token on success: the next order must carry a fresh
            // token, and the UNIQUE key rejects replay of this one.
            $_SESSION['submission_token'] = bin2hex(random_bytes(32));

            $pdo->commit();
            break;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e->getCode() !== '23000' || $attempt >= 3) throw $e;
        }
    }

    $_SESSION['last_order_id']  = $orderId;
    $_SESSION['placed_orders']  = array_slice(array_merge($placedOrders ?? [], [$orderId]), -20);

    // Set new order status to awaiting_confirmation (DB enum value) by default
    // Unconfirmed orders must never enter preparation — they stay awaiting_confirmation
    // until an admin explicitly confirms them
    $_SESSION['order_status'] = 'awaiting_confirmation';

    echo json_encode(['success' => true, 'redirect' => 'order-placed.php', 'order_number' => $orderNumber, 'total' => $total, 'signed_in' => $userId !== null, 'status' => 'awaiting_confirmation']);
} catch (PDOException $e) {
    error_log($e->getMessage());
    fail('Something went wrong. Please try again.', 500);
}