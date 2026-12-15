<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../db/pastil_db.php';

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

$today = $pdo->query('SELECT CURDATE()')->fetchColumn();

$orders_today = (int)$pdo->query("  SELECT COUNT(*) FROM orders
                                    WHERE created_at >= CURDATE()
                                        AND created_at < CURDATE() + INTERVAL 1 DAY
                                ")->fetchColumn();

$to_prepare = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('awaiting_confirmation', 'confirmed', 'preparing')")->fetchColumn();

$visitor_row = $pdo->query("    SELECT COUNT(*) AS today,
                                    COALESCE(SUM(prev.visitor_id IS NOT NULL), 0) AS returning_visitors
                                FROM (SELECT DISTINCT visitor_id
                                    FROM visits
                                    WHERE visited_at >= CURDATE()
                                        AND visited_at < CURDATE() + INTERVAL 1 DAY) t
                                LEFT JOIN (SELECT DISTINCT visitor_id
                                        FROM visits
                                        WHERE visited_at < CURDATE()) prev
                                    ON prev.visitor_id = t.visitor_id
")->fetch();

$visitors_today     = (int)$visitor_row['today'];
$returning_visitors = (int)$visitor_row['returning_visitors'];

$unread_messages = (int)$pdo->query("SELECT COUNT(*) FROM messages WHERE is_read = 0")->fetchColumn();

$minutes = $pdo->query('SELECT TIMESTAMPDIFF(MINUTE, MAX(created_at), NOW()) FROM messages')->fetchColumn();

if ($minutes === null) {
    $messages_sub = 'No messages yet';
} else {
    $minutes = (int)$minutes;
    $units = [
        'year'   => 525600,
        'month'  => 43200,
        'week'   => 10080,
        'day'    => 1440,
        'hour'   => 60,
        'minute' => 1,
    ];

    $time_ago = 'just now';
    foreach ($units as $name => $size) {
        if ($minutes >= $size) {
            $value    = intdiv($minutes, $size);
            $time_ago = $value . ' ' . $name . ($value === 1 ? '' : 's') . ' ago';
            break;
        }
    }
    $messages_sub = 'Latest ' . $time_ago;
}

$products_active = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_available = 1")->fetchColumn();
$products_hidden = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_available = 0")->fetchColumn();

$stats = [
    ['label' => 'New orders today', 'value' => $orders_today,     'sub' => $to_prepare . ' to prepare'],
    ['label' => 'Visitors today',   'value' => $visitors_today,   'sub' => $returning_visitors . ' returning'],
    ['label' => 'Unread messages',  'value' => $unread_messages,  'sub' => $messages_sub],
    ['label' => 'Active products',  'value' => $products_active,  'sub' => $products_hidden . ' hidden'],
];

$recent_orders = $pdo->query("  SELECT o.id, o.order_number, o.customer_name, o.total_amount, o.status,
                                    GROUP_CONCAT(CONCAT(i.item_name, ' × ', i.quantity)
                                                    ORDER BY i.id SEPARATOR ', ') AS items
                                FROM orders o
                                LEFT JOIN order_items i ON i.order_id = o.id
                                GROUP BY o.id
                                ORDER BY o.created_at DESC, o.id DESC
                                LIMIT 5
                            ")->fetchAll();

$recent_messages = $pdo->query("    SELECT id, sender_name, subject, message, is_read
                                    FROM messages
                                    ORDER BY created_at DESC, id DESC
                                    LIMIT 3
                                ")->fetchAll();

$per_day = $pdo->query("SELECT DATE(visited_at) AS day, COUNT(DISTINCT visitor_id) AS total
                        FROM visits
                        WHERE visited_at >= CURDATE() - INTERVAL 6 DAY
                        GROUP BY DATE(visited_at)
                    ")->fetchAll(PDO::FETCH_KEY_PAIR);

$visits = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime($today . " -$i day"));
    $visits[date('D', strtotime($day))] = (int)($per_day[$day] ?? 0);
}

$week_visitors = (int)$pdo->query("SELECT COUNT(DISTINCT visitor_id) FROM visits WHERE visited_at >= NOW() - INTERVAL 7 DAY")->fetchColumn();

$registered = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

$max = max($visits) ?: 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Dashboard</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/styles/admin.css?v=<?= time() ?>">
</head>
<body class="d-flex">

<?php include '../include/aside.php'; ?>

<div class="admin-main overflow-hidden">

    <header class="admin-topbar d-flex align-items-center gap-3">
        <button class="sidebar-toggler d-lg-none"
                data-bs-toggle="offcanvas"
                data-bs-target="#mobileSidebar"
                aria-label="Open menu">
            <span></span><span></span><span></span>
        </button>

        <div>
            <h1 class="admin-page-title">Dashboard</h1>
            <p class="admin-page-subtitle">Today at Pastil sa Daet</p>
        </div>

        <div class="d-flex align-items-center gap-3 ms-auto">
            <form id="topbarSearch" class="admin-search-wrap d-none d-sm-block">
                <input type="search" class="admin-search-input form-control btn-responsive" placeholder="Search...">
            </form>
            <div class="user-avatar-circle" title="Admin">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <div class="row g-3 mb-4">
            <?php foreach ($stats as $s): ?>
            <div class="col-6 col-xl-3">
                <div class="stat-card h-100">
                    <div class="stat-header">
                        <span class="stat-label"><?= htmlspecialchars($s['label']) ?></span>
                    </div>
                    <div class="stat-value"><?= (int)$s['value'] ?></div>
                    <div class="stat-sub"><?= htmlspecialchars($s['sub']) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="row g-4 align-items-start">

            <div class="col-12 col-xl-8">
                <div class="admin-card">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="panel-title">Recent orders</h2>
                        <a href="admin-orders.php" class="panel-link">View all orders</a>
                    </div>
                    <div class="table-responsive">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th class="d-none d-md-table-cell">Items</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_orders)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">No orders yet.</td>
                                </tr>
                                <?php endif; ?>

                                <?php foreach ($recent_orders as $o): ?>
                                <tr>
                                    <td>
                                        <a href="admin-order-details.php?id=<?= (int)$o['id'] ?>" class="text-reset text-decoration-none">
                                            #<?= htmlspecialchars($o['order_number']) ?>
                                        </a>
                                    </td>
                                    <td><?= htmlspecialchars($o['customer_name']) ?></td>
                                    <td class="d-none d-md-table-cell muted">
                                        <?= htmlspecialchars($o['items'] ?? '-') ?>
                                    </td>
                                    <td>₱<?= number_format((float)$o['total_amount'], 2) ?></td>
                                    <td>
                                        <span class="badge-status <?= $badge_class[$o['status']] ?? '' ?>">
                                            <?= htmlspecialchars($status_map[$o['status']] ?? $o['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-4">
                <div class="d-flex flex-column gap-3">

                    <div class="visitors-card">
                        <div class="card-head">
                            <h3>Visitors this week</h3>
                            <a href="admin-customers.php">Customers</a>
                        </div>

                        <div class="chart">
                            <?php foreach ($visits as $day => $count): ?>
                            <div class="chart-col" title="<?= htmlspecialchars($day) ?>: <?= $count ?> visitors">
                                <div class="bar" style="height: <?= (int)round($count / $max * 100) ?>%"></div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="labels">
                            <?php foreach (array_keys($visits) as $day): ?>
                            <span><?= htmlspecialchars($day) ?></span>
                            <?php endforeach; ?>
                        </div>

                        <p class="summary"><?= $week_visitors ?> visitors in the last 7 days · <?= $registered ?> registered customers</p>
                    </div>

                    <div class="admin-card-message">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="panel-title">Latest messages</h2>
                            <a href="admin-messages.php" class="panel-link">View all</a>
                        </div>

                        <div class="d-flex flex-column">
                            <?php if (empty($recent_messages)): ?>
                                <p class="text-muted mb-0">No messages yet.</p>
                            <?php endif; ?>

                            <?php foreach ($recent_messages as $m): ?>
                            <a href="admin-messages.php?id=<?= (int)$m['id'] ?>"
                               class="d-flex gap-3 py-2 border-bottom text-decoration-none text-reset <?= !$m['is_read'] ? 'msg-unread-row' : '' ?>">
                                <div class="smallCircle flex-shrink-0">
                                    <?= htmlspecialchars(mb_strtoupper(mb_substr($m['sender_name'], 0, 1))) ?>
                                </div>
                                <div class="overflow-hidden flex-grow-1">
                                    <div class="msg-sender d-flex align-items-center justify-content-between">
                                        <span><?= htmlspecialchars($m['sender_name']) ?></span>
                                        <?php if (!$m['is_read']): ?>
                                        <span class="unread-dot" title="Unread"></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="msg-subject"><?= htmlspecialchars($m['subject']) ?></div>
                                    <div class="msg-snippet text-truncate"><?= htmlspecialchars($m['message']) ?></div>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
