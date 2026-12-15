<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../db/pastil_db.php';

function friendly_date(?string $datetime, string $today, bool $relative = true): string
{
    if (!$datetime) {
        return '-';
    }
    $day       = substr($datetime, 0, 10);
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));

    if ($relative && $day === $today) {
        return 'Today';
    }
    if ($relative && $day === $yesterday) {
        return 'Yesterday';
    }
    $same_year = substr($day, 0, 4) === substr($today, 0, 4);
    return date($same_year ? 'M d' : 'M d, Y', strtotime($day));
}

function time_ago(int $seconds): string
{
    $seconds = max(0, $seconds);
    if ($seconds < 60) {
        return 'Just now';
    }
    if ($seconds < 3600) {
        return floor($seconds / 60) . ' min ago';
    }
    if ($seconds < 86400) {
        return floor($seconds / 3600) . ' hr ago';
    }
    $days = (int)floor($seconds / 86400);
    return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
}

$today = $pdo->query('SELECT CURDATE()')->fetchColumn();

$customers_sql = "  SELECT 'Registered' AS type,
                        u.id AS user_id,
                        COALESCE(NULLIF(u.full_name, ''), u.username) AS name,
                        u.email AS email,
                        u.phone_number AS phone,
                        COUNT(o.id) AS total_orders,
                        COALESCE(SUM(CASE WHEN o.status NOT IN ('customer_cancelled') THEN o.total_amount END), 0) AS total_spent,
                        COALESCE((SELECT MAX(v.visited_at) FROM visits v WHERE v.user_id = u.id),
                                    MAX(o.created_at)) AS last_seen,
                        u.created_at AS joined
                    FROM users u
                    LEFT JOIN orders o ON o.user_id = u.id
                    WHERE u.role = 'customer'
                    GROUP BY u.id, u.full_name, u.username, u.email, u.phone_number, u.created_at

                    UNION ALL

                    SELECT 'Guest' AS type,
                        NULL AS user_id,
                        MAX(o.customer_name) AS name,
                        NULL AS email,
                        o.customer_phone AS phone,
                        COUNT(*) AS total_orders,
                        COALESCE(SUM(CASE WHEN o.status NOT IN ('customer_cancelled') THEN o.total_amount END), 0) AS total_spent,
                        MAX(o.created_at) AS last_seen,
                        MIN(o.created_at) AS joined
                    FROM orders o
                    WHERE o.user_id IS NULL
                    GROUP BY o.customer_phone

                    ORDER BY last_seen DESC
                ";
$customers = $pdo->query($customers_sql)->fetchAll();

