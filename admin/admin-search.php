<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/auth.php';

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

$q = mb_substr(trim($_GET['q'] ?? ''), 0, 100);

$orders    = [];
$customers = [];
$messages  = [];
$products  = [];

if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';

    $stmt = $pdo->prepare("
        SELECT id, order_number, customer_name, total_amount, status
        FROM orders
        WHERE order_number LIKE ?
           OR customer_name LIKE ?
           OR customer_phone LIKE ?
           OR id IN (SELECT order_id FROM order_items WHERE item_name LIKE ?)
        ORDER BY created_at DESC, id DESC
        LIMIT 20
    ");
    $stmt->execute([$like, $like, $like, $like]);
    $orders = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT id, COALESCE(NULLIF(full_name, ''), username) AS name, email, phone_number
        FROM users
        WHERE role = 'customer'
          AND (full_name LIKE ? OR username LIKE ? OR email LIKE ? OR phone_number LIKE ?)
        ORDER BY created_at DESC
        LIMIT 20
    ");
    $stmt->execute([$like, $like, $like, $like]);
    $customers = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT id, sender_name, subject, message, is_read
        FROM messages
        WHERE sender_name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?
        ORDER BY created_at DESC, id DESC
        LIMIT 20
    ");
    $stmt->execute([$like, $like, $like, $like]);
    $messages = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT p.id, p.name, c.name AS category, p.price
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ?
        ORDER BY p.name
        LIMIT 20
    ");
    $stmt->execute([$like, $like, $like]);
    $products = $stmt->fetchAll();
}

$total = count($orders) + count($customers) + count($messages) + count($products);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Search</title>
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
            <h1 class="admin-page-title">Search</h1>
            <p class="admin-page-subtitle">
                <?php if ($q === ''): ?>
                    Search orders, customers, messages, and products
                <?php else: ?>
                    <?= $total ?> result<?= $total === 1 ? '' : 's' ?> for “<?= htmlspecialchars($q) ?>”
                <?php endif; ?>
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <input type="text" class="admin-search-input d-none d-sm-block" placeholder="Search..." value="<?= htmlspecialchars($q) ?>">
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <?php if ($q === ''): ?>

            <div class="admin-card p-4">
                <p class="text-muted mb-0">Type something in the search box and press Enter.</p>
            </div>

        <?php elseif ($total === 0): ?>

            <div class="admin-card p-4">
                <h5>No results</h5>
                <p class="text-muted mb-0">Nothing matched “<?= htmlspecialchars($q) ?>”. Try a name, an order number, a phone number, or a product.</p>
            </div>

        <?php else: ?>

            <?php if ($orders): ?>
            <div class="admin-card mb-3">
                <h2 class="panel-title mb-3">Orders <span class="muted">(<?= count($orders) ?>)</span></h2>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $o): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($o['order_number']) ?></strong></td>
                                <td><?= htmlspecialchars($o['customer_name']) ?></td>
                                <td>₱<?= number_format((float)$o['total_amount'], 2) ?></td>
                                <td>
                                    <span class="badge-status <?= $badge_class[$o['status']] ?? '' ?>">
                                        <?= htmlspecialchars($status_map[$o['status']] ?? $o['status']) ?>
                                    </span>
                                </td>
                                <td><a href="admin-order-details.php?id=<?= (int)$o['id'] ?>" class="btn-table-action">View</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($customers): ?>
            <div class="admin-card mb-3">
                <h2 class="panel-title mb-3">Customers <span class="muted">(<?= count($customers) ?>)</span></h2>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th class="d-none d-sm-table-cell">Email</th>
                                <th class="d-none d-md-table-cell">Mobile</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($customers as $c): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                                <td class="d-none d-sm-table-cell"><?= htmlspecialchars($c['email'] ?: '-') ?></td>
                                <td class="d-none d-md-table-cell"><?= htmlspecialchars($c['phone_number'] ?: '-') ?></td>
                                <td><a href="admin-customer-details.php?id=<?= (int)$c['id'] ?>" class="btn-table-action">View</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($messages): ?>
            <div class="admin-card mb-3">
                <h2 class="panel-title mb-3">Messages <span class="muted">(<?= count($messages) ?>)</span></h2>
                <div class="d-flex flex-column">
                    <?php foreach ($messages as $m): ?>
                    <a href="admin-messages.php?id=<?= (int)$m['id'] ?>"
                       class="d-flex gap-3 py-2 border-bottom text-decoration-none text-reset <?= !$m['is_read'] ? 'msg-unread-row' : '' ?>">
                        <div class="smallCircle flex-shrink-0">
                            <?= htmlspecialchars(mb_strtoupper(mb_substr($m['sender_name'], 0, 1))) ?>
                        </div>
                        <div class="overflow-hidden flex-grow-1">
                            <div class="msg-sender"><?= htmlspecialchars($m['sender_name']) ?></div>
                            <div class="msg-subject"><?= htmlspecialchars($m['subject']) ?></div>
                            <div class="msg-snippet text-truncate"><?= htmlspecialchars($m['message']) ?></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($products): ?>
            <div class="admin-card mb-3">
                <h2 class="panel-title mb-3">Products <span class="muted">(<?= count($products) ?>)</span></h2>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="d-none d-sm-table-cell">Category</th>
                                <th>Price</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $p): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                                <td class="d-none d-sm-table-cell muted"><?= htmlspecialchars($p['category'] ?? '-') ?></td>
                                <td>₱<?= number_format((float)$p['price'], 2) ?></td>
                                <td><a href="admin-products.php" class="btn-table-action">Open</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        <?php endif; ?>

    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
