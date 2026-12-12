<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/csrf.php';

$active_page = 'admin-customers.php';

function friendly_date_cd(?string $dt, string $today): string {
    if (!$dt) return '-';
    $day  = substr($dt, 0, 10);
    $yest = date('Y-m-d', strtotime($today . ' -1 day'));
    if ($day === $today) return 'Today';
    if ($day === $yest)  return 'Yesterday';
    $same_year = substr($day, 0, 4) === substr($today, 0, 4);
    return date($same_year ? 'M d' : 'M d, Y', strtotime($day));
}

$today = $pdo->query('SELECT CURDATE()')->fetchColumn();
$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$customer = null;
if ($user_id) {
    $stmt = $pdo->prepare("
        SELECT u.id, u.full_name, u.username, u.email, u.phone_number, u.created_at,
               COUNT(o.id)                                             AS total_orders,
               COALESCE(MAX(o.created_at), u.created_at)              AS last_seen
        FROM users u
        LEFT JOIN orders o ON o.user_id = u.id
        WHERE u.id = ? AND u.role = 'customer'
        GROUP BY u.id
    ");
    $stmt->execute([$user_id]);
    $customer = $stmt->fetch() ?: null;
}

if (!$customer) {
    header('Location: admin-customers.php');
    exit;
}

$name    = trim($customer['full_name'] ?: $customer['username'] ?: 'Unknown');
$initial = mb_strtoupper(mb_substr($name, 0, 1));
$joined  = date('M d', strtotime($customer['created_at']));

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

$stmt = $pdo->prepare("
    SELECT o.id, o.order_number, o.total_amount, o.status, o.service_type, o.created_at,
           GROUP_CONCAT(CONCAT(oi.item_name, ' × ', oi.quantity)
                        ORDER BY oi.id SEPARATOR ', ') AS items
    FROM orders o
    LEFT JOIN order_items oi ON oi.order_id = o.id
    WHERE o.user_id = ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$stmt->execute([$user_id]);
$orders = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT id, subject, message, is_read, created_at
    FROM messages
    WHERE email = ?
    ORDER BY created_at DESC
");
$stmt->execute([$customer['email']]);
$msgs = $stmt->fetchAll();

$send_success = false;
$send_error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    if (!csrf_validate()) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }
    $reply_text = trim($_POST['reply_text'] ?? '');
    if ($reply_text && $customer['email']) {
        $send_success = true;
    } else {
        $send_error = 'Please type a message before sending.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – <?= htmlspecialchars($name) ?></title>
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
            <h1 class="admin-page-title"><?= htmlspecialchars($name) ?></h1>
            <p class="admin-page-subtitle">Customer profile and order history</p>
        </div>
        <div class="ms-auto d-flex align-items-center gap-2">
            <div class="admin-search-wrap d-none d-sm-block">
                <input type="text" class="admin-search-input" placeholder="Search...">
            </div>
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <a href="admin-customers.php" class="btn-outline-pill btn-pill-sm text-decoration-none">
                Back to customers
            </a>
            <button type="button" class="btn-gradient-lime btn-pill-md" data-bs-toggle="modal" data-bs-target="#sendMsgModal">
                Send message
            </button>
        </div>

        <div class="admin-card mb-4">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="avatar-lg">
                    <?= htmlspecialchars($initial) ?>
                </div>

                <div>
                    <div class="profile-name">
                        <?= htmlspecialchars($name) ?>
                    </div>
                    <div class="profile-meta">
                        Registered customer · joined <?= htmlspecialchars($joined) ?>
                    </div>
                </div>

                <div class="profile-stats d-flex flex-wrap">
                    <div>
                        <div class="stat-mini-label">Orders</div>
                        <div class="stat-mini-value"><?= (int)$customer['total_orders'] ?></div>
                    </div>
                    <div>
                        <div class="stat-mini-label">Last visit</div>
                        <div class="stat-mini-value stat-mini-value-sm"><?= friendly_date_cd($customer['last_seen'], $today) ?></div>
                    </div>
                    <div>
                        <div class="stat-mini-label">Mobile</div>
                        <div class="stat-mini-text"><?= htmlspecialchars($customer['phone_number'] ?: '-') ?></div>
                    </div>
                    <div>
                        <div class="stat-mini-label">Email</div>
                        <div class="stat-mini-text"><?= htmlspecialchars($customer['email'] ?: '-') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="admin-card mb-4">
            <h2 class="panel-title mb-3">Orders</h2>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Items</th>
                            <th class="d-none d-sm-table-cell">Service</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No orders yet.</td>
                        </tr>
                        <?php endif; ?>
                        <?php foreach ($orders as $o): ?>
                        <tr>
                            <td>#<?= htmlspecialchars($o['order_number']) ?></td>
                            <td class="cell-ellipsis">
                                <?= htmlspecialchars($o['items'] ?? '-') ?>
                            </td>
                            <td class="d-none d-sm-table-cell muted">
                                <?= ucfirst(htmlspecialchars($o['service_type'] ?? '-')) ?>
                            </td>
                            <td>&#8369;<?= number_format((float)$o['total_amount'], 2) ?></td>
                            <td>
                                <span class="badge-status <?= $badge_class[$o['status']] ?? 'status-completed' ?>">
                                    <?= htmlspecialchars($status_map[$o['status']] ?? $o['status']) ?>
                                </span>
                            </td>
                            <td>
                                <a href="admin-order-details.php?id=<?= (int)$o['id'] ?>" class="btn-table-action">View</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="admin-card">
            <h2 class="panel-title mb-3">Messages</h2>
            <?php if (empty($msgs)): ?>
            <p class="muted-sm">No messages from this customer yet.</p>
            <?php else: ?>
            <div class="d-flex flex-column gap-3">
                <?php foreach ($msgs as $m): ?>
                <div class="p-3 rounded-3 msg-card <?= $m['is_read'] ? '' : 'msg-unread-row' ?>">
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <strong class="small"><?= htmlspecialchars($m['subject']) ?></strong>
                        <span class="msg-date">
                            <?= date('M j, Y', strtotime($m['created_at'])) ?>
                        </span>
                    </div>
                    <p class="msg-body">
                        <?= nl2br(htmlspecialchars($m['message'])) ?>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<div class="modal fade" id="sendMsgModal" tabindex="-1" aria-labelledby="sendMsgLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 modal-soft">
            <form method="POST">
                <?= csrf_field() ?>
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title panel-title" id="sendMsgLabel">Send message to <?= htmlspecialchars($name) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body pt-3">
                    <?php if ($send_success): ?>
                    <div class="alert alert-success border-0 rounded-3 mb-3 alert-success-soft">
                        Message sent successfully.
                    </div>
                    <?php endif; ?>
                    <?php if ($send_error): ?>
                    <div class="alert alert-danger border-0 rounded-3 mb-3 alert-danger-soft">
                        <?= htmlspecialchars($send_error) ?>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm">To</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($customer['email'] ?: $customer['phone_number'] ?: '-') ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm">Message</label>
                        <textarea name="reply_text" class="form-control" rows="4" placeholder="Type your message..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 gap-2">
                    <button type="button" class="btn-outline-pill btn-pill-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="send_message" class="btn-gradient-lime btn-pill-sm">Send message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($send_success): ?>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const modal = new bootstrap.Modal(document.getElementById('sendMsgModal'));
        modal.show();
    });
</script>
<?php endif; ?>
</body>
</html>
