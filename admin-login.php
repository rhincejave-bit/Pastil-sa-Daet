<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/include/csrf.php';
require_once __DIR__ . '/db/pastil_db.php';
if (!empty($_SESSION['admin_logged_in'])) {
    header("Location: admin/admin-dashboard.php");
    exit;
}

// Rate limiting: track failed admin attempts per IP
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$now = date('Y-m-d H:i:s');

$stmt = $pdo->prepare(
    'SELECT COUNT(*) as cnt FROM admin_audit_log
     WHERE user_type = ? AND user_id = ? AND created_at > ? AND metadata LIKE ?'
);
$likePattern = "%ip:%$ip%";
$stmt->execute(['admin', $ip, $now, $likePattern]);
$failCount = (int)$stmt->fetch()['cnt'];

if ($failCount >= 10) {
    http_response_code(429);
    exit('Too many attempts. Please wait 30 seconds before trying again.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    $user = is_string($user) ? trim($user) : '';
    $pass = is_string($pass) ? $pass : '';

    $file  = __DIR__ . '/config/admin.php';

    if (is_file($file) && function_exists('opcache_invalidate')) opcache_invalidate($file, true);
    $admin = is_file($file) ? require $file : null;

    if (empty($admin['username']) || empty($admin['password_hash'])) {
        $error = "Admin sign-in is not set up yet. Run tools/set-admin-password.php first.";
    } else {

        $password_ok = password_verify($pass, $admin['password_hash']);
        if (hash_equals($admin['username'], $user) && $password_ok) {
            // Log successful login
            $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute(['admin', 0, 'login_success', 'identity:admin', $now]);
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username']  = $user;
            header("Location: admin/admin-dashboard.php"); exit;
        }
        // Log failed attempt
        $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute(['admin', 0, 'login_failed', 'identity:admin', $now]);

        $error = "Invalid username or password. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Admin Login</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/styles/admin.css?v=<?= time() ?>">
    <link rel="stylesheet" href="assets/styles/admin-login.css">
</head>
<body>

<div class="login-wrapper">

    <!-- Brand -->
    <div class="login-brand">
        <div class="login-brand-name">
            <img src="assets/images/logo2-removebg-preview.png" alt="Pastil sa Daet Logo" class="logo-image">
            Pastil sa Daet
        </div>
    </div>

    <!-- Card -->
    <div class="login-card mt-7">
        <div class="mb-3">
            <span class="admin-badge-login">Admin dashboard</span>
        </div>
        <h2>Admin sign in</h2>
        <p class="login-desc">For Pastil sa Daet staff only.</p>

        <?php if ($error): ?>
        <div class="d-flex align-items-start gap-2 p-3 rounded-3 mb-3 login-error">
            <span></span>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
        <?php endif; ?>

        <form action="admin-login.php" method="POST">
                <?= csrf_field() ?>

            <div class="mb-3 email-field">
                <label for="username" class="form-label login-label"><b>Email</b></label>
                <input type="text"
                       id="username"
                       name="username"
                       class="form-control"
                       placeholder="admin@example.com"
                       value="<?= htmlspecialchars(is_string($_POST['username'] ?? null) ? $_POST['username'] : '') ?>"
                       required
                       autofocus>
            </div>
            <div class="mb-4">
                <div class="label-row d-flex justify-content-between align-items-center">
                    <label for="password" class="form-label">
                        <b>Password</b>
                    </label>
                </div>
                    <div class="passField">
                        <input type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            required>
                        <button type="button" class="clickToggle" id="toggleText">Show</button>
                    </div>

                    <script>
                        const input  = document.getElementById('password');
                        const toggle = document.getElementById('toggleText');

                        toggle.addEventListener('click', () => {
                            const isHidden = input.type === 'password';
                            input.type = isHidden ? 'text' : 'password';
                            toggle.textContent = isHidden ? 'Hide' : 'Show';
                        });
                    </script>
            </div>
            <button type="submit" class="btn-login">Sign in</button>
            <a href="costumer/index.php" class="redline text-center d-block pt-3">Back to website</a>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
