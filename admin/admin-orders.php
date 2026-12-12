<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/csrf.php';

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
$label_to_db = array_flip($status_map);
$statuses    = array_merge(['All'], array_values($status_map));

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

$current = $_GET['status'] ?? 'All';
if (!in_array($current, $statuses, true)) {
    $current = 'All';
}

$sql = "SELECT o.id, o.order_number, o.customer_name, o.total_amount,
               o.status, o.created_at, o.service_type, o.pickup_time,
               GROUP_CONCAT(CONCAT(oi.item_name, ' × ', oi.quantity)
                            ORDER BY oi.id SEPARATOR ', ') AS items
        FROM orders o
        LEFT JOIN order_items oi ON oi.order_id = o.id";

$params = [];
if ($current !== 'All') {
    $sql .= ' WHERE o.status = ?';
    $params[] = $label_to_db[$current];
}
$sql .= ' GROUP BY o.id ORDER BY o.created_at DESC, o.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$visible = [];
foreach ($stmt->fetchAll() as $row) {
    $visible[] = [
        'db_id'      => (int)$row['id'],
        'id'         => $row['order_number'],
        'customer'   => $row['customer_name'],
        'items'      => $row['items'] ?? '-',
        'service'    => ucfirst($row['service_type']),

        'pickup'     => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $row['pickup_time']) ? date('g:i A', strtotime($row['pickup_time'])) : $row['pickup_time'],
        'total'      => '₱' . number_format((float)$row['total_amount'], 2),
        'status_key' => $row['status'],
        'status'     => $status_map[$row['status']] ?? $row['status'],
        'date'       => date('M j, Y', strtotime($row['created_at'])),
    ];
}
$orders = $visible;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Orders</title>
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
            <h1 class="admin-page-title">Orders</h1>
            <p class="admin-page-subtitle">Orders made by customers</p>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <input type="text" class="admin-search-input d-none d-sm-block" placeholder="Search..." data-filter>
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <nav class="filter-bar" aria-label="Filter orders by status">
            <?php foreach ($statuses as $s): ?>
                <a href="?status=<?= urlencode($s) ?>"
                   class="filter-pill <?= $s === $current ? 'active' : '' ?>"
                   <?= $s === $current ? 'aria-current="true"' : '' ?>>
                    <?= htmlspecialchars($s) ?>
                </a>
            <?php endforeach; ?>
                <button class="export ms-auto">
                    Export
                </button>
        </nav>

        <div class="orders-table">
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th class="d-none d-md-table-cell">Items</th>
                            <th class="d-none d-lg-table-cell">Service</th>
                            <th class="d-none d-sm-table-cell">Pick-up</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($visible)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No orders with this status.</td>
                        </tr>
                        <?php endif; ?>

                        <?php foreach ($visible as $o): ?>
                        <tr data-search="<?= htmlspecialchars(mb_strtolower($o['id'] . ' ' . $o['customer'] . ' ' . $o['items'] . ' ' . $o['status'] . ' ' . $o['total'] . ' ' . $o['date'])) ?>">
                            <td class="text-nowrap"><a href="admin-order-details.php?id=<?= $o['db_id'] ?>" class="text-reset text-decoration-none">#<?= htmlspecialchars($o['id']) ?></a></td>
                            <td><?= htmlspecialchars($o['customer']) ?></td>
                            <td class="d-none d-md-table-cell"><?= htmlspecialchars($o['items']) ?></td>
                            <td class="d-none d-lg-table-cell text-nowrap"><?= htmlspecialchars($o['service']) ?></td>
                            <td class="d-none d-sm-table-cell text-nowrap"><?= htmlspecialchars($o['pickup']) ?></td>
                            <td><?= $o['total'] ?></td>
                            <td>
                                <span class="badge-status <?= $badge_class[$o['status_key']] ?? '' ?>">
                                    <?= htmlspecialchars($o['status']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (in_array($o['status_key'], ['new', 'preparing'], true)): ?>
                                    <form method="post" action="admin-order-details.php?id=<?= $o['db_id'] ?>" class="m-0">
                                        <input type="hidden" name="action" value="advance">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn-table-action is-lime">
                                            <?= $o['status_key'] === 'new' ? 'Accept' : 'Mark ready' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <a href="admin-order-details.php?id=<?= $o['db_id'] ?>" class="btn-table-action">View</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <tr class="d-none" data-search-empty>
                            <td colspan="8" class="text-center text-muted py-4">No orders match your search.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
