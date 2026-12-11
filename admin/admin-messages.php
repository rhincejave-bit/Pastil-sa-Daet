<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/csrf.php';

$message_filters = [
    'All'      => '',
    'Unread'   => 'is_read = 0',
    'Resolved' => 'is_resolved = 1',
];
$message_statuses = array_keys($message_filters);

$current = $_GET['filter'] ?? 'All';
if (!array_key_exists($current, $message_filters)) {
    $current = 'All';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }

    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($id > 0 && in_array($action, ['resolve', 'reopen'], true)) {
        $stmt = $pdo->prepare('UPDATE messages SET is_resolved = ? WHERE id = ?');
        $stmt->execute([$action === 'resolve' ? 1 : 0, $id]);
    }

    $back = $_POST['filter'] ?? 'All';
    if (!array_key_exists($back, $message_filters)) {
        $back = 'All';
    }
    header('Location: admin-messages.php?filter=' . urlencode($back) . '&id=' . $id);
    exit;
}

$open_id = (int)($_GET['id'] ?? 0);
if ($open_id > 0) {
    $pdo->prepare('UPDATE messages SET is_read = 1 WHERE id = ? AND is_read = 0')
        ->execute([$open_id]);
}

$unread_messages = (int)$pdo->query("SELECT COUNT(*) FROM messages WHERE is_read = 0")->fetchColumn();

$where = $message_filters[$current] !== '' ? 'WHERE ' . $message_filters[$current] : '';