$visitors = $pdo->query("SELECT v.device,
                                v.pages,
                                v.user_id,
                                COALESCE(NULLIF(u.full_name, ''), u.username) AS name,
                                TIMESTAMPDIFF(SECOND, v.visited_at, NOW()) AS seconds_ago
                            FROM visits v
                            LEFT JOIN users u ON u.id = v.user_id
                            ORDER BY v.visited_at DESC, v.id DESC
                            LIMIT 5
                        ")->fetchAll();

$visits = $pdo->query(" SELECT
                            COUNT(DISTINCT CASE WHEN visited_at >= NOW() - INTERVAL 7 DAY
                                                THEN visitor_id END) AS this_week,
                            COUNT(DISTINCT CASE WHEN visited_at >= NOW() - INTERVAL 14 DAY
                                                AND visited_at <  NOW() - INTERVAL 7 DAY
                                                THEN visitor_id END) AS last_week
                        FROM visits
                    ")->fetch();

$this_week = (int)$visits['this_week'];
$last_week = (int)$visits['last_week'];

if ($last_week > 0) {
    $change       = (int)round(($this_week - $last_week) / $last_week * 100);
    $visitors_sub = ($change >= 0 ? '+' : '') . $change . '% from last week';
} else {
    $visitors_sub = 'No data from last week';
}

$reg = $pdo->query("SELECT COUNT(*) AS total,
                        COALESCE(SUM(created_at >= NOW() - INTERVAL 7 DAY), 0) AS joined_this_week
                    FROM users
                    WHERE role = 'customer'
                ")->fetch();

$ret = $pdo->query("SELECT COUNT(*) AS total
                    FROM (
                        SELECT COALESCE(CONCAT('u', user_id), CONCAT('p', customer_phone)) AS who
                        FROM orders
                        WHERE status NOT IN ('customer_cancelled')
                        GROUP BY who
                        HAVING COUNT(*) > 1
                    ) AS t
                ")->fetch();

$stats = [
    ['label' => 'Visitors this week',   'value' => $this_week,         'sub' => $visitors_sub],
    ['label' => 'Registered customers', 'value' => (int)$reg['total'], 'sub' => (int)$reg['joined_this_week'] . ' joined this week'],
    ['label' => 'Returning customers',  'value' => (int)$ret['total'], 'sub' => 'Ordered more than once'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Customers</title>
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
            <h1 class="admin-page-title">Customers</h1>
            <p class="admin-page-subtitle">Customers and website visitors</p>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <input type="text" class="admin-search-input d-none d-sm-block" placeholder="Search..." data-filter>
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <div class="row g-3 mb-4">
            <?php foreach ($stats as $s): ?>
            <div class="col-12 col-md-4">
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

        <div class="admin-card mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="panel-title">Customers</h2>
                <a href="admin-customers-export.php" class="panel-link">Export list</a>
            </div>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th class="d-none d-md-table-cell">Mobile / email</th>
                            <th>Orders</th>
                            <th class="d-none d-sm-table-cell">Last visit</th>
                            <th class="d-none d-lg-table-cell">Joined</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($customers)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No customers yet.</td>
                        </tr>
                        <?php endif; ?>

                        <?php foreach ($customers as $c): ?>
                        <tr data-search="<?= htmlspecialchars(mb_strtolower($c['name'] . ' ' . $c['email'] . ' ' . $c['phone'] . ' ' . $c['type'])) ?>">
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span><?= htmlspecialchars($c['name'] ?: 'Unknown') ?></span>
                                    <?php if ($c['type'] === 'Guest'): ?>
                                        <span class="badge-status status-completed badge-sm">Guest</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="d-none d-md-table-cell"><?= htmlspecialchars($c['email'] ?: $c['phone'] ?: '-') ?></td>
                            <td><?= (int)$c['total_orders'] ?></td>
                            <td class="d-none d-sm-table-cell"><?= friendly_date($c['last_seen'], $today) ?></td>
                            <td class="d-none d-lg-table-cell"><?= friendly_date($c['joined'], $today, false) ?></td>
                            <td>
                                <?php if ($c['user_id']): ?>
                                <a href="admin-customer-details.php?id=<?= (int)$c['user_id'] ?>" class="btn-table-action">View</a>
                                <?php else: ?>
                                <span class="btn-table-action is-disabled">Guest</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <tr class="d-none" data-search-empty>
                            <td colspan="6" class="text-center text-muted py-4">No customers match your search.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="admin-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="panel-title">Recent website visitors</h2>
                <a href="#" class="panel-link">See all</a>
            </div>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Visitor</th>
                            <th class="d-none d-md-table-cell">Pages viewed</th>
                            <th class="d-none d-sm-table-cell">Device</th>
                            <th>Time</th>
                            <th>Signed in</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($visitors)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">No visitors yet.</td>
                        </tr>
                        <?php endif; ?>

                        <?php foreach ($visitors as $v): ?>
                        <tr>
                            <td><?= $v['user_id'] ? htmlspecialchars($v['name'] ?: 'Customer') : 'Guest' ?></td>
                            <td class="d-none d-md-table-cell"><?= htmlspecialchars($v['pages'] ?: '-') ?></td>
                            <td class="d-none d-sm-table-cell"><?= htmlspecialchars($v['device']) ?></td>
                            <td><?= time_ago((int)$v['seconds_ago']) ?></td>
                            <td><?= $v['user_id'] ? 'Yes' : 'No' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
