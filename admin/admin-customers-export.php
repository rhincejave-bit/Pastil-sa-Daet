<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../db/pastil_db.php';

$sql = "SELECT 'Registered' AS type,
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
$rows = $pdo->query($sql)->fetchAll();
function safe_cell($value): string
{
    $value = (string)$value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="customers-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['Type', 'Name', 'Email', 'Phone', 'Orders', 'Total spent', 'Last visit', 'Joined'], ',', '"', '');

foreach ($rows as $r) {
    fputcsv($out, [
        safe_cell($r['type']),
        safe_cell($r['name']),
        safe_cell($r['email']),
        safe_cell($r['phone']),
        (int)$r['total_orders'],
        number_format((float)$r['total_spent'], 2, '.', ''),
        $r['last_seen'] ?? '',
        $r['joined'] ?? '',
    ], ',', '"', '');
}

fclose($out);
exit;