$messages = $pdo->query("SELECT id, sender_name, email, subject, message, is_read, created_at,
                            TIMESTAMPDIFF(SECOND, created_at, NOW()) AS seconds_ago,
                            DATEDIFF(CURDATE(), DATE(created_at)) AS days_ago
                        FROM messages
                        $where
                        ORDER BY created_at DESC, id DESC
                    ")->fetchAll();

$selected_id = $open_id ?: (int)($messages[0]['id'] ?? 0);

$selected = null;
if ($selected_id > 0) {
    $stmt = $pdo->prepare(" SELECT m.id, m.sender_name, m.email, m.subject, m.message,
                                m.is_read, m.is_resolved, m.created_at,
                                DATEDIFF(CURDATE(), DATE(m.created_at)) AS days_ago,
                                u.phone_number AS phone
                            FROM messages m
                            LEFT JOIN users u ON u.email = m.email
                            WHERE m.id = ?
                        ");
    $stmt->execute([$selected_id]);
    $selected = $stmt->fetch() ?: null;
}

function message_time(int $seconds, int $days, string $created_at): string
{
    $seconds = max(0, $seconds);

    if ($seconds < 60) {
        return 'Just now';
    }
    if ($seconds < 3600) {
        return floor($seconds / 60) . ' min';
    }
    if ($days === 0) {
        return floor($seconds / 3600) . ' hr';
    }
    if ($days === 1) {
        return 'Yesterday';
    }
    $same_year = date('Y') === date('Y', strtotime($created_at));
    return date($same_year ? 'M d' : 'M d, Y', strtotime($created_at));
}

function message_full_time(int $days, string $created_at): string
{
    $time = date('g:i A', strtotime($created_at));

    if ($days === 0) {
        return 'Today, ' . $time;
    }
    if ($days === 1) {
        return 'Yesterday, ' . $time;
    }
    return date('M j, Y', strtotime($created_at)) . ', ' . $time;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Messages</title>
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
            <h1 class="admin-page-title">Messages</h1>
            <p class="admin-page-subtitle">Messages sent by customers and visitors</p>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <div class="admin-search-wrap d-none d-sm-block">
                <input type="text" class="admin-search-input" placeholder="Search..." data-filter>
            </div>
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">
        <div class="row g-3">

            <div class="col-12 col-xl-5">
                <div class="admin-card p-0 overflow-hidden">

                    <div class="px-3 pt-3 pb-2">
                        <h2 class="panel-title mb-3">Inbox · <?= $unread_messages ?> unread</h2>

                        <nav class="filter-bar inbox-tabs mb-0" aria-label="Filter messages">
                            <?php foreach ($message_statuses as $ms): ?>
                                <a href="?filter=<?= urlencode($ms) ?>"
                                   class="filter-pill <?= $ms === $current ? 'active' : '' ?>"
                                   <?= $ms === $current ? 'aria-current="true"' : '' ?>>
                                    <?= htmlspecialchars($ms) ?>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    </div>

                    <div class="border-top inbox-list-scroll">
                        <?php if (empty($messages)): ?>
                            <p class="text-muted p-4 mb-0">No messages here.</p>
                        <?php endif; ?>

                        <p class="text-muted p-4 mb-0 d-none" data-search-empty>No messages match your search.</p>

                        <?php foreach ($messages as $m): ?>
                            <a href="?filter=<?= urlencode($current) ?>&amp;id=<?= (int)$m['id'] ?>"
                               data-search="<?= htmlspecialchars(mb_strtolower($m['sender_name'] . ' ' . $m['email'] . ' ' . $m['subject'] . ' ' . $m['message'])) ?>"
                               class="inbox-row d-flex gap-3 px-3 py-3 border-bottom text-decoration-none text-reset <?= (int)$m['id'] === $selected_id ? 'selected' : '' ?>">

                                <div class="inbox-avatar-small flex-shrink-0">
                                        <?= htmlspecialchars(mb_strtoupper(mb_substr($m['sender_name'], 0, 1))) ?>
                                </div>

                                <div class="flex-grow-1 overflow-hidden">
                                    <div class="d-flex justify-content-between align-items-baseline gap-2">
                                        <strong class="d-flex align-items-center gap-2" >
                                            <?= htmlspecialchars($m['sender_name']) ?>
                                            <?php if (!$m['is_read']): ?>
                                                <span class="unread-dot"></span>
                                            <?php endif; ?>
                                        </strong>
                                        <small class="text-muted text-nowrap"
                                               title="<?= date('M j, Y g:i A', strtotime($m['created_at'])) ?>">
                                            <?= message_time((int)$m['seconds_ago'], (int)$m['days_ago'], $m['created_at']) ?>
                                        </small>
                                    </div>
                                    <div class="small text-muted"><?= htmlspecialchars($m['subject']) ?></div>
                                    <div class="text-truncate"><?= htmlspecialchars($m['message']) ?></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>

                </div>
            </div>

            <div class="col-12 col-xl-7">
                <?php if ($selected): ?>
                <div class="admin-card p-4 fixed-right d-grid gap-1">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="inbox-avatar flex-shrink-0">
                                    <?= htmlspecialchars(mb_strtoupper(mb_substr($selected['sender_name'], 0, 1))) ?>
                            </div>
                            <div>
                                <h2 class="panel-title mb-0"><?= htmlspecialchars($selected['sender_name']) ?></h2>
                                <div class="small text-muted">
                                    <?= htmlspecialchars($selected['email']) ?>
                                    <?php if (!empty($selected['phone'])): ?>
                                        · <?= htmlspecialchars($selected['phone']) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="text-end">
                            <small class="text-muted text-nowrap">
                                <?= message_full_time((int)$selected['days_ago'], $selected['created_at']) ?>
                            </small>
                            <?php if ($selected['is_resolved']): ?>
                                <div class="mt-1"><span class="badge-status status-ready">Resolved</span></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mt-3">
                        <strong>
                            <span class="topic-tag">Topic: <?= htmlspecialchars($selected['subject']) ?></span>
                        </strong>
                    </div>

                    <hr class="my-3">

                    <p class="mb-0"><?= nl2br(htmlspecialchars($selected['message'])) ?></p>

                    <hr class="my-3">

                    <label for="replyText" class="form-label fw-bold replyCard">
                        Reply to <?= htmlspecialchars($selected['sender_name']) ?>
                    </label>
                    <textarea id="replyText" class="form-control replyArea" rows="5" placeholder="Type your reply..."></textarea>

                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="button" id="sendReply" class="btn-brand-red btn-gradient-red"
                                data-email="<?= htmlspecialchars($selected['email']) ?>"
                                data-subject="<?= htmlspecialchars($selected['subject']) ?>">
                            Send reply
                        </button>

                        <form method="post" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
                            <input type="hidden" name="filter" value="<?= htmlspecialchars($current) ?>">
                            <input type="hidden" name="action" value="<?= $selected['is_resolved'] ? 'reopen' : 'resolve' ?>">
                            <button type="submit" class="btn-outline-pill">
                                <?= $selected['is_resolved'] ? 'Reopen' : 'Mark as resolved' ?>
                            </button>
                        </form>
                    </div>

                </div>
                <?php else: ?>
                <div class="admin-card p-4">
                    <p class="text-muted mb-0">Select a message to read it.</p>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    var sendButton = document.getElementById('sendReply');

    if (sendButton) {
        sendButton.addEventListener('click', function () {
            var text = document.getElementById('replyText').value.trim();

            if (text === '') {
                alert('Type your reply first.');
                return;
            }

            window.location.href = 'mailto:' + sendButton.dataset.email +
                '?subject=' + encodeURIComponent('Re: ' + sendButton.dataset.subject) +
                '&body=' + encodeURIComponent(text);
        });
    }
</script>
</body>
</html>
