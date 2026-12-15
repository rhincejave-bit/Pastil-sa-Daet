<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/csrf.php';

$active_page = 'admin-orders.php';

$status_map = [
    'new'       => 'New',
    'awaiting_confirmation' => 'Awaiting Confirmation',
    'confirmed' => 'Confirmed',
    'preparing' => 'Preparing',
    'ready_for_pickup' => 'Ready for Pickup',
    'completed' => 'Completed',
    'customer_cancelled' => 'Customer Cancelled',
    'expired' => 'Expired',
    'no_show' => 'No-Show',
];

$steps = [
    'new'       => 'Order placed',
    'awaiting_confirmation' => 'Awaiting Confirmation',
    'confirmed' => 'Confirmed',
    'preparing' => 'Preparing',
    'ready_for_pickup' => 'Ready for Pickup',
    'completed' => 'Completed',
    'customer_cancelled' => 'Customer Cancelled',
    'expired' => 'Expired',
    'no_show' => 'No-Show',
];

$next_status = [
    'new' => 'awaiting_confirmation',
    'awaiting_confirmation' => ['confirmed', 'expired', 'customer_cancelled'],
    'confirmed' => 'preparing',
    'preparing' => 'ready_for_pickup',
    'ready_for_pickup' => 'completed',
    'completed' => null,
    'customer_cancelled' => null,
    'expired' => null,
    'no_show' => null,
];
$next_label  = [
    'new' => 'Start preparation',
    'awaiting_confirmation' => ['Confirm order', 'Mark expired', 'Mark cancelled'],
    'confirmed' => 'Start preparing',
    'preparing' => 'Mark ready for pickup',
    'ready_for_pickup' => 'Mark picked up',
    'completed' => null,
    'customer_cancelled' => null,
    'expired' => null,
    'no_show' => null,
];
$badge_class = [
    'new'       => 'status-new',
    'awaiting_confirmation' => 'status-orange',
    'confirmed' => 'status-blue',
    'preparing' => 'status-lime',
    'ready_for_pickup' => 'status-sky',
    'completed' => 'status-completed',
    'customer_cancelled' => 'status-cancelled',
    'expired' => 'status-red',
    'no_show' => 'status-grey',
];

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$order = null;
$items = [];

if ($id) {
    $stmt = $pdo->prepare("
        SELECT o.*,
               DATEDIFF(CURDATE(), DATE(o.created_at)) AS days_ago,
               u.id    AS account_id,
               u.email AS account_email
        FROM orders o
        LEFT JOIN users u ON u.id = o.user_id
        WHERE o.id = ?
    ");
    $stmt->execute([$id]);
    $order = $stmt->fetch() ?: null;
}

if ($order && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }

    $action  = $_POST['action'] ?? '';
    $current = $order['status'];
    $new     = null;

    if ($action === 'advance' && isset($next_status[$current])) {
        $new = $next_status[$current];
    } elseif ($action === 'cancel' && in_array($current, ['new', 'awaiting_confirmation', 'confirmed'], true)) {
        $new = 'customer_cancelled';
    }

    if ($new !== null) {
        $upd = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ? AND status = ?');
        $upd->execute([$new, $id, $current]);
    }

    header('Location: admin-order-details.php?id=' . $id);
    exit;
}

if ($order) {
    $stmt = $pdo->prepare(
        'SELECT item_name, quantity, unit_price, subtotal
         FROM order_items WHERE order_id = ? ORDER BY id'
    );
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();
}

function placed_text(int $days, string $created_at): string
{
    $time = date('g:i A', strtotime($created_at));

    if ($days === 0) {
        return 'Placed today at ' . $time;
    }
    if ($days === 1) {
        return 'Placed yesterday at ' . $time;
    }
    return 'Placed ' . date('M j, Y', strtotime($created_at)) . ' at ' . $time;
}

$step_keys     = array_keys($steps);
$current_index = $order ? array_search($order['status'], $step_keys, true) : false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Order Details</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/styles/admin.css?v=<?= time() ?>">
</head>
<body class="d-flex">

<?php include '../include/aside.php'; ?>

<div class="admin-main overflow-hidden">
    <header class="admin-topbar d-flex align-items-center gap-3">
        <button class="sidebar-toggler d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Open menu">
            <span></span><span></span><span></span>
        </button>
        <div>
            <?php if ($order): ?>
                <h1 class="admin-page-title">Order #<?= htmlspecialchars($order['order_number']) ?></h1>
                <p class="admin-page-subtitle"><?= placed_text((int)$order['days_ago'], $order['created_at']) ?></p>
            <?php else: ?>
                <h1 class="admin-page-title">Order Information</h1>
                <p class="admin-page-subtitle">Order details</p>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <input type="text" class="admin-search-input d-none d-sm-block" placeholder="Search...">
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <?php if (!$order): ?>

            <div class="admin-card p-4">
                <h5>Order not found</h5>
                <p class="mb-3 text-muted">This order doesn't exist or was removed.</p>
                <a href="admin-orders.php" class="btn-outline-pill btn-pill-md text-decoration-none">Back to orders</a>
            </div>

        <?php else: ?>

            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <a href="admin-orders.php" class="btn-outline-pill btn-pill-sm text-decoration-none">Back to orders</a>

                <span class="badge-status <?= $badge_class[$order['status']] ?? '' ?>">
                    <?= htmlspecialchars($status_map[$order['status']] ?? $order['status']) ?>
                </span>

                <div class="ms-auto d-flex flex-wrap gap-2">
                    <?php if (in_array($order['status'], ['new', 'awaiting_confirmation', 'confirmed'], true)): ?>
                        <form method="post" class="m-0" onsubmit="return confirm('Cancel this order?');">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="order_id" value="<?= $id ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn-outline-pill btn-pill-md">Cancel order</button>
                        </form>
                    <?php endif; ?>

                    <?php if (isset($next_status[$order['status']])): ?>
                        <form method="post" class="m-0">
                            <input type="hidden" name="action" value="advance">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn-gradient-lime btn-pill-md">
                                <?= htmlspecialchars($next_label[$order['status']]) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row g-3">

                <div class="col-12 col-xl-8">
                    <div class="d-flex flex-column gap-3">

                        <div class="admin-card">
                            <h2 class="panel-title mb-3">Items</h2>
                            <div class="table-responsive">
                                <table class="admin-table">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th>Qty</th>
                                            <th>Price</th>
                                            <th class="text-end">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($items)): ?>
                                            <tr>
                                                <td colspan="4" class="text-center text-muted py-3">No items in this order.</td>
                                            </tr>
                                        <?php endif; ?>

                                        <?php foreach ($items as $item): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($item['item_name']) ?></td>
                                                <td><?= (int)$item['quantity'] ?></td>
                                                <td>₱<?= number_format((float)$item['unit_price'], 2) ?></td>
                                                <td class="text-end">₱<?= number_format((float)$item['subtotal'], 2) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-3 px-2">
                                <strong>Total</strong>
                                <strong>₱<?= number_format((float)$order['total_amount'], 2) ?></strong>
                            </div>
                        </div>

                        <div class="admin-card">
                            <h2 class="panel-title mb-3">Order status</h2>

                            <div class="order-steps">
                                <?php foreach ($steps as $key => $label): ?>
                                    <?php
                                    $i = array_search($key, $step_keys, true);
                                    if ($current_index === false) {
                                        $step_class = '';
                                    } elseif ($i < $current_index) {
                                        $step_class = 'done';
                                    } elseif ($i === $current_index) {
                                        $step_class = 'current';
                                    } else {
                                        $step_class = '';
                                    }
                                    ?>
                                    <div class="order-step <?= $step_class ?>"><?= htmlspecialchars($label) ?></div>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($order['status'] === 'customer_cancelled'): ?>
                                <p class="text-muted small mt-3 mb-0">This order was cancelled.</p>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>

                <div class="col-12 col-xl-4">
                    <div class="d-flex flex-column gap-3">

                        <div class="admin-card">
                            <h2 class="panel-title mb-3">Customer</h2>

                            <div class="d-flex align-items-center gap-3 mb-3">
                                <div class="inbox-avatar flex-shrink-0">
                                    <?= htmlspecialchars(mb_strtoupper(mb_substr($order['customer_name'], 0, 1))) ?>
                                </div>
                                <div>
                                    <strong><?= htmlspecialchars($order['customer_name']) ?></strong>
                                    <div class="small text-muted">
                                        <?= $order['account_id'] ? 'Registered customer' : 'Guest' ?>
                                    </div>
                                </div>
                            </div>

                            <div class="small text-muted">Mobile number</div>
                            <div class="mb-2"><?= htmlspecialchars($order['customer_phone'] ?: '-') ?></div>

                            <div class="small text-muted">Email</div>
                            <div class="mb-3"><?= htmlspecialchars($order['account_email'] ?: '-') ?></div>

                            <?php if ($order['account_id']): ?>
                                <a href="admin-customers.php" class="btn-outline-pill btn-pill-sm text-decoration-none">View customer</a>
                            <?php endif; ?>
                        </div>

                        <div class="admin-card">
                            <h2 class="panel-title mb-3"><?= htmlspecialchars(ucfirst($order['service_type'] ?? 'take-out')) ?></h2>

                            <div class="small text-muted">Pick-up time</div>
                            <div class="mb-2">
                                <?php $pickup = $order['pickup_time'] ?: 'As soon as possible'; ?>
                                <?= htmlspecialchars(preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $pickup) ? date('g:i A', strtotime($pickup)) : $pickup) ?>
                            </div>

                            <div class="small text-muted">Notes</div>
                            <div><?= !empty($order['notes']) ? nl2br(htmlspecialchars($order['notes'])) : 'No notes from the customer' ?></div>
                        </div>

                    </div>
                </div>

            </div>

        <?php endif; ?>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
